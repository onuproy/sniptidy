<?php
/** Explicit, atomic publication and lifecycle operations. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

use WP_Error;

final class Lifecycle {
	private const TRANSITIONS = array(
		'activate' => array( 'active', array( 'draft', 'inactive', 'active' ) ),
		'pause'    => array( 'inactive', array( 'active' ) ),
		'archive'  => array( 'archived', array( 'draft', 'inactive', 'active' ) ),
		'trash'    => array( 'trash', array( 'draft', 'inactive', 'active', 'archived' ) ),
		'restore'  => array( 'inactive', array( 'archived', 'trash' ) ),
	);

	private static function failure(): WP_Error {
		return new WP_Error( 'sniptidy_storage', __( 'The status change could not be saved.', 'sniptidy' ), array( 'status' => 500 ) );
	}

	public static function change( int $id, int $version, string $action ): array|WP_Error {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) ) {
			return new WP_Error( 'sniptidy_denied', __( 'Permission denied.', 'sniptidy' ), array( 'status' => 403 ) );
		}
		if ( ! isset( self::TRANSITIONS[ $action ] ) || $id < 1 || $version < 1 ) {
			return new WP_Error( 'sniptidy_invalid', __( 'Invalid status request.', 'sniptidy' ), array( 'status' => 400 ) );
		}

		list( $next, $allowed ) = self::TRANSITIONS[ $action ];
		$actor  = get_current_user_id();
		$prefix = $wpdb->prefix . 'sniptidy_';
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::failure();
		}
		$committed = false;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $prefix . 'snippets', $id ) );
			if ( $wpdb->last_error ) {
				return self::failure();
			}
			if ( ! $locked ) {
				return new WP_Error( 'sniptidy_missing', __( 'Snippet not found.', 'sniptidy' ), array( 'status' => 404 ) );
			}
			$row = Storage::get( $id );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			if ( $row['lock_version'] !== $version || ! in_array( $row['status'], $allowed, true ) ) {
				return new WP_Error( 'sniptidy_conflict', __( 'Reload the snippet and check its status.', 'sniptidy' ), array( 'status' => 409 ) );
			}

			$active = null;
			if ( 'activate' === $action ) {
				if ( Runtime::emergency() ) {
					return new WP_Error( 'sniptidy_emergency', __( 'Activation is disabled in safe mode.', 'sniptidy' ), array( 'status' => 403 ) );
				}
				if ( ! $row['draft_id'] || ! isset( $row['language'], $row['source'] ) ) {
					return self::failure();
				}
				$valid = Runtime::validate( $row['language'], $row['source'] );
				if ( true !== $valid ) {
					return is_wp_error( $valid ) ? $valid : self::failure();
				}
				$active = $row['draft_id'];
			}

			$now = current_time( 'mysql', true );
			$set = array(
				'active_id'    => $active,
				'status'       => $next,
				'updated_gmt'  => $now,
				'lock_version' => $version + 1,
			);
			$where = array( 'id' => $id, 'lock_version' => $version );
			if ( 1 !== $wpdb->update( $prefix . 'snippets', $set, $where ) ) {
				return self::failure();
			}
			if ( null === $active ) {
				$queued = array( 'snippet_id' => $id, 'state' => 'queued' );
				if ( false === $wpdb->update( $prefix . 'jobs', array( 'state' => 'cancelled' ), $queued ) ) {
					return self::failure();
				}
			}

			$event = array(
				'snippet_id'      => $id,
				'revision_id'     => $active ?? $row['active_id'] ?? $row['draft_id'],
				'actor_id'        => $actor,
				'initiated_by'    => $actor,
				'previous_status' => $row['status'],
				'next_status'     => $next,
				'event_type'      => $action,
				'result_code'     => 'ok',
				'created_gmt'     => $now,
			);
			if ( ! $wpdb->insert( $prefix . 'events', $event ) ) {
				return self::failure();
			}
			$result = Storage::get( $id );
			if ( is_wp_error( $result ) || $result['active_id'] !== $active || $result['status'] !== $next || false === $wpdb->query( 'COMMIT' ) ) {
				return self::failure();
			}
			$committed = true;
			return $result;
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}
}
