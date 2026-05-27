<?php
/**
 * Paginated scanner over in-scope posts, producing a diagnosis for each one.
 */

namespace HeadingCleaner;

use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scanner {

	const DEFAULT_BATCH_SIZE = 50;

	/** @var HeadingExtractor */
	private $extractor;

	public function __construct( ?HeadingExtractor $extractor = null ) {
		$this->extractor = $extractor ?? new HeadingExtractor();
	}

	/**
	 * @return string[]
	 */
	public static function default_post_types(): array {
		return [ 'post', 'page' ];
	}

	/**
	 * @return string[]
	 */
	public static function default_post_statuses(): array {
		return [ 'publish', 'draft', 'private', 'pending' ];
	}

	/**
	 * Run one batch of the scan.
	 *
	 * @param int                  $page         1-indexed page number.
	 * @param int                  $batch_size
	 * @param array<string,mixed>  $args         Optional overrides: post_types, post_statuses,
	 *                                           include_all (default false — hides already_ok
	 *                                           and no_headings).
	 *
	 * @return array{
	 *     page:int,
	 *     total_pages:int,
	 *     total_found:int,
	 *     results:array<int,array<string,mixed>>,
	 *     done:bool
	 * }
	 */
	public function scan_batch( int $page = 1, int $batch_size = self::DEFAULT_BATCH_SIZE, array $args = [] ): array {
		$post_types    = $args['post_types'] ?? self::default_post_types();
		$post_statuses = $args['post_statuses'] ?? self::default_post_statuses();
		$include_all   = (bool) ( $args['include_all'] ?? false );

		$query = new WP_Query(
			[
				'post_type'              => $post_types,
				'post_status'            => $post_statuses,
				'posts_per_page'         => max( 1, $batch_size ),
				'paged'                  => max( 1, $page ),
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => false,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'meta_query'             => [
					[
						'key'     => '_heading_cleaner_skip',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		$results = [];
		foreach ( $query->posts as $post ) {
			/** @var WP_Post $post */
			$diagnosis = $this->diagnose_post( $post );

			if ( ! $include_all ) {
				if ( in_array( $diagnosis['status'], [ Rationaliser::DIAG_ALREADY_OK, Rationaliser::DIAG_NO_HEADINGS ], true ) ) {
					continue;
				}
			}

			$results[] = $diagnosis;
		}

		$total_pages = (int) $query->max_num_pages;

		return [
			'page'        => (int) $page,
			'total_pages' => $total_pages,
			'total_found' => (int) $query->found_posts,
			'results'     => $results,
			'done'        => $page >= $total_pages || 0 === $total_pages,
		];
	}

	/**
	 * Diagnose a single post. Public so the REST controller can refresh a single row.
	 *
	 * @return array{
	 *     id:int,
	 *     title:string,
	 *     post_type:string,
	 *     post_status:string,
	 *     edit_link:string,
	 *     view_link:string,
	 *     status:string,
	 *     map:array<int,int>,
	 *     reasons:string[],
	 *     levels:int[],
	 *     outline:array<int,array{level:int,text:string}>,
	 *     proposed:array<int,array{level:int,text:string}>
	 * }
	 */
	public function diagnose_post( WP_Post $post ): array {
		$extraction = $this->extractor->extract( (string) $post->post_content );
		$diag       = Rationaliser::diagnose( $extraction['outline'], $extraction['has_reusable_heading'] );
		$proposed   = empty( $diag['map'] )
			? $extraction['outline']
			: Rationaliser::apply_map_to_outline( $extraction['outline'], $diag['map'] );

		return [
			'id'          => (int) $post->ID,
			'title'       => get_the_title( $post ) ?: '(no title)',
			'post_type'   => (string) $post->post_type,
			'post_status' => (string) $post->post_status,
			'edit_link'   => (string) get_edit_post_link( $post->ID, 'raw' ),
			'view_link'   => $this->view_link_for( $post ),
			'status'      => $diag['status'],
			'map'         => $diag['map'],
			'reasons'     => $diag['reasons'],
			'levels'      => $diag['levels'],
			'outline'     => $extraction['outline'],
			'proposed'    => $proposed,
		];
	}

	/**
	 * Build a "view" URL for a post: the public permalink if published, otherwise a preview URL.
	 *
	 * `get_preview_post_link()` returns a URL with a preview nonce, which works for drafts and
	 * pending posts even when they're not publicly accessible.
	 */
	private function view_link_for( WP_Post $post ): string {
		if ( 'publish' === $post->post_status ) {
			return (string) get_permalink( $post );
		}
		// Private posts have a permalink but only logged-in users with the right cap can see it.
		// That's exactly the person running this plugin, so the permalink is fine.
		if ( 'private' === $post->post_status ) {
			return (string) get_permalink( $post );
		}
		return (string) get_preview_post_link( $post );
	}
}
