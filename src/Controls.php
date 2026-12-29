<?php
/** Admin controls. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen filters (page, id, status, sort, folder, tag). Every value is allow-listed or cast to int; nothing is saved.

final class Controls {
	public static function register(): void {
		add_action( 'wp_ajax_sniptidy_purge', array( self::class, 'purge' ) );
		add_action( 'wp_ajax_sniptidy_change', array( self::class, 'change' ) );
		add_action( 'admin_post_sniptidy_emergency', array( self::class, 'toggle' ) );
		// SnipTidy beta.1 (SEC-10): after reactivation, say clearly that output is still paused.
		add_action( 'admin_notices', static function () {
			if ( 'plugins' !== get_current_screen()?->id || ! get_option( 'sniptidy_reactivated' ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			if ( ! Runtime::emergency() ) {
				delete_option( 'sniptidy_reactivated' );
				return;
			}
			echo '<div class="notice notice-warning"><p><strong>SnipTidy</strong> · ' . esc_html__( 'Snippet output is still paused because the plugin was deactivated.', 'sniptidy' ) . ' ';
			if ( current_user_can( 'edit_plugins' ) ) {
				echo '<a href="' . esc_url( admin_url( 'admin.php?page=sniptidy' ) ) . '">' . esc_html__( 'Review snippets and resume output', 'sniptidy' ) . '</a>';
			}
			echo '</p></div>';
		} );
		// SnipTidy beta.1 (M-2): Emergency Stop on the Dashboard is now a normal widget that can be hidden or moved
		// with Screen Options. The widget id keeps the old #sniptidy-safe-mode anchor from the readme working.
		add_action( 'wp_dashboard_setup', static function () {
			if ( current_user_can( 'manage_options' ) ) {
				wp_add_dashboard_widget( 'sniptidy-safe-mode', __( 'SnipTidy Emergency Stop', 'sniptidy' ), static function () {
					echo '<div class="st-recovery-widget"><p>' . esc_html__( 'Pause snippet output if a change affects your site. Saved drafts are preserved.', 'sniptidy' ) . '</p>';
					self::panel( true );
					echo '</div>';
				}, null, null, 'normal', 'high' );
			}
		} );
		// SnipTidy beta.1 (M-2): a Dashboard notice only shows while output is paused, so it is never noise.
		add_action( 'admin_notices', static function () {
			if ( 'dashboard' === get_current_screen()?->id && current_user_can( 'manage_options' ) && Runtime::emergency() ) {
				echo '<div class="notice notice-warning"><p><strong>SnipTidy</strong> · ' . esc_html__( 'Emergency Stop is on. Snippet output is paused.', 'sniptidy' ) . ' <a href="#sniptidy-safe-mode">' . esc_html__( 'Resume output', 'sniptidy' ) . '</a></p></div>';
			}
		} );
	}

	public static function panel( bool $dashboard = false ): void {
		global $wpdb;
		$on = Runtime::emergency();
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status='active'", $wpdb->prefix . 'sniptidy_snippets' ) );
		if ( ! $on && isset( $_GET['st_resumed'] ) ) {
			echo '<div role="status" class="st-feedback notice notice-success">' . esc_html__( 'Snippet output resumed.', 'sniptidy' ) . '</div>';
		}
		?>
		<form class="st-recovery" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sniptidy_emergency">
			<input type="hidden" name="stop" value="<?php echo $on ? '0' : '1'; ?>">
			<?php wp_nonce_field( 'sniptidy_emergency' ); ?>
			<?php if ( $on ) : ?>
				<strong><?php esc_html_e( 'SnipTidy safe mode is on. All output is paused.', 'sniptidy' ); ?></strong>
				<?php if ( ! self::forced() && current_user_can( 'edit_plugins' ) ) : ?>
					<button class="button button-primary st-resume" type="submit"><?php esc_html_e( 'Resume all active snippets', 'sniptidy' ); ?></button>
				<?php endif; ?>
			<?php else : ?>
				<dialog id="st-stop-dialog" class="st-dialog" aria-labelledby="st-stop-title">
					<p id="st-stop-title"><?php printf( 
			/* translators: Number of active snippets. */
			esc_html( _n( 'Pause output of the %d active snippet across the entire site?', 'Pause output of all %d active snippets across the entire site?', (int) $count, 'sniptidy' ) ), (int) $count ); // SnipTidy beta.2: singular wording for one snippet. ?></p>
					<button type="button" class="button" data-st-cancel autofocus>Cancel</button>
					<button class="button button-primary" type="submit" name="confirmed" value="1">Pause All</button>
				</dialog>
				<?php wp_enqueue_script( 'sniptidy-stop', plugins_url( 'assets/stop.min.js', dirname( __DIR__ ) . '/sniptidy.php' ), array(), SNIPTIDY_VERSION, true ); ?>
				<button class="button" type="button" data-st-stop><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><?php echo $dashboard ? esc_html__( 'SnipTidy Emergency Stop', 'sniptidy' ) : esc_html__( 'Emergency Stop', 'sniptidy' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
	}

	private static function forced(): bool {
		return ( defined( 'SNIPTIDY_SAFE_MODE' ) && SNIPTIDY_SAFE_MODE ) || wp_is_recovery_mode();
	}

	public static function toggle(): void {
		$stop = isset( $_POST['stop'] ) ? sanitize_key( wp_unslash( $_POST['stop'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! in_array( $stop, array( '0', '1' ), true )
			|| ( '0' === $stop && ( ! current_user_can( 'edit_plugins' ) || self::forced() ) ) ) {
			wp_die( esc_html__( 'This recovery action is unavailable.', 'sniptidy' ), '', 403 );
		}
		check_admin_referer( 'sniptidy_emergency' );
		if ( '1' === $stop && '1' !== ( isset( $_POST['confirmed'] ) ? sanitize_key( wp_unslash( $_POST['confirmed'] ) ) : '' ) ) { wp_die( esc_html__( 'Confirm Emergency Stop first.', 'sniptidy' ), '', 400 ); }
		update_option( Runtime::OPTION, $stop );
		if ( '0' === $stop ) {
			delete_option( 'sniptidy_reactivated' );
		}
		if ( (bool) $stop !== Runtime::emergency() ) {
			wp_die( esc_html__( 'Could not update safe mode.', 'sniptidy' ) );
		}
		$url = admin_url( current_user_can( 'edit_plugins' ) ? 'admin.php?page=sniptidy' : 'index.php' );
		if (current_user_can('edit_plugins')) {
			$query = wp_parse_url(wp_get_referer() ?: '',PHP_URL_QUERY);
			parse_str((string)$query,$params);
			foreach (array('s','status','st_order','language','st_folder','st_tag','paged') as $key) {
				if (isset($params[$key]) && is_string($params[$key])) $url=add_query_arg($key,rawurlencode(sanitize_text_field($params[$key])),$url);
			}
		}
		wp_safe_redirect( '0' === $stop ? add_query_arg( 'st_resumed', 1, $url ) : $url );
		exit;
	}

	public static function disabled_switch( int $id, string $reason ): void {
		printf( '<button type="button" class="st-switch" role="switch" disabled aria-disabled="true" aria-checked="false" aria-label="%s" aria-describedby="st-reason-%d" data-id="%d" title="%s"><span aria-hidden="true"></span>%s</button> ', esc_attr__( 'Live output', 'sniptidy' ), (int) $id, (int) $id, esc_attr( $reason ), esc_html__( 'Off', 'sniptidy' ) );
		printf( '<small class="st-switch-reason" id="st-reason-%d">%s</small>', (int) $id, esc_html( $reason ) );
	}

	public static function buttons( int $id, int $version, string $status, ?string $language, bool $changed, bool $blank = false, bool $editor = false, string $invalid = "" ): void {
		$actions = array();
		if ( in_array( $status, array( 'archived', 'trash' ), true ) ) {
			$actions['restore'] = __( 'Restore for Editing', 'sniptidy' );
		} else {
			if ( $blank && $changed && 'active' === $status ) {
				printf( '<button type="button" class="button" data-st-change="activate" data-id="%d" data-version="%d">%s</button> ', (int) $id, (int) $version, esc_html__( 'Publish Draft', 'sniptidy' ) );
			}
			if ( !$invalid && ! $blank && $changed && ! Runtime::emergency() && in_array( $language, Runtime::LANGUAGES, true ) ) {
				$actions['activate'] = 'active' === $status ? __( 'Publish Draft', 'sniptidy' ) : __( 'Activate', 'sniptidy' );
			}
			if ( $editor && 'active' !== $status && isset( $actions['activate'] ) ) {
				printf( '<button type="button" class="button" data-st-change="activate" data-id="%d" data-version="%d">%s</button> ', (int) $id, (int) $version, esc_html__( 'Publish Draft', 'sniptidy' ) );
			}
			if ( 'active' !== $status && ! isset( $actions['activate'] ) ) {
				$reason = match ( true ) {
					'' !== $invalid => $invalid,
					Runtime::emergency() => __( 'Emergency Stop is on. Resume output before activating.', 'sniptidy' ),
					! in_array( (string) $language, Runtime::LANGUAGES, true ) => __( 'This snippet type is no longer supported. Copy its content to a CSS, HTML or text snippet.', 'sniptidy' ),
					$blank => __( 'Add code and save to enable activation.', 'sniptidy' ),
					default => __( 'Save a draft to enable activation.', 'sniptidy' ),
				};
				self::disabled_switch( $id, $reason );
			}
			if ( 'active' === $status ) {
				if ($invalid) echo '<button class="button" disabled>Publish Draft</button><small class="st-switch-reason">'.esc_html($invalid).'</small>';
				$actions['pause'] = __( 'Deactivate', 'sniptidy' );
			}
			$actions['archive'] = __( 'Archive', 'sniptidy' );
		}
		if ( 'trash' !== $status ) {
			$actions['trash'] = __( 'Trash', 'sniptidy' );
		}
		// SnipTidy beta.2: an Off snippet whose newer draft was never published turns back on with its last live version.
		$resume = null;
		if ( 'inactive' === $status && isset( $actions['activate'] ) ) {
			global $wpdb;
			$previous = Lifecycle::paused_revision( $id );
			$draft    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT draft_id FROM %i WHERE id = %d', $wpdb->prefix . 'sniptidy_snippets', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $previous && (int) $previous['id'] !== $draft && true === Runtime::validate( $previous['language'], $previous['source'] ) ) {
				$resume = (int) $previous['revision_no'];
			}
		}
		foreach ( $actions as $key => $label ) {
			if ( 'activate' === $key && null !== $resume ) {
				printf( '<button type="button" class="st-switch" role="switch" title="%s" aria-label="%s" aria-checked="false" data-st-change="resume" data-live="%d" data-id="%d" data-version="%d"><span aria-hidden="true"></span>%s</button> ', esc_attr__( 'Turn the last live version back on', 'sniptidy' ), esc_attr__( 'Live output', 'sniptidy' ), (int) $resume, (int) $id, (int) $version, esc_html__( 'Off', 'sniptidy' ) );
				continue;
			}
			if ( 'pause' === $key || ( 'activate' === $key && 'active' !== $status ) ) {
				// SnipTidy beta.1 (L-4): amber "Paused" style while Emergency Stop is on.
				printf( '<button type="button" class="st-switch%s" role="switch" title="Toggle live output" aria-label="%s" aria-checked="%s" data-st-change="%s" data-id="%d" data-version="%d"><span aria-hidden="true"></span>%s</button> ', ( 'pause' === $key && Runtime::emergency() ) ? ' st-paused' : '', esc_attr__( 'Live output', 'sniptidy' ), 'pause' === $key ? 'true' : 'false', esc_attr( $key ), (int) $id, (int) $version, esc_html( 'pause' === $key ? ( Runtime::emergency() ? __( 'Paused', 'sniptidy' ) : __( 'On', 'sniptidy' ) ) : __( 'Off', 'sniptidy' ) ) );
				continue;
			}
			printf( '<button type="button" class="button" data-st-change="%s" data-id="%d" data-version="%d">%s</button> ', esc_attr( $key ), (int) $id, (int) $version, esc_html( $label ) );
		}
	}

	public static function purge(): void {
		global $wpdb;
		check_ajax_referer( 'sniptidy_draft', 'nonce' );
		if ( ! current_user_can('manage_options') || ! current_user_can('edit_plugins') || ! Schema::ready() ) { wp_send_json_error( 'Permission denied.',403 ); }
		if ( isset( $_POST['list_trash'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,lock_version,title FROM %i WHERE status='trash'", $wpdb->prefix.'sniptidy_snippets' ), ARRAY_A );
			wp_send_json_success( $rows );
		}
		if ( 'delete' !== ( isset( $_POST['confirmed'] ) ? sanitize_key( wp_unslash( $_POST['confirmed'] ) ) : '' ) || ! self::delete_trashed( absint($_POST['id'] ?? 0), absint($_POST['version'] ?? 0) ) ) { wp_send_json_error( 'Cannot delete. Refresh Trash and check the current revision.',409 ); }
		wp_send_json_success();
	}

	public static function delete_trashed( int $id, int $version ): bool {
		global $wpdb;
		if ( ! $id || ! current_user_can('manage_options') || ! current_user_can('edit_plugins') || false === $wpdb->query('START TRANSACTION') ) { return false; }
		$done = false;
		$table = $wpdb->prefix.'sniptidy_';
		try {
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id=%d AND status='trash' AND lock_version=%d FOR UPDATE", $table.'snippets', $id, $version ) ) ) { return false; }
			foreach ( array('links','jobs','autosaves','events','revisions') as $name ) {
				if ( false === $wpdb->delete( $table.$name, array('snippet_id'=>$id) ) ) { return false; }
			}
			if ( 1 !== $wpdb->delete( $table.'snippets', array('id'=>$id) ) ) { return false; }
			$done = false !== $wpdb->query('COMMIT');
			return $done;
		} finally {
			if ( ! $done ) { $wpdb->query('ROLLBACK'); }
		}
	}

	public static function change(): void {
		check_ajax_referer( 'sniptidy_draft', 'nonce' );
		// SnipTidy beta.1: capability check here too (defense in depth; Lifecycle::change checks again).
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sniptidy' ), 403 );
		}
		$action = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$result = Lifecycle::change(
			absint( wp_unslash( $_POST['id'] ?? 0 ) ),
			absint( wp_unslash( $_POST['version'] ?? 0 ) ),
			$action
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), $result->get_error_data()['status'] ?? 500 );
		}
		Admin::respond( $result );
	}
}
