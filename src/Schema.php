<?php
/**
 * Per-site database schema.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().

final class Schema {
	private const OPTION  = 'sniptidy_schema_version';
	private const VERSION = '1';

	public static function ready(): bool {
		return self::VERSION === (string) get_option( self::OPTION, '0' );
	}

	public static function install(): bool {
		global $wpdb;

		// Never attempt to downgrade a newer installation.
		if ( (int) get_option( self::OPTION, '0' ) > (int) self::VERSION ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$prefix  = $wpdb->prefix . 'sniptidy_';
		$charset = $wpdb->get_charset_collate();

		foreach ( self::definitions() as $suffix => $columns ) {
			$columns = str_replace( "\r\n", "\n", $columns );
			$table = $prefix . $suffix;
			if ( strlen( $table ) > 64 ) {
				return false;
			}

			// dbDelta reports intended changes, not whether each DDL query succeeded.
			dbDelta( "CREATE TABLE {$table} (\n{$columns}\n) ENGINE=InnoDB {$charset};" );
			if ( $wpdb->last_error || ! self::verify( $table, $columns ) ) {
				return false;
			}
		}

		update_option( self::OPTION, self::VERSION );
		return self::ready();
	}

	private static function verify( string $table, string $columns ): bool {
		global $wpdb;

		// Draft writes rely on transactional storage.
		$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( ! $status || 'InnoDB' !== $status->Engine ) {
			return false;
		}

		$fields = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		if ( $wpdb->last_error || ! $fields ) {
			return false;
		}

		$indexes = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ) ) as $index ) {
			$name = $index->Key_name;
			if ( 'PRIMARY' !== $name ) {
				$name = ( $index->Non_unique ? 'KEY ' : 'UNIQUE KEY ' ) . $name;
			}
			$indexes[ $name ][ (int) $index->Seq_in_index ] = $index->Column_name;
		}

		foreach ( explode( "\n", $columns ) as $line ) {
			$line = trim( $line, " \t,\r" );
			if ( preg_match( '/^(.+) +\\(([^)]+)\\)$/', $line, $match ) && str_contains( $line, 'KEY ' ) ) {
				$key = rtrim( $match[1] );
				$key = 'PRIMARY KEY' === $key ? 'PRIMARY' : $key;
				$actual = $indexes[ $key ] ?? array();
				ksort( $actual );
				if ( implode( ',', $actual ) !== $match[2] ) {
					return false;
				}
			} elseif ( ! in_array( explode( ' ', $line )[0], $fields, true ) ) {
				return false;
			}
		}
		return true;
	}

	private static function definitions(): array {
		return array(
			'snippets'  => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				uuid char(36) NOT NULL,
				title varchar(190) NOT NULL,
				status varchar(24) NOT NULL DEFAULT 'draft',
				draft_id bigint(20) unsigned DEFAULT NULL,
				active_id bigint(20) unsigned DEFAULT NULL,
				lock_version bigint(20) unsigned NOT NULL DEFAULT 0,
				owner_id bigint(20) unsigned DEFAULT NULL,
				creator_id bigint(20) unsigned NOT NULL,
				created_gmt datetime NOT NULL,
				editor_id bigint(20) unsigned DEFAULT NULL,
				edited_gmt datetime DEFAULT NULL,
				updated_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY uuid (uuid),
				KEY status_updated (status,updated_gmt),
				KEY creator_date (creator_id,created_gmt),
				KEY editor_date (editor_id,edited_gmt)",
			'revisions' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				snippet_id bigint(20) unsigned NOT NULL,
				revision_no bigint(20) unsigned NOT NULL,
				language varchar(24) NOT NULL,
				source longtext NOT NULL,
				settings_json longtext NOT NULL,
				author_id bigint(20) unsigned NOT NULL,
				validation_state varchar(20) NOT NULL DEFAULT 'pending',
				validator_version varchar(48) DEFAULT NULL,
				checked_gmt datetime DEFAULT NULL,
				created_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY snippet_revision (snippet_id,revision_no)",
			'terms'     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(16) NOT NULL,
				label varchar(190) NOT NULL,
				parent_id bigint(20) unsigned DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY kind_parent (kind,parent_id)",
			'links'     => "snippet_id bigint(20) unsigned NOT NULL,
				term_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (snippet_id,term_id),
				KEY term_id (term_id)",
			'events'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				snippet_id bigint(20) unsigned NOT NULL,
				revision_id bigint(20) unsigned DEFAULT NULL,
				actor_id bigint(20) unsigned DEFAULT NULL,
				initiated_by bigint(20) unsigned DEFAULT NULL,
				previous_status varchar(24) DEFAULT NULL,
				next_status varchar(24) DEFAULT NULL,
				event_type varchar(32) NOT NULL,
				result_code varchar(48) DEFAULT NULL,
				created_gmt datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY snippet_date (snippet_id,created_gmt),
				KEY created_gmt (created_gmt)",
			'jobs'      => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				snippet_id bigint(20) unsigned NOT NULL,
				revision_id bigint(20) unsigned DEFAULT NULL,
				request_id char(36) NOT NULL,
				state varchar(20) NOT NULL,
				scheduled_gmt datetime DEFAULT NULL,
				claimed_gmt datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY request_id (request_id),
				KEY due (state,scheduled_gmt),
				KEY snippet_id (snippet_id)",
			'autosaves' => "snippet_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				base_revision_id bigint(20) unsigned DEFAULT NULL,
				payload_json longtext NOT NULL,
				saved_gmt datetime NOT NULL,
				PRIMARY KEY  (snippet_id,user_id),
				KEY saved_gmt (saved_gmt)",
		);
	}
}
