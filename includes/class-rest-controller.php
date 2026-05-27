<?php
/**
 * REST endpoints backing the admin UI.
 *
 * Namespace: /wp-json/heading-cleaner/v1/
 *   GET  /scan           - scan one batch of posts
 *   POST /apply          - apply a level map to a single post
 *   POST /skip           - mark a post to be ignored by future scans
 */

namespace HeadingCleaner;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestController {

	const REST_NS = 'heading-cleaner/v1';

	/** @var Scanner */
	private $scanner;

	/** @var Rewriter */
	private $rewriter;

	public function __construct( ?Scanner $scanner = null, ?Rewriter $rewriter = null ) {
		$this->scanner  = $scanner ?? new Scanner();
		$this->rewriter = $rewriter ?? new Rewriter();
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NS,
			'/scan',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'handle_scan' ],
				'permission_callback' => [ $this, 'check_manage' ],
				'args'                => [
					'page'        => [ 'type' => 'integer', 'default' => 1 ],
					'batch_size'  => [ 'type' => 'integer', 'default' => Scanner::DEFAULT_BATCH_SIZE ],
					'include_all' => [ 'type' => 'boolean', 'default' => false ],
				],
			]
		);

		register_rest_route(
			self::REST_NS,
			'/apply',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_apply' ],
				'permission_callback' => [ $this, 'check_manage' ],
				'args'                => [
					'post_id' => [ 'type' => 'integer', 'required' => true ],
				],
			]
		);

		register_rest_route(
			self::REST_NS,
			'/skip',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_skip' ],
				'permission_callback' => [ $this, 'check_manage' ],
				'args'                => [
					'post_id' => [ 'type' => 'integer', 'required' => true ],
					'skip'    => [ 'type' => 'boolean', 'default' => true ],
				],
			]
		);
	}

	public function check_manage( WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'heading_cleaner_forbidden', __( 'You do not have permission to use Heading Cleaner.', 'heading-cleaner' ), [ 'status' => 403 ] );
		}
		return true;
	}

	public function handle_scan( WP_REST_Request $request ): WP_REST_Response {
		$page        = max( 1, (int) $request->get_param( 'page' ) );
		$batch_size  = max( 1, min( 200, (int) $request->get_param( 'batch_size' ) ) );
		$include_all = (bool) $request->get_param( 'include_all' );

		$batch = $this->scanner->scan_batch( $page, $batch_size, [ 'include_all' => $include_all ] );
		return new WP_REST_Response( $batch, 200 );
	}

	public function handle_apply( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'heading-cleaner' ), [ 'status' => 404 ] );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'cannot_edit', __( 'You cannot edit this post.', 'heading-cleaner' ), [ 'status' => 403 ] );
		}

		// Re-diagnose at apply time — content may have changed since the scan result was
		// rendered, and we never want to apply a stale level map.
		$fresh = $this->scanner->diagnose_post( $post );
		if ( Rationaliser::DIAG_NEEDS_SHIFT !== $fresh['status'] || empty( $fresh['map'] ) ) {
			return new WP_Error(
				'not_applicable',
				__( 'This post no longer needs an automatic shift. Re-scan and review.', 'heading-cleaner' ),
				[
					'status'    => 409,
					'diagnosis' => $fresh,
				]
			);
		}

		$new_content = $this->rewriter->rewrite( (string) $post->post_content, $fresh['map'] );
		if ( $new_content === $post->post_content ) {
			return new WP_Error(
				'no_change',
				__( 'The rewriter produced no change. The post may be in a format we cannot rewrite.', 'heading-cleaner' ),
				[ 'status' => 409 ]
			);
		}

		$result = wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => $new_content,
			],
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_post_meta(
			$post_id,
			'_heading_cleaner_applied',
			[
				'ts'          => time(),
				'map'         => $fresh['map'],
				'prev_levels' => $fresh['levels'],
				'user'        => get_current_user_id(),
			]
		);

		// Find the latest revision to link to.
		$revisions    = wp_get_post_revisions( $post_id, [ 'posts_per_page' => 1 ] );
		$revision_id  = $revisions ? (int) array_key_first( $revisions ) : 0;
		$revision_url = $revision_id ? admin_url( 'revision.php?revision=' . $revision_id ) : '';

		return new WP_REST_Response(
			[
				'ok'           => true,
				'post_id'      => $post_id,
				'map'          => $fresh['map'],
				'revision_id'  => $revision_id,
				'revision_url' => $revision_url,
			],
			200
		);
	}

	public function handle_skip( WP_REST_Request $request ): WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$skip    = (bool) $request->get_param( 'skip' );

		if ( $skip ) {
			update_post_meta( $post_id, '_heading_cleaner_skip', 1 );
		} else {
			delete_post_meta( $post_id, '_heading_cleaner_skip' );
		}

		return new WP_REST_Response( [ 'ok' => true, 'post_id' => $post_id, 'skip' => $skip ], 200 );
	}
}
