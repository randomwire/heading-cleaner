<?php
/**
 * Plugin Name:       Heading Cleaner
 * Plugin URI:        https://github.com/randomwire/heading-cleaner
 * Description:       Scan posts and pages for broken heading hierarchies (e.g. H4 used in place of H2) and safely rewrite them back to a correct H2-first outline. Supports Gutenberg block content and Classic/HTML content. Every change creates a WordPress revision so it can be rolled back.
 * Version:           0.2.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            David Gilbert
 * Author URI:        https://randomwire.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       heading-cleaner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/updater.php';
randomwire_init_github_updater( __FILE__ );

define( 'HEADING_CLEANER_VERSION', '0.2.1' );
define( 'HEADING_CLEANER_FILE', __FILE__ );
define( 'HEADING_CLEANER_DIR', plugin_dir_path( __FILE__ ) );
define( 'HEADING_CLEANER_URL', plugin_dir_url( __FILE__ ) );

require_once HEADING_CLEANER_DIR . 'includes/class-rationaliser.php';
require_once HEADING_CLEANER_DIR . 'includes/class-heading-extractor.php';
require_once HEADING_CLEANER_DIR . 'includes/class-rewriter.php';
require_once HEADING_CLEANER_DIR . 'includes/class-scanner.php';
require_once HEADING_CLEANER_DIR . 'includes/class-rest-controller.php';
require_once HEADING_CLEANER_DIR . 'includes/class-admin.php';
require_once HEADING_CLEANER_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', static function () {
	\HeadingCleaner\Plugin::instance()->init();
} );
