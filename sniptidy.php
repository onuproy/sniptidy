<?php
/**
 * Plugin Name: SnipTidy
 * Plugin URI: https://github.com/onuproy/sniptidy
 * Description: Safe, versioned CSS, HTML and text snippets with drafts, private preview, placement rules and one-click Emergency Stop.
 * Version: 0.1.0
 * Author: Onup Roy
 * Author URI: https://onuproy.dev/
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sniptidy
 */

namespace SnipTidy;

defined( 'ABSPATH' ) || exit;

// SnipTidy beta.1: one version constant for every asset handle (was hard-coded in 6 places).
const SNIPTIDY_VERSION = '0.1.0';
// SnipTidy beta.1: bumped when validation rules change, so cached verdicts and output are rebuilt.
const SNIPTIDY_VALIDATOR = '2';

require_once __DIR__ . '/src/Schema.php';

register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		if ( $network_wide ) {
			wp_die( esc_html__( 'Activate SnipTidy separately on each site.', 'sniptidy' ) );
		}
		if ( ! Schema::install() ) {
			wp_die( esc_html__( 'SnipTidy could not create or verify its database tables. Check table permissions, indexes and InnoDB support.', 'sniptidy' ) );
		}
		// SnipTidy beta.1 (SEC-10): deactivation pauses all output. Remember that, so the Plugins screen can say so after reactivation.
		if ( '1' === (string) get_option( 'sniptidy_emergency', '' ) ) {
			update_option( 'sniptidy_reactivated', '1', false );
		}
	}
);

require_once __DIR__ . '/src/Conditions.php';
require_once __DIR__ . '/src/ContentPlacement.php';
require_once __DIR__ . '/src/Shortcode.php';
require_once __DIR__ . '/src/Placement.php';
require_once __DIR__ . '/src/DomActions.php';
require_once __DIR__ . '/src/PhpOutput.php';
require_once __DIR__ . '/src/Runtime.php';
require_once __DIR__ . '/src/Recovery.php';
Shortcode::register();
// LiteSpeed Cache integration: litespeed_purge_* are that plugin's public action names, so they cannot carry the sniptidy prefix.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
add_action( 'sniptidy_purge_boundary', static function () { do_action( 'litespeed_purge_all' ); } );
add_action( 'sniptidy_output_changed', static function ( $placements ) {
	foreach ( array_filter( $placements ) as $placement ) {
		if ( 'all' === ( $placement['target'] ?? '' ) ) { do_action( 'litespeed_purge_all' ); break; }
	}
	$next = $placements[1] ?? null;
	foreach ( array('start_at','end_at') as $key ) {
		if ( empty($next[$key]) ) { continue; }
		$time = date_create_immutable_from_format('!Y-m-d\\TH:i',$next[$key],wp_timezone());
		if ( $time && $time->getTimestamp() > time() ) {
			$at = $time->getTimestamp();
			wp_schedule_single_event( $at, 'sniptidy_purge_boundary', array($at) );
		}
	}
} );
add_action( 'update_option_sniptidy_emergency', static function () { do_action( 'litespeed_purge_all' ); } );
add_action( 'add_option_sniptidy_emergency', static function () { do_action( 'litespeed_purge_all' ); } );
add_action( 'update_option_sniptidy_breakpoint', static function () { do_action( 'litespeed_purge_all' ); } );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
add_filter('plugin_action_links_'.plugin_basename(__FILE__),static function($links) {
	if (current_user_can('manage_options') && current_user_can('edit_plugins')) {
		$links[]='<a href="'.esc_url(admin_url('admin.php?page=sniptidy')).'">'.esc_html__( 'Snippets', 'sniptidy' ).'</a>';
		$links[]='<a href="'.esc_url(admin_url('admin.php?page=sniptidy-settings')).'">'.esc_html__( 'Settings', 'sniptidy' ).'</a>';
	}
	return $links;
});
add_action( 'wp', array( Runtime::class, 'load' ), 1 );

