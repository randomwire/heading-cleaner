<?php
/**
 * Admin menu page under Tools → Heading Cleaner.
 *
 * The page itself is an empty shell — the interactive table, batched scan loop,
 * preview rendering and apply/skip actions all live in assets/admin.js which talks
 * to the REST endpoints in RestController.
 */

namespace HeadingCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

	const PAGE_SLUG = 'heading-cleaner';
	const SCRIPT_HANDLE = 'heading-cleaner-admin';
	const STYLE_HANDLE  = 'heading-cleaner-admin';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	public function register_menu(): void {
		add_management_page(
			__( 'Heading Cleaner', 'heading-cleaner' ),
			__( 'Heading Cleaner', 'heading-cleaner' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_page' ]
		);
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'tools_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			HEADING_CLEANER_URL . 'assets/admin.css',
			[],
			HEADING_CLEANER_VERSION
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			HEADING_CLEANER_URL . 'assets/admin.js',
			[ 'wp-api-fetch', 'wp-i18n' ],
			HEADING_CLEANER_VERSION,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'HeadingCleanerData',
			[
				'restRoot' => esc_url_raw( rest_url( RestController::REST_NS ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'strings'  => [
					'scanButton'   => __( 'Scan site', 'heading-cleaner' ),
					'scanning'     => __( 'Scanning…', 'heading-cleaner' ),
					'scanProgress' => __( 'Scanned %1$d of %2$d posts', 'heading-cleaner' ),
					'noResults'    => __( 'All posts look good — no heading hierarchies need fixing.', 'heading-cleaner' ),
					'apply'        => __( 'Apply', 'heading-cleaner' ),
					'applying'     => __( 'Applying…', 'heading-cleaner' ),
					'applied'      => __( 'Applied', 'heading-cleaner' ),
					'viewRevision' => __( 'View revision', 'heading-cleaner' ),
					'viewEditor'   => __( 'View in editor', 'heading-cleaner' ),
					'skip'         => __( 'Skip (remember)', 'heading-cleaner' ),
					'bulkApply'    => __( 'Apply selected', 'heading-cleaner' ),
					'bulkSkip'     => __( 'Skip selected', 'heading-cleaner' ),
					'selectAll'    => __( 'Select all auto-fixable', 'heading-cleaner' ),
					'before'       => __( 'Before', 'heading-cleaner' ),
					'after'        => __( 'After', 'heading-cleaner' ),
					'failed'       => __( 'Failed', 'heading-cleaner' ),
					'statusShift'  => __( 'Needs shift', 'heading-cleaner' ),
					'statusReview' => __( 'Needs manual review', 'heading-cleaner' ),
					'statusNoAuto' => __( 'Cannot auto-fix', 'heading-cleaner' ),
					'reasonH1'     => __( 'Post body contains an H1', 'heading-cleaner' ),
					'reasonGap'    => __( 'Hierarchy has a gap (e.g. H2 then H4)', 'heading-cleaner' ),
					'reasonReuse'  => __( 'Contains headings inside a reusable block', 'heading-cleaner' ),
				],
			]
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap heading-cleaner-wrap">
			<h1><?php esc_html_e( 'Heading Cleaner', 'heading-cleaner' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Scan your site for posts and pages where in-body headings start below H2 (e.g. H4 used in place of H2) and rewrite them back to a correct outline. Every change creates a native WordPress revision so you can roll it back from the standard Revisions screen.', 'heading-cleaner' ); ?>
			</p>

			<div class="heading-cleaner-toolbar">
				<button type="button" class="button button-primary" id="hc-scan-button">
					<?php esc_html_e( 'Scan site', 'heading-cleaner' ); ?>
				</button>
				<span id="hc-scan-progress" class="hc-progress" aria-live="polite"></span>
			</div>

			<div id="hc-bulk-actions" class="heading-cleaner-bulk" hidden>
				<label>
					<input type="checkbox" id="hc-select-all">
					<?php esc_html_e( 'Select all auto-fixable', 'heading-cleaner' ); ?>
				</label>
				<button type="button" class="button" id="hc-bulk-apply">
					<?php esc_html_e( 'Apply selected', 'heading-cleaner' ); ?>
				</button>
				<button type="button" class="button" id="hc-bulk-skip">
					<?php esc_html_e( 'Skip selected', 'heading-cleaner' ); ?>
				</button>
			</div>

			<div id="hc-results"></div>
		</div>
		<?php
	}
}
