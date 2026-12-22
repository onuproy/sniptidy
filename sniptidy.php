<?php
/**
 * Plugin Name: SnipTidy
 * Plugin URI: https://onuproy.dev/
 * Description: Safe, versioned CSS, HTML and text snippets with drafts, private preview, placement rules and one-click Emergency Stop.
 * Version: 0.1.0-beta.1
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
const SNIPTIDY_VERSION = '0.1.0-beta.1';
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
register_deactivation_hook( __FILE__, static function () {
	wp_unschedule_hook( 'sniptidy_purge_boundary' );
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
