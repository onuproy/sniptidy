<?php
/** Automatic recovery using disposable WordPress fixtures. */
declare(strict_types=1);

use SnipTidy\{Controls, Lifecycle, Recovery, Storage};

if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || true !== SNIPTIDY_TESTING || ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
global $wpdb;
$check = static function ( bool $ok, string $name ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
	echo "PASS recovery $name\n";
};
$snapshot = static function ( int $id ) use ( $wpdb ): object {
	return $wpdb->get_row( $wpdb->prepare(
		'SELECT s.id AS snippet_id, s.lock_version, r.id, r.language, r.settings_json, r.source
		FROM %i s JOIN %i r ON r.id=s.active_id AND r.snippet_id=s.id WHERE s.id=%d',
		$wpdb->prefix . 'sniptidy_snippets', $wpdb->prefix . 'sniptidy_revisions', $id
	) );
};
foreach ( array( 'first', 'restore', 'audience', 'language' ) as $case ) {
	$title = 'QA rollback ' . wp_generate_uuid4();
	$draft = Storage::save( 0, 0, $title, 'text', 'original' );
	$id = $draft['id'];
	try {
		$live = Lifecycle::change( $id, $draft['lock_version'], 'activate' );
		$first = $snapshot( $id );
		if ( 'first' !== $case ) {
			$rules = 'audience' === $case ? array( 'audience' => 'logged_in' ) : array();
			$draft = Storage::save( $id, $live['lock_version'], $title, 'language' === $case ? 'html' : 'text', 'replacement', $rules );
			$live = Lifecycle::change( $id, $draft['lock_version'], 'activate' );
			Recovery::fail( $first, 'validation' );
			$check( Storage::get( $id )['active_id'] === $draft['draft_id'], "$case ignores stale request" );
		}
		$row = $snapshot( $id );
		Recovery::fail( $row, 'validation' );
		$after = Storage::get( $id );
		if ( 'restore' === $case ) {
			$check( 'active' === $after['status'] && $after['active_id'] === (int) $first->id && 'original' === $after['live']['source'], 'previous published revision restored' );
		} else {
			$check( 'inactive' === $after['status'] && null === $after['active_id'], "$case paused" );
		}
		$check( $after['draft_id'] === $draft['draft_id'] && $after['source'] === $draft['source'], "$case preserves draft" );
		Recovery::fail( $row, 'validation' );
		$check( Storage::get( $id )['lock_version'] === $after['lock_version'] && $after['lock_version'] === $live['lock_version'] + 1, "$case single transition" );
	} finally {
		$current = Storage::get( $id );
		$trash = Lifecycle::change( $id, $current['lock_version'], 'trash' );
		if ( ! is_wp_error( $trash ) ) {
			Controls::delete_trashed( $id, $trash['lock_version'] );
		}
	}
}

$title = 'QA actual rendering ' . wp_generate_uuid4();
$opts = array( 'position' => 'shortcode' );
$saved = Storage::save( 0, 0, $title, 'text', 'QA previous version', $opts );
$id = $saved['id'];
$tag = '[sniptidy id="' . $id . '"]';
$throw = static function ( $escaped, $raw ) {
	if ( 'QA renderer exception' === $raw ) {
		throw new RuntimeException( 'Simulated local output failure' );
	}
	return $escaped;
};
try {
	$published = Lifecycle::change( $id, $saved['lock_version'], 'activate' );
	$check( str_contains( do_shortcode( $tag ), 'QA previous version' ), 'initial shortcode renders' );
	$next = Storage::save( $id, $published['lock_version'], $title, 'text', 'QA renderer exception', $opts );
	Lifecycle::change( $id, $next['lock_version'], 'activate' );
	add_filter( 'esc_html', $throw, 10, 2 );
	$check( '' === do_shortcode( $tag ), 'exception suppressed for failed output' );
	$check( str_contains( do_shortcode( $tag ), 'QA previous version' ), 'next render automatically recovered' );
	$check( Storage::get( $id )['draft_id'] === $next['draft_id'], 'failed draft remains editable' );
	$failed = $wpdb->get_row( $wpdb->prepare( 'SELECT event_type,result_code FROM %i WHERE snippet_id=%d ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'sniptidy_events', $id ) );
	$check( 'rollback' === $failed->event_type && 'runtime_error' === $failed->result_code, 'automatic event recorded' );
} finally {
	remove_filter( 'esc_html', $throw, 10 );
	$trash = Lifecycle::change( $id, Storage::get( $id )['lock_version'], 'trash' );
	if ( ! is_wp_error( $trash ) ) {
		Controls::delete_trashed( $id, $trash['lock_version'] );
	}
}
