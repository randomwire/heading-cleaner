<?php
/**
 * Uninstall handler for Heading Cleaner.
 *
 * Removes everything the plugin persists:
 *   - `heading_cleaner_settings` option
 *   - `_heading_cleaner_skip` post meta (scan skip flag)
 *   - `_heading_cleaner_applied` post meta (audit trail of applied fixes)
 *
 * Intentionally NOT removed:
 *   - WordPress revisions created by wp_update_post during apply. Those are the
 *     rollback mechanism and must stay available.
 *   - post_content itself — already-applied fixes remain in place; users who want
 *     to revert should use the Revisions UI before uninstalling.
 *
 * Runs against every site on a multisite install if the plugin was network-activated.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all plugin-owned data on the current site.
 */
function heading_cleaner_uninstall_site(): void {
	delete_option( 'heading_cleaner_settings' );

	// delete_post_meta_by_key deletes the meta rows AND busts the postmeta cache,
	// which a raw DELETE query would not.
	delete_post_meta_by_key( '_heading_cleaner_skip' );
	delete_post_meta_by_key( '_heading_cleaner_applied' );
}

if ( is_multisite() ) {
	$site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0, // no limit
		]
	);
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		heading_cleaner_uninstall_site();
		restore_current_blog();
	}
} else {
	heading_cleaner_uninstall_site();
}
