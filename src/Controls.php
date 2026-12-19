<?php
/** Admin controls. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

final class Controls {
	public static function register(): void {
		add_action( 'wp_ajax_sniptidy_change', array( self::class, 'change' ) );
		add_action( 'admin_post_sniptidy_emergency', array( self::class, 'toggle' ) );
		add_action( 'admin_notices', static function () {
			if ( 'dashboard' === get_current_screen()?->id && current_user_can( 'manage_options' ) ) {
				self::panel( true );
			}
		} );
	}

	public static function panel( bool $dashboard = false ): void {
		$on = Runtime::emergency();
		?>
		<form class="st-recovery" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sniptidy_emergency">
			<input type="hidden" name="stop" value="<?php echo $on ? '0' : '1'; ?>">
			<?php wp_nonce_field( 'sniptidy_emergency' ); ?>
			<?php if ( $on ) : ?>
				<strong><?php esc_html_e( 'SnipTidy safe mode is on. All output is paused.', 'sniptidy' ); ?></strong>
				<?php if ( ! self::forced() && current_user_can( 'edit_plugins' ) ) : ?>
					<button class="button" type="submit"><?php esc_html_e( 'Resume all active snippets', 'sniptidy' ); ?></button>
				<?php endif; ?>
			<?php else : ?>
				<button class="button" type="submit"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><?php echo $dashboard ? esc_html__( 'SnipTidy Emergency Stop', 'sniptidy' ) : esc_html__( 'Emergency Stop', 'sniptidy' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
	}

	private static function forced(): bool {
		return ( defined( 'SNIPTIDY_SAFE_MODE' ) && SNIPTIDY_SAFE_MODE ) || wp_is_recovery_mode();
	}

	public static function toggle(): void {
		$stop = $_POST['stop'] ?? '';
		if ( ! current_user_can( 'manage_options' ) || ! in_array( $stop, array( '0', '1' ), true )
			|| ( '0' === $stop && ( ! current_user_can( 'edit_plugins' ) || self::forced() ) ) ) {
			wp_die( esc_html__( 'This recovery action is unavailable.', 'sniptidy' ), '', 403 );
		}
		check_admin_referer( 'sniptidy_emergency' );
		update_option( Runtime::OPTION, $stop );
		if ( (bool) $stop !== Runtime::emergency() ) {
			wp_die( esc_html__( 'Could not update safe mode.', 'sniptidy' ) );
		}
		wp_safe_redirect( admin_url( current_user_can( 'edit_plugins' ) ? 'admin.php?page=sniptidy' : 'index.php' ) );
		exit;
	}

	public static function buttons( int $id, int $version, string $status, ?string $language, bool $changed ): void {
		$actions = array();
		if ( in_array( $status, array( 'archived', 'trash' ), true ) ) {
			$actions['restore'] = __( 'Restore Inactive', 'sniptidy' );
		} else {
			if ( $changed && ! Runtime::emergency() && in_array( $language, array( 'css', 'html', 'text' ), true ) ) {
				$actions['activate'] = 'active' === $status ? __( 'Publish Draft', 'sniptidy' ) : __( 'Activate', 'sniptidy' );
			}
			if ( 'active' === $status ) {
				$actions['pause'] = __( 'Deactivate', 'sniptidy' );
			}
			$actions['archive'] = __( 'Archive', 'sniptidy' );
		}
		if ( 'trash' !== $status ) {
			$actions['trash'] = __( 'Trash', 'sniptidy' );
		}
		foreach ( $actions as $key => $label ) {
			if ( 'pause' === $key || ( 'activate' === $key && 'active' !== $status ) ) {
				printf( '<button type="button" class="st-switch" role="switch" aria-label="%s" aria-checked="%s" data-st-change="%s" data-id="%d" data-version="%d"><span aria-hidden="true"></span>%s</button> ', esc_attr__( 'Live output', 'sniptidy' ), 'pause' === $key ? 'true' : 'false', esc_attr( $key ), $id, $version, esc_html( 'pause' === $key ? __( 'On', 'sniptidy' ) : __( 'Off', 'sniptidy' ) ) );
				continue;
			}
			printf( '<button type="button" class="button" data-st-change="%s" data-id="%d" data-version="%d">%s</button> ', esc_attr( $key ), $id, $version, esc_html( $label ) );
		}
	}

	public static function change(): void {
		check_ajax_referer( 'sniptidy_draft', 'nonce' );
		$action = $_POST['operation'] ?? '';
		$result = Lifecycle::change(
			(int) filter_var( $_POST['id'] ?? null, FILTER_VALIDATE_INT ),
			(int) filter_var( $_POST['version'] ?? null, FILTER_VALIDATE_INT ),
			is_string( $action ) ? $action : ''
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), $result->get_error_data()['status'] ?? 500 );
		}
		Admin::respond( $result );
	}
}
