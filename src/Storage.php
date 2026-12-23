<?php
/**
 * Persistence for authorized draft operations. No code evaluation.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().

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
		if ( $lock ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT s.*, r.language, r.source, r.settings_json, r.validation_state, r.revision_no,
			l.revision_no AS live_revision_no, l.source AS live_source, l.language AS live_language, l.settings_json AS live_settings
			FROM %i s LEFT JOIN %i r ON r.snippet_id = s.id AND r.id = s.draft_id
			LEFT JOIN %i l ON l.snippet_id = s.id AND l.id = s.active_id
			WHERE s.id = %d FOR UPDATE', $prefix . 'snippets', $prefix . 'revisions', $prefix . 'revisions', $id ), ARRAY_A );
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT s.*, r.language, r.source, r.settings_json, r.validation_state, r.revision_no,
			l.revision_no AS live_revision_no, l.source AS live_source, l.language AS live_language, l.settings_json AS live_settings
			FROM %i s LEFT JOIN %i r ON r.snippet_id = s.id AND r.id = s.draft_id
			LEFT JOIN %i l ON l.snippet_id = s.id AND l.id = s.active_id
			WHERE s.id = %d', $prefix . 'snippets', $prefix . 'revisions', $prefix . 'revisions', $id ), ARRAY_A );
		}
		if ( ! $row ) {
			return $wpdb->last_error ? self::failure() : self::missing();
		}
		foreach ( array( 'id', 'draft_id', 'active_id', 'lock_version', 'revision_no', 'creator_id', 'owner_id', 'editor_id' ) as $key ) {
			if ( isset( $row[ $key ] ) ) {
				$row[ $key ] = (int) $row[ $key ];
			}
		}
		$settings = json_decode( $row['settings_json'], true );
		$row['change_label'] = $settings['_changes'] ?? '';
		$row['placement'] = is_array( $settings ) ? Placement::parse( $settings, $row['language'] ) : null;
		$row['live'] = null;
		if ( isset( $row['live_revision_no'] ) ) {
			$row['live_revision_no'] = (int) $row['live_revision_no'];
			$row['live'] = array(
				'title'       => json_decode( $row['live_settings'], true )['title'] ?? $row['title'],
				'source'      => $row['live_source'],
				'language'    => $row['live_language'],
				'revision_no' => $row['live_revision_no'],
				'placement'   => Placement::parse( json_decode( $row['live_settings'], true ) ?: array(), $row['live_language'] ),
			);
		}
		unset( $row['settings_json'], $row['live_settings'], $row['live_source'], $row['live_language'] );
		return $row['placement'] ? $row : self::failure();
	}

	public static function php_checkpoint( int $id, int $before ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'sniptidy_revisions';
		$checked = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, revision_no FROM %i WHERE snippet_id = %d AND language = 'php'
			AND validation_state = 'php_checked' AND revision_no < %d ORDER BY revision_no DESC LIMIT 1",
			$table, $id, $before
		), ARRAY_A );
		// Inspect at most three newer legacy drafts without modifying their history.
		$legacy = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, revision_no, source FROM %i WHERE snippet_id = %d AND language = 'php'
			AND validation_state = 'pending' AND revision_no < %d AND revision_no > %d ORDER BY revision_no DESC LIMIT 3",
			$table, $id, $before, $checked['revision_no'] ?? 0
		), ARRAY_A );
		foreach ( $legacy ?: array() as $row ) {
			if ( ! Diagnostics::issues( 'php', $row['source'] ) ) {
				unset( $row['source'] );
				return $row;
			}
		}
		return $checked;
	}

	public static function restore( int $id, int $version, int $revision_id, bool $code_only = false ): array|WP_Error {
		global $wpdb;
		$revision = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT revision_no, language, source, settings_json FROM %i WHERE snippet_id = %d AND id = %d',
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
		if ( $code_only ) {
			$current = self::get( $id );
			if ( is_wp_error( $current ) ) { return $current; }
			if ( $current['language'] !== $revision['language'] ) { return new WP_Error( 'language', __( 'Language differs. Restore code and settings together.', 'sniptidy' ), array( 'status' => 400 ) ); }
			$settings = $current['placement'] + array( 'title' => $current['title'] );
		}
		return self::write( $id, $version, $settings['title'], $revision['language'], $revision['source'], 'restore', $settings, $revision_id, (int)$revision['revision_no'] );
	}

	public static function save( int $id, int $version, string $title, string $language, string $source, array $placement = array() ): array|WP_Error {
		return self::write( $id, $version, $title, $language, $source, $id ? 'edit' : 'create', $placement );
	}

	private static function write( int $id, int $version, string $title, string $language, string $source, string $action, array $placement, int $from=0, int $number=0 ): array|WP_Error {
		$raw = $placement;
		$placement = Placement::parse( $placement, $language );
		if ( ! $placement ) {
			return Placement::problem( $raw, $language );
		}
		global $wpdb;
		$actor  = get_current_user_id();
		$prefix = $wpdb->prefix . 'sniptidy_';
		if ( ! $actor ) {
			return new WP_Error( 'sniptidy_denied', __( 'Sign in to save.', 'sniptidy' ), array( 'status' => 403 ) );
		}
		// Keep every draft, including invalid PHP. Never parse it inside a write lock.
		$state = 'pending';
		if ( 'php' === $language ) {
			$state = Diagnostics::issues( 'php', $source ) ? 'php_issue' : 'php_checked';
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
				return new WP_Error( 'sniptidy_conflict', __( 'A newer draft exists or the snippet is read-only.', 'sniptidy' ), array( 'status' => 409, 'latest' => in_array( $status, array( 'draft','inactive','active' ), true ) ? (int) ( $current['lock_version'] ?? 0 ) : 0 ) );
			}
			if ( $id && $current['source'] === $source && $current['title'] === $title && $current['language'] === $language && $current['placement'] == $placement ) {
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
			$changes = array();
			if ($from) $changes[] = ((int)($current['active_id'] ?? 0)===$from ? 'Copied from Live v' : 'Restored from v').$number;
			if (!isset($current)) $changes[]='Created';
			else {
				if ($current['source']!==$source) $changes[]='Code';
				if ($current['language']!==$language) $changes[]='Language';
				if ($current['title']!==$title) $changes[]='Title';
				foreach ($placement as $key=>$value) {
					if (($current['placement'][$key] ?? null)!=$value) $changes[]=ucwords(str_replace('_',' ',$key));
				}
			}
			$revision = array(
				'snippet_id'       => $id,
				'revision_no'      => ( $current['revision_no'] ?? 0 ) + 1,
				'language'         => $language,
				'source'           => $source,
				'settings_json'    => wp_json_encode( array( 'title' => $title, '_changes'=>implode(' · ',$changes) ) + $placement ),
				'author_id'        => $actor,
				'validation_state' => $state,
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
