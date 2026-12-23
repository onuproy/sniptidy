<?php
/**
 * SnipTidy beta.1: remove all plugin data when the plugin is deleted from Plugins > Installed Plugins.
 *
 * Deactivation keeps everything (and turns on Emergency Stop). Only deletion runs this file.
 *
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Drop the seven per-site tables, options and scheduled events of one site.
 */
function sniptidy_uninstall_site(): void {
	global $wpdb;
	foreach ( array( 'links', 'terms', 'autosaves', 'jobs', 'events', 'revisions', 'snippets' ) as $suffix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own custom tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sniptidy_' . $suffix ) );
	}
	foreach ( array( 'sniptidy_schema_version', 'sniptidy_emergency', 'sniptidy_breakpoint', 'sniptidy_pause_only', 'sniptidy_reactivated', 'sniptidy_validator_stamped' ) as $option ) {
		delete_option( $option );
	}
	// Cached output and verdicts (see Runtime::output()).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk removal of the plugin's own transients.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_sniptidy_' ) . '%', $wpdb->esc_like( '_transient_timeout_sniptidy_' ) . '%' ) );
	foreach ( array( 'sniptidy_purge_boundary', 'sniptidy_cleanup' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
}

if ( is_multisite() ) {
	// SnipTidy is activated per site, so clean every site that may have used it.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $sniptidy_site ) {
		switch_to_blog( (int) $sniptidy_site );
		sniptidy_uninstall_site();
		restore_current_blog();
	}
} else {
	sniptidy_uninstall_site();
}
