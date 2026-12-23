<?php
/** Explicit, atomic publication and lifecycle operations. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().

use WP_Error;

final class Lifecycle {
	private const TRANSITIONS = array(
		'activate' => array( 'active', array( 'draft', 'inactive', 'active' ) ),
		'pause'    => array( 'inactive', array( 'active' ) ),
		// SnipTidy beta.2: turn a paused snippet back on with the version that was live, not the newer draft.
		'resume'   => array( 'active', array( 'inactive' ) ),
		'archive'  => array( 'archived', array( 'draft', 'inactive', 'active' ) ),
		'trash'    => array( 'trash', array( 'draft', 'inactive', 'active', 'archived' ) ),
		'restore'  => array( 'inactive', array( 'archived', 'trash' ) ),
	);

	private static function failure(): WP_Error {
		return new WP_Error( 'sniptidy_storage', __( 'The status change could not be saved.', 'sniptidy' ), array( 'status' => 500 ) );
	}

	/**
	 * SnipTidy beta.2: the revision that was live when the snippet was last turned off by a person
	 * (auto-pauses after errors are skipped on purpose). Null when there is none.
	 */
	public static function paused_revision( int $id ): ?array {
		global $wpdb;
		$prefix = $wpdb->prefix . 'sniptidy_';
		$revision = $wpdb->get_row( $wpdb->prepare(
			"SELECT r.id, r.revision_no, r.language, r.source FROM %i e JOIN %i r ON r.id = e.revision_id AND r.snippet_id = e.snippet_id
			WHERE e.snippet_id = %d AND e.event_type = 'pause' ORDER BY e.id DESC LIMIT 1",
			$prefix . 'events', $prefix . 'revisions', $id
		), ARRAY_A );
		return $revision ?: null;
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

			if ( 'restore' === $action ) {
				$published = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE snippet_id=%d AND event_type='activate' LIMIT 1", $prefix . 'events', $id ) );
				if ( $wpdb->last_error ) { return self::failure(); }
				if ( ! $published ) { $next = 'draft'; }
			}
			$active = null;
			// Only an explicit publish of a saved blank draft may stop an active revision.
			if ( 'activate' === $action && 'active' === $row['status'] && ! empty( $row['draft_id'] )
				&& $row['draft_id'] !== $row['active_id'] && isset( $row['source'] )
				&& '' === trim( $row['source'], " \t\n\r\f\v" ) ) {
				$action = 'pause';
				$next = self::TRANSITIONS[ $action ][0];
			}
			if ( 'resume' === $action ) {
				$previous = self::paused_revision( $id );
				if ( ! $previous ) {
					return new WP_Error( 'sniptidy_conflict', __( 'No earlier live version was found. Publish the draft instead.', 'sniptidy' ), array( 'status' => 409 ) );
				}
				$row = array_merge( $row, array( 'draft_id' => (int) $previous['id'], 'language' => $previous['language'], 'source' => $previous['source'] ) );
			}
			if ( 'activate' === $action || 'resume' === $action ) {
				if ( Runtime::emergency() ) {
					return new WP_Error( 'sniptidy_emergency', __( 'Activation is disabled in safe mode.', 'sniptidy' ), array( 'status' => 403 ) );
				}
				if ( ! $row['draft_id'] || ! isset( $row['language'], $row['source'] ) ) {
					return self::failure();
				}
				// SnipTidy beta.1 (SEC-06): publishing site-wide CSS follows the core Additional CSS capability.
				if ( 'css' === $row['language'] && ! current_user_can( 'edit_css' ) && ! current_user_can( 'unfiltered_html' ) ) {
					return new WP_Error( 'sniptidy_css_permission', __( 'Publishing CSS requires the edit_css capability.', 'sniptidy' ), array( 'status' => 403 ) );
				}
				if ( 'js' === $row['language'] && ! current_user_can( 'unfiltered_html' ) ) {
					return new WP_Error( 'sniptidy_js_permission', __( 'Publishing JavaScript requires unfiltered_html.', 'sniptidy' ), array( 'status' => 403 ) );
				}
				$valid = Runtime::validate( $row['language'], $row['source'] );
				if ( true !== $valid ) {
					return is_wp_error( $valid ) ? $valid : self::failure();
				}
				$active = $row['draft_id'];
				// SnipTidy beta.1 (PERF-01): remember the verdict so front-end requests skip re-validation.
				if ( false === $wpdb->update( $prefix . 'revisions', array( 'validator_version' => SNIPTIDY_VALIDATOR, 'checked_gmt' => current_time( 'mysql', true ) ), array( 'id' => $active, 'snippet_id' => $id ) ) ) {
					return self::failure();
				}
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
				// SnipTidy beta.2: a resume is logged as an activation so recovery and restore treat it like any publish.
				'event_type'      => 'resume' === $action ? 'activate' : $action,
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
			if ( ( $row['active_id'] ?? null ) !== $active ) {
				self::invalidate( $row['live']['placement'] ?? null, $result['live']['placement'] ?? null );
			}
			return $result;
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}

	// Invalidate both the old and new audience after the transaction has committed.
	private static function invalidate( ?array ...$placements ): void {
		$urls = array();
		foreach ( array_filter( $placements ) as $rules ) {
			$url = 'single' === $rules['target'] ? get_permalink( $rules['page_id'] ) : home_url( '/' );
			if ( $url ) {
				$urls[ $url ] = true;
			}
		}
		foreach ( array_keys( $urls ) as $url ) {
			do_action( 'litespeed_purge_url', $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache public action.
		}
		do_action( 'sniptidy_output_changed', $placements );
	}
}
