<?php
/**
 * Run only against a disposable WordPress installation after loading wp-load.php,
 * activating SnipTidy and setting the current user to an administrator.
 * Fixtures remain in the test database for inspection.
 */

declare(strict_types=1);

use SnipTidy\Schema;
use SnipTidy\Storage;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || true !== SNIPTIDY_TESTING || ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

global $wpdb;

$expect = static function ( bool $ok, string $name ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
	echo "PASS $name\n";
};
$row = static function ( $result ): array {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}
	return $result;
};

$expect( current_user_can( 'manage_options' ), 'Admin fixture' );
$expect( Schema::ready() && Schema::install() && Schema::ready(), 'Repeat installation' );
$prefix = $wpdb->prefix . 'sniptidy_';
foreach ( array( 'snippets', 'revisions', 'terms', 'links', 'events', 'jobs', 'autosaves' ) as $suffix ) {
	$table = $prefix . $suffix;
	$expect( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ), $suffix );
}

$title = 'Draft ' . wp_generate_uuid4();
$css   = 'p { color: navy; }';
$first = $row( Storage::save( 0, 0, $title, 'css', $css ) );
$id    = (int) $first['id'];
$rev   = (int) $first['draft_id'];
$lock  = (int) $first['lock_version'];
$expect( $id > 0 && $rev > 0 && empty( $first['active_id'] ), 'New draft is offline' );

// Fixture only. The application must never activate snippets on save.
$changed = $wpdb->update(
	$prefix . 'snippets',
	array( 'active_id' => $rev, 'status' => 'active' ),
	array( 'id' => $id )
);
$expect( 1 === $changed, 'Seed an active revision' );
$broken = "p::before { content: 'বাংলা \\ 🎯\n";
$edit   = $row( Storage::save( $id, $lock, $title, 'css', $broken ) );
$next   = (int) $edit['lock_version'];
$expect( $next > $lock && (int) $edit['draft_id'] !== $rev, 'New revision and lock' );
$stale = Storage::save( $id, $lock, $title, 'css', 'stale' );
$expect( is_wp_error( $stale ) && 409 === ( $stale->get_error_data()['status'] ?? null ), 'Stale save rejected' );
$saved = $row( Storage::get( $id ) );
$expect( $broken === $saved['source'] && 'css' === $saved['language'], 'Exact invalid draft survives reload' );
$expect( $rev === (int) $saved['active_id'] && 'active' === $saved['status'], 'Live pointer unchanged' );
$restored = $row( Storage::restore( $id, $next, $rev ) );
$expect( $css === $restored['source'] && (int) $restored['draft_id'] > (int) $edit['draft_id'] && $rev === (int) $restored['active_id'], 'Restore creates an independent draft' );
$history = $wpdb->get_col( $wpdb->prepare( "SELECT source FROM {$prefix}revisions WHERE snippet_id = %d ORDER BY revision_no", $id ) );
$expect( array( $css, $broken, $css ) === $history, 'No stale or overwritten revision' );
$actors = $wpdb->get_col( $wpdb->prepare( "SELECT actor_id FROM {$prefix}events WHERE snippet_id = %d", $id ) );
$expect( count( $actors ) >= 3 && array_unique( array_map( 'intval', $actors ) ) === array( get_current_user_id() ), 'History attributed to acting user' );

// Fail the event write and verify the draft and its revision roll back together.
$fail_event = static function ( string $query ) use ( $prefix ): string {
	if ( str_starts_with( strtoupper( ltrim( $query ) ), 'INSERT' ) && str_contains( $query, $prefix . 'events' ) ) {
		return 'SELECT * FROM (SELECT 1 AS id) AS fixture WHERE missing_test_column = 1';
	}
	return $query;
};
$previous = $wpdb->suppress_errors();
add_filter( 'query', $fail_event );
try {
	$failed = Storage::save( $id, (int) $restored['lock_version'], $title, 'css', 'rollback' );
} finally {
	remove_filter( 'query', $fail_event );
	$wpdb->suppress_errors( $previous );
}
$after = $row( Storage::get( $id ) );
$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$prefix}revisions WHERE snippet_id = %d", $id ) );
$expect( is_wp_error( $failed ) && 3 === (int) $count && $restored['draft_id'] === $after['draft_id'] && $restored['lock_version'] === $after['lock_version'], 'Event failure rolls back revision and pointers' );