// SnipTidy beta.1 (PERF-06): daily cleanup keeps the custom tables bounded.
// Removes recovery copies older than 7 days and plain create/edit log rows older than 180 days.
// Revisions, publish events and recovery incidents are never removed.
add_action( 'sniptidy_cleanup', static function () {
	global $wpdb;
	if ( ! Schema::ready() ) {
		return;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bounded cleanup of the plugin's own custom tables.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE saved_gmt < %s', $wpdb->prefix . 'sniptidy_autosaves', gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE event_type IN ('create','edit') AND created_gmt < %s LIMIT 5000", $wpdb->prefix . 'sniptidy_events', gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
} );
add_action( 'admin_init', static function () {
	if ( ! wp_next_scheduled( 'sniptidy_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sniptidy_cleanup' );
	}
	// SnipTidy beta.1 (PERF-01): once per validator version, stamp live revisions that still pass validation,
	// so visitors never pay for re-validation. Unstamped (failing) revisions keep the old per-request check and recovery.
	if ( SNIPTIDY_VALIDATOR === get_option( 'sniptidy_validator_stamped' ) || ! Schema::ready() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-time stamp of the plugin's own custom table.
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT r.id, r.language, r.source FROM %i s INNER JOIN %i r ON r.id = s.active_id AND r.snippet_id = s.id WHERE s.status = 'active' AND ( r.validator_version IS NULL OR r.validator_version <> %s )",
		$wpdb->prefix . 'sniptidy_snippets', $wpdb->prefix . 'sniptidy_revisions', SNIPTIDY_VALIDATOR
	) );
	foreach ( $rows ?: array() as $row ) {
		if ( true === Runtime::validate( $row->language, $row->source ) ) {
			$wpdb->update( $wpdb->prefix . 'sniptidy_revisions', array( 'validator_version' => SNIPTIDY_VALIDATOR, 'checked_gmt' => current_time( 'mysql', true ) ), array( 'id' => (int) $row->id ) );
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
	update_option( 'sniptidy_validator_stamped', SNIPTIDY_VALIDATOR, false );
} );
register_deactivation_hook( __FILE__, static function () {
	wp_unschedule_hook( 'sniptidy_purge_boundary' );
	wp_unschedule_hook( 'sniptidy_cleanup' );
	update_option( Runtime::OPTION, '1' );
} );
add_action(
	'plugins_loaded',
	static function () {
		if ( ! is_admin() && ! ( defined( 'SNIPTIDY_TESTING' ) && SNIPTIDY_TESTING ) ) {
			return;
		}
		if ( ! Schema::ready() && ! ( current_user_can( 'activate_plugins' ) && Schema::install() ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'SnipTidy database unavailable. Draft editing is disabled.', 'sniptidy' ) . '</p></div>';
					}
				}
			);
			return;
		}
		require_once __DIR__ . '/src/Lifecycle.php';
		require_once __DIR__ . '/src/Controls.php';
		require_once __DIR__ . '/src/Autosave.php';
		require_once __DIR__ . '/src/Storage.php';
		require_once __DIR__ . '/src/Transfer.php';
		require_once __DIR__ . '/src/Organize.php';
		require_once __DIR__ . '/src/Preferences.php';
		add_action( 'check_ajax_referer', static function ( $action, $valid ) {
			if ( false === $valid && ( 'sniptidy_draft' === $action || str_starts_with( (string) $action, 'st_organize_' ) ) ) {
				wp_send_json_error( __( 'Session expired. Reload the page.', 'sniptidy' ), 403 );
			}
		}, 10, 2 );
		add_action('check_admin_referer',static function($action,$valid){
			if (false===$valid && current_user_can('manage_options') && preg_match('/^sniptidy_(?:preferences|emergency|transfer_\d+)$/D',(string)$action)) {
				wp_safe_redirect(admin_url(current_user_can('edit_plugins')?'admin.php?page=sniptidy&st_expired=1':'index.php?st_expired=1'),303);
				exit;
			}
		},10,2);
		Transfer::register();
		Organize::register();
		Preferences::register();
		Controls::register();
		add_action( 'admin_notices', static function () {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by our own redirect.
			if (isset($_GET['st_expired']) && current_user_can('manage_options')) echo '<div class="notice notice-error"><p>' . esc_html__( 'Session expired. Reload the page and try again.', 'sniptidy' ) . '</p></div>';
			// SnipTidy beta.1: show this only on SnipTidy screens and the Dashboard, not on every admin page.
			$screen = get_current_screen();
			$ours = $screen && ( 'dashboard' === $screen->id || str_contains( (string) $screen->id, 'sniptidy' ) );
			if ( $ours && defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT && current_user_can('manage_options') ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'DISALLOW_FILE_EDIT is enabled. SnipTidy editing requires the edit_plugins permission. Administrators can still pause all output from the Dashboard.', 'sniptidy' ) . '</p></div>';
			}
		} );
		Autosave::register();
		require_once __DIR__ . '/src/Preview.php';
		add_action( 'wp_ajax_sniptidy_preview', array( Preview::class, 'request' ) );
		require_once __DIR__ . '/src/Admin.php';
		require_once __DIR__ . '/src/Library.php';
		require_once __DIR__ . '/src/Diagnostics.php';
		Diagnostics::register();
		Admin::register();
	}
);
