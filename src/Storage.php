<?php
/**
 * Persistence for authorized draft operations. No code evaluation.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy;

use WP_Error;

final class Storage {
	private static function failure(): WP_Error {
		return new WP_Error( 'sniptidy_storage', __( 'Database operation failed.', 'sniptidy' ), array( 'status' => 500 ) );
	}

	private static function missing(): WP_Error {
		return new WP_Error( 'sniptidy_missing', __( 'Snippet or revision not found.', 'sniptidy' ), array( 'status' => 404 ) );
	}

	public static function get( int $id ): array|WP_Error {
		return self::read( $id, false );
	}

	private static function read( int $id, bool $lock ): array|WP_Error {
		global $wpdb;
		$prefix = $wpdb->prefix . 'sniptidy_';
		$sql    = 'SELECT s.*, r.language, r.source, r.settings_json, r.validation_state, r.revision_no,
			l.revision_no AS live_revision_no, l.source AS live_source, l.language AS live_language, l.settings_json AS live_settings
			FROM %i s LEFT JOIN %i r ON r.snippet_id = s.id AND r.id = s.draft_id
			LEFT JOIN %i l ON l.snippet_id = s.id AND l.id = s.active_id
			WHERE s.id = %d';
		if ( $lock ) {
			$sql .= ' FOR UPDATE';
		}
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $prefix . 'snippets', $prefix . 'revisions', $prefix . 'revisions', $id ), ARRAY_A );
		if ( ! $row ) {
			return $wpdb->last_error ? self::failure() : self::missing();
		}
		foreach ( array( 'id', 'draft_id', 'active_id', 'lock_version', 'revision_no', 'creator_id', 'owner_id', 'editor_id' ) as $key ) {
			if ( isset( $row[ $key ] ) ) {
				$row[ $key ] = (int) $row[ $key ];
			}
		}
		$settings = json_decode( $row['settings_json'], true );
		$row['placement'] = is_array( $settings ) ? Placement::parse( $settings, $row['language'] ) : null;
		$row['live'] = null;
		if ( isset( $row['live_revision_no'] ) ) {
			$row['live_revision_no'] = (int) $row['live_revision_no'];
			$row['live'] = array(
				'source'      => $row['live_source'],
				'language'    => $row['live_language'],
				'revision_no' => $row['live_revision_no'],
				'placement'   => Placement::parse( json_decode( $row['live_settings'], true ) ?: array(), $row['live_language'] ),
			);
		}
		unset( $row['settings_json'], $row['live_settings'], $row['live_source'], $row['live_language'] );
		return $row['placement'] ? $row : self::failure();
	}

	public static function restore( int $id, int $version, int $revision_id ): array|WP_Error {
		global $wpdb;
		$revision = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT language, source, settings_json FROM %i WHERE snippet_id = %d AND id = %d',
				$wpdb->prefix . 'sniptidy_revisions',
				$id,
				$revision_id
			),
			ARRAY_A
		);
		if ( ! $revision ) {
			return $wpdb->last_error ? self::failure() : self::missing();
		}
		$settings = json_decode( $revision['settings_json'], true );
		if ( ! is_string( $settings['title'] ?? null ) ) {
			return self::failure();
		}
		return self::write( $id, $version, $settings['title'], $revision['language'], $revision['source'], 'restore', $settings );
	}

	public static function save( int $id, int $version, string $title, string $language, string $source, array $placement = array() ): array|WP_Error {
		return self::write( $id, $version, $title, $language, $source, $id ? 'edit' : 'create', $placement );
	}

	private static function write( int $id, int $version, string $title, string $language, string $source, string $action, array $placement ): array|WP_Error {
		$placement = Placement::parse( $placement, $language );
		if ( ! $placement ) {
			return new WP_Error( 'sniptidy_placement', __( 'Check the placement and page ID.', 'sniptidy' ), array( 'status' => 400 ) );
		}
		global $wpdb;
		$actor  = get_current_user_id();
		$prefix = $wpdb->prefix . 'sniptidy_';
		if ( ! $actor ) {
			return new WP_Error( 'sniptidy_denied', __( 'Sign in to save.', 'sniptidy' ), array( 'status' => 403 ) );
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::failure();
		}
		$committed = false;
		try {
			$now    = current_time( 'mysql', true );
			$status = 'draft';
			if ( $id ) {
				$current = self::read( $id, true );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
				$status = $current['status'];
			}
			if ( $version !== ( $current['lock_version'] ?? 0 ) || ! in_array( $status, array( 'draft', 'inactive', 'active' ), true ) ) {
				return new WP_Error( 'sniptidy_conflict', __( 'Reload the snippet before editing.', 'sniptidy' ), array( 'status' => 409 ) );
			}
			if ( 'edit' === $action && $current['source'] === $source && $current['title'] === $title && $current['language'] === $language && $current['placement'] === $placement ) {
				return $current;
			}
			if ( ! $id ) {
				$row = array(
					'uuid'         => wp_generate_uuid4(),
					'title'        => $title,
					'status'       => $status,
					'lock_version' => 0,
					'owner_id'     => $actor,
					'creator_id'   => $actor,
					'created_gmt'  => $now,
					'updated_gmt'  => $now,
				);
				if ( ! $wpdb->insert( $prefix . 'snippets', $row ) ) {
					return self::failure();
				}
				$id = (int) $wpdb->insert_id;
			}
			$revision = array(
				'snippet_id'       => $id,
				'revision_no'      => ( $current['revision_no'] ?? 0 ) + 1,
				'language'         => $language,
				'source'           => $source,
				'settings_json'    => wp_json_encode( array( 'title' => $title ) + $placement ),
				'author_id'        => $actor,
				'validation_state' => 'pending',
				'created_gmt'      => $now,
			);
			if ( ! $wpdb->insert( $prefix . 'revisions', $revision ) ) {
				return self::failure();
			}
			$draft = (int) $wpdb->insert_id;
			// Never modify active_id or the execution status on a draft write.
			$changes = array(
				'draft_id'     => $draft,
				'title'        => $title,
				'lock_version' => $version + 1,
				'updated_gmt'  => $now,
			);
			if ( 'create' !== $action ) {
				$changes['editor_id']  = $actor;
				$changes['edited_gmt'] = $now;
			}
			$where = array( 'id' => $id, 'lock_version' => $version );
			if ( 1 !== $wpdb->update( $prefix . 'snippets', $changes, $where ) ) {
				return self::failure();
			}
			$event = array(
				'snippet_id'      => $id,
				'revision_id'     => $draft,
				'actor_id'        => $actor,
				'initiated_by'    => $actor,
				'previous_status' => 'create' === $action ? null : $status,
				'next_status'     => $status,
				'event_type'      => $action,
				'result_code'     => 'ok',
				'created_gmt'     => $now,
			);
			if ( ! $wpdb->insert( $prefix . 'events', $event ) ) {
				return self::failure();
			}
			$result = self::get( $id );
			if ( is_wp_error( $result ) || $result['source'] !== $source || false === $wpdb->query( 'COMMIT' ) ) {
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
