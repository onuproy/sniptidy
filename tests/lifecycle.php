<?php
/** Run with the same disposable WordPress CLI fixture as integration.php. */
declare(strict_types=1);

use SnipTidy\Lifecycle;
use SnipTidy\Storage;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || true !== SNIPTIDY_TESTING || ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

global $wpdb;
$assert_state = static function ( bool $ok, string $name ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
	echo "PASS $name\n";
};
$prefix = $wpdb->prefix . 'sniptidy_';
$draft  = Storage::save( 0, 0, 'Lifecycle fixture', 'css', 'p { color: red; }' );
$assert_state( is_array( $draft ) && empty( $draft['active_id'] ), 'Lifecycle fixture' );
$id   = $draft['id'];
$live = Lifecycle::change( $id, $draft['lock_version'], 'activate' );
$assert_state( is_array( $live ) && $live['active_id'] === $draft['draft_id'] && 'active' === $live['status'], 'Valid CSS activated explicitly' );
$stale = Lifecycle::change( $id, $draft['lock_version'], 'pause' );
$assert_state( is_wp_error( $stale ) && 409 === $stale->get_error_data()['status'], 'Stale pause rejected' );
$invalid = Storage::save( $id, $live['lock_version'], $draft['title'], 'css', 'p { color red; }' );
$assert_state( is_array( $invalid ) && $invalid['active_id'] === $live['active_id'], 'Bad CSS saved as draft only' );
$failed = Lifecycle::change( $id, $invalid['lock_version'], 'activate' );
$assert_state( is_wp_error( $failed ) && Storage::get( $id ) === $invalid, 'Rejected CSS leaves active revision intact' );
$wpdb->insert( $prefix . 'jobs', array( 'snippet_id' => $id, 'state' => 'queued', 'request_id' => wp_generate_uuid4() ) );
$job = (int) $wpdb->insert_id;
$prior = $invalid;
foreach ( array( 'pause', 'archive', 'restore', 'trash', 'restore' ) as $action ) {
	$updated = Lifecycle::change( $id, $prior['lock_version'], $action );
	$expected_status = array( 'archive' => 'archived', 'trash' => 'trash' )[ $action ] ?? 'inactive';
	$assert_state(
		is_array( $updated ) && $updated['status'] === $expected_status && null === $updated['active_id']
		&& $updated['lock_version'] === $prior['lock_version'] + 1 && $updated['draft_id'] === $invalid['draft_id']
		&& $updated['edited_gmt'] === $invalid['edited_gmt'] && $updated['editor_id'] === $invalid['editor_id'],
		"Lifecycle $action preserves history and disables output"
	);
	if ( in_array( $action, array( 'archive', 'trash' ), true ) ) {
		$blocked = Lifecycle::change( $id, $updated['lock_version'], 'activate' );
		$assert_state( is_wp_error( $blocked ) && 409 === $blocked->get_error_data()['status'], "Cannot activate after $action" );
	}
	$prior = $updated;
}
$assert_state( 'cancelled' === $wpdb->get_var( $wpdb->prepare( 'SELECT state FROM %i WHERE id = %d', $prefix . 'jobs', $job ) ), 'Queued job cancelled' );
$events = $wpdb->get_col( $wpdb->prepare( 'SELECT event_type FROM %i WHERE snippet_id = %d ORDER BY id', $prefix . 'events', $id ) );
$assert_state( array( 'create', 'activate', 'edit', 'pause', 'archive', 'restore', 'trash', 'restore' ) === $events, 'Ordered lifecycle audit' );
