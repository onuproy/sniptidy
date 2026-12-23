<?php
/** Fail closed on a failed published revision. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().

final class Recovery {
	/** Only an immediately superseded publication with identical targeting is eligible. */
	private static function previous( object $row ): ?int {
		global $wpdb;
		$events = $wpdb->get_results( $wpdb->prepare(
			"SELECT revision_id, previous_status, event_type FROM %i
			WHERE snippet_id = %d AND event_type IN ('activate','pause','archive','trash','restore','rollback','auto_pause')
			ORDER BY id DESC LIMIT 2",
			$wpdb->prefix . 'sniptidy_events', $row->snippet_id
		) );
		if ( ! isset( $events[1] ) || 'activate' !== $events[0]->event_type || 'activate' !== $events[1]->event_type
			|| 'active' !== $events[0]->previous_status || (int) $events[0]->revision_id !== (int) $row->id
			|| (int) $events[1]->revision_id === (int) $row->id ) {
			return null;
		}
		$prior = $wpdb->get_row( $wpdb->prepare(
			'SELECT id, language, source, settings_json FROM %i WHERE snippet_id = %d AND id = %d',
			$wpdb->prefix . 'sniptidy_revisions', $row->snippet_id, $events[1]->revision_id
		) );
		$previous = json_decode($prior->settings_json ?? '',true);
		$current = json_decode($row->settings_json,true);
		if (!is_array($previous) || !is_array($current)) return null;
		unset($previous['_changes'],$current['_changes']);
		if ( ! $prior || $prior->language !== $row->language || $previous !== $current
			|| true !== Runtime::validate( $prior->language, $prior->source ) ) {
			return null;
		}
		return (int) $prior->id;
	}

	public static function fail( object $row, string $reason ): void {
		global $wpdb;
		$id = (int) ( $row->snippet_id ?? 0 );
		$revision = (int) ( $row->id ?? 0 );
		$version = (int) ( $row->lock_version ?? 0 );
		// SnipTidy beta.1 (SEC-11): one recovery attempt per revision per request, so a visitor request never loops on writes.
		static $tried = array();
		if ( min( $id, $revision, $version ) < 1 || Runtime::emergency() || isset( $tried[ $revision ] ) ) {
			return;
		}
		$tried[ $revision ] = true;
		$prefix = $wpdb->prefix . 'sniptidy_';
		$active = null;
		$rules = null;
		try {
			$settings = json_decode( $row->settings_json, true );
			$rules = is_array( $settings ) ? Placement::parse( $settings, $row->language ) : null;
			if ( ! get_option( 'sniptidy_pause_only' ) && $rules && 'invalid_settings' !== $reason ) {
				$active = self::previous( $row );
			}
		} catch ( \Throwable ) {
			// A failed fallback check must never allow an unchecked revision to run.
			$active = null;
		}
		$next = $active ? 'active' : 'inactive';
		$now = current_time( 'mysql', true );
		$reason = in_array( $reason, array( 'invalid_settings', 'invalid_source' ), true ) ? $reason : 'runtime_error';
		$started = false;
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return;
			}
			$started = true;
			// A concurrent publish, pause or save makes this failure report stale.
			$where = array( 'id' => $id, 'lock_version' => $version, 'active_id' => $revision, 'status' => 'active' );
			$set = array( 'active_id' => $active, 'status' => $next, 'lock_version' => $version + 1, 'updated_gmt' => $now );
			if ( 1 !== $wpdb->update( $prefix . 'snippets', $set, $where ) ) {
				return;
			}
			if ( false === $wpdb->update( $prefix . 'jobs', array( 'state' => 'cancelled' ), array( 'snippet_id' => $id, 'state' => 'queued' ) ) ) {
				return;
			}
			$event = array(
				'snippet_id'      => $id,
				'revision_id'     => $revision,
				'previous_status' => 'active',
				'next_status'     => $next,
				'event_type'      => $active ? 'rollback' : 'auto_pause',
				'result_code'     => $reason,
				'created_gmt'     => $now,
			);
			if ( ! $wpdb->insert( $prefix . 'events', $event ) || false === $wpdb->query( 'COMMIT' ) ) {
				return;
			}
			$started = false;
			do_action( 'sniptidy_output_changed', array( $rules, $active ? $rules : null ) );
			$url = 'single' === ( $rules['target'] ?? '' ) ? get_permalink( $rules['page_id'] ) : home_url( '/' );
			if ( $url ) {
				do_action( 'litespeed_purge_url', $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache public action.
			}
		} catch ( \Throwable ) {
			// Keep failures in storage or cache integrations out of the visitor response.
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}
}
