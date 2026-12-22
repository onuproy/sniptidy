<?php
/** Private recovery copies. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().

use WP_Error;

final class Autosave {
	public static function register(): void {
		add_action( 'wp_ajax_sniptidy_autosave', array( self::class, 'request' ) );
	}

	private static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'edit_plugins' );
	}

	public static function panel( int $id ): void {
		if ( ! self::allowed() ) {
			return;
		}
		wp_localize_script( 'sniptidy-admin', 'snipRecovery', array(
			'available' => __( 'Private Recovery Copy Available', 'sniptidy' ),
			'stale'     => __( 'A newer draft exists. Recover the older edits as a new copy.', 'sniptidy' ),
			'confirm'   => __( 'Replace the text currently in the editor?', 'sniptidy' ),
			'discard'   => __( 'Discard this recovery copy?', 'sniptidy' ),
			'saved'     => __( 'Recovery copy saved. This is not a saved revision.', 'sniptidy' ),
			'failed'    => __( 'Recovery unavailable or changed in another tab. Keep this tab open and save your edits manually.', 'sniptidy' ),
		) );
		?>
		<div id="st-recovery" data-user="<?php echo (int) get_current_user_id(); ?>" data-id="<?php echo (int) $id; ?>">
			<span role="status"></span>
			<span class="st-recovery-actions" hidden>
				<button type="button" class="button" id="st-recover"><?php esc_html_e( 'Recover', 'sniptidy' ); ?></button>
				<button type="button" class="button" id="st-discard"><?php esc_html_e( 'Discard Recovery Copy', 'sniptidy' ); ?></button>
			</span>
		</div>
		<?php
	}

	public static function request(): void {
		if ( 'POST' !== Runtime::method() || ! self::allowed() || ! check_ajax_referer( 'sniptidy_draft', 'nonce', false ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sniptidy' ), 403 );
		}
		$result = self::process( wp_unslash( $_POST ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), $result->get_error_data()['status'] ?? 500 );
		}
		wp_send_json_success( $result );
	}

	public static function process( array $input ): array|WP_Error {
		global $wpdb;
		if ( ! self::allowed() ) {
			return new WP_Error( 'sniptidy_denied', __( 'Permission denied.', 'sniptidy' ), array( 'status' => 403 ) );
		}
		$id      = filter_var( $input['id'] ?? null, FILTER_VALIDATE_INT );
		$op      = $input['op'] ?? '';
		$invalid = new WP_Error( 'sniptidy_invalid', __( 'Invalid recovery request.', 'sniptidy' ), array( 'status' => 400 ) );
		if ( false === $id || $id < 0 || ! in_array( $op, array( 'read', 'write', 'discard' ), true ) ) {
			return $invalid;
		}
		$table = $wpdb->prefix . 'sniptidy_autosaves';
		$user  = get_current_user_id();
		$error = new WP_Error( 'sniptidy_recovery', __( 'Recovery failed.', 'sniptidy' ), array( 'status' => 500 ) );
		$clash = new WP_Error( 'sniptidy_stale', __( 'Recovery copy changed.', 'sniptidy' ), array( 'status' => 409 ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $error;
		}
		$done = false;
		try {
			$base = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT draft_id,lock_version,status FROM %i WHERE id=%d FOR UPDATE', $wpdb->prefix . 'sniptidy_snippets', $id ) ) : null;
			if ( $id && ( ! $base || ! in_array( $base->status, array( 'draft', 'active', 'inactive' ), true ) ) ) {
				return $clash;
			}
			$key = array( 'snippet_id' => $id, 'user_id' => $user );
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT payload_json,saved_gmt FROM %i WHERE snippet_id=%d AND user_id=%d FOR UPDATE', $table, $id, $user ) );
			if ( $wpdb->last_error ) {
				return $error;
			}
			if ( $row && $row->saved_gmt < gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) {
				if ( false === $wpdb->delete( $table, $key ) ) {
					return $error;
				}
				$row = null;
			}
			$data = $row ? json_decode( $row->payload_json, true ) : null;
			if ( 'read' !== $op && ( $input['token'] ?? '' ) !== ( $data['token'] ?? '' ) ) {
				return $clash;
			}
			if ( 'discard' === $op ) {
				if ( false === $wpdb->delete( $table, $key ) ) {
					return $error;
				}
				$data = null;
			} elseif ( 'write' === $op ) {
				$version = filter_var( $input['version'] ?? null, FILTER_VALIDATE_INT );
				if ( $version !== (int) ( $base->lock_version ?? 0 ) ) {
					return $clash;
				}
				$source = $input['source'] ?? null;
				$title  = $input['title'] ?? null;
				$lang   = $input['language'] ?? null;
				if ( ! is_string( $title ) || ! preg_match( '/^.{0,190}$/usD', $title ) || ! is_string( $source ) || strlen( $source ) > 262144 || ! preg_match( '//u', $source ) || ! in_array( $lang, array( 'php', 'css', 'xml', 'text', 'html', 'js' ), true ) ) {
					return $invalid;
				}
				$data = compact( 'id', 'version', 'source', 'title' );
				$data['language'] = $lang;
				foreach ( array( 'position', 'target', 'device', 'page_id', 'paragraph', 'audience', 'content_type', 'exclude_ids', 'start_at', 'end_at' ) as $field ) {
					if ( isset( $input[ $field ] ) && is_scalar( $input[ $field ] ) ) {
						$data[ $field ] = substr( (string) $input[ $field ], 0, 'exclude_ids' === $field ? 1024 : 24 );
					}
				}
				$data['token']    = wp_generate_uuid4();
				$fields = array(
					'base_revision_id' => $base->draft_id ?? null,
					'payload_json'     => wp_json_encode( $data ),
					'saved_gmt'        => current_time( 'mysql', true ),
				);
				$written = $row ? $wpdb->update( $table, $fields, $key ) : $wpdb->insert( $table, $fields + $key );
				if ( 1 !== $written ) {
					return $error;
				}
			}
			$done = false !== $wpdb->query( 'COMMIT' );
			return $done ? array( 'saved' => $row->saved_gmt ?? '', 'copy' => 'read' === $op ? $data : null, 'token' => $data['token'] ?? '', 'version' => (int) ( $base->lock_version ?? 0 ) ) : $error;
		} finally {
			if ( ! $done ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}
}
