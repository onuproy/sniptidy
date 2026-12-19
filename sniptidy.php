<?php
/**
 * Plugin Name: SnipTidy
 * Description: Save and restore code drafts without executing them.
 * Version: 0.1.0-alpha.2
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
		if ( $network_wide || ! Schema::install() ) {
			wp_die( esc_html__( 'SnipTidy needs per-site activation and a working InnoDB database.', 'sniptidy' ) );
		}
	}
);

// No front-end runtime in this release.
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
		require_once __DIR__ . '/src/Storage.php';
		require_once __DIR__ . '/src/Admin.php';
		require_once __DIR__ . '/src/Library.php';
		require_once __DIR__ . '/src/Diagnostics.php';
		Diagnostics::register();
		Admin::register();
	}
);
