<?php
/**
 * Plugin Name: SnipTidy
 * Description: Manage versioned snippets, test private previews and publish validated output with conditional placement and automatic recovery.
 * Version: 0.1.0-alpha.14.6.7
 * Author: SnipTidy Contributors
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sniptidy
 */

namespace SnipTidy;

defined( 'ABSPATH' ) || exit;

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
add_filter('plugin_action_links_'.plugin_basename(__FILE__),static function($links) {
	if (current_user_can('manage_options') && current_user_can('edit_plugins')) {
		$links[]='<a href="'.esc_url(admin_url('admin.php?page=sniptidy')).'">Snippets</a>';
		$links[]='<a href="'.esc_url(admin_url('admin.php?page=sniptidy-settings')).'">Settings</a>';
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
			if (isset($_GET['st_expired']) && current_user_can('manage_options')) echo '<div class="notice notice-error"><p>Session expired. Reload the page and try again.</p></div>';
			if ( defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT && current_user_can('manage_options') ) {
				echo '<div class="notice notice-warning"><p>DISALLOW_FILE_EDIT is enabled. SnipTidy editing requires the edit_plugins permission. Administrators can still pause all output from the Dashboard.</p></div>';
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
