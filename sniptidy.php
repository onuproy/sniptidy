<?php
/**
 * Plugin Name: SnipTidy
 * Description: Manage drafts and publish validated CSS and footer content.
 * Version: 0.1.0-alpha.10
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

require_once __DIR__ . '/src/Placement.php';
require_once __DIR__ . '/src/Runtime.php';
add_action( 'wp_enqueue_scripts', array( Runtime::class, 'load' ) );
register_deactivation_hook( __FILE__, static function () {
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
		Controls::register();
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
