<?php
/**
 * Disposable WordPress fixture. Use the same bootstrap as integration.php.
 * Exercises storage directly, below the HTTP authorization layer.
 */

declare(strict_types=1);

use SnipTidy\Storage;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || true !== SNIPTIDY_TESTING || ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

global $wpdb;

$assert_history = static function ( bool $ok, string $label ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$assert_history( current_user_can( 'manage_options' ), 'History test administrator' );
$creator = get_current_user_id();
$initial = Storage::save( 0, 0, 'Initial', 'css', 'p {}' );
$other   = Storage::save( 0, 0, 'Other', 'css', 'a {}' );
$assert_history( is_array( $initial ) && is_array( $other ) && null === $initial['editor_id'], 'Creation has no last editor' );
$target = $initial['id'];
$second = wp_insert_user(
	array(
		'user_login' => 'fixture-' . wp_generate_uuid4(),
		'user_pass'  => wp_generate_password( 48 ),
		'role'       => 'subscriber',
	)
);
$assert_history( ! is_wp_error( $second ), 'Second storage actor fixture' );
try {
	wp_set_current_user( $second );
	$edited = Storage::save( $target, $initial['lock_version'], 'Edited', 'css', 'p { color: teal; }' );
	$assert_history(
		is_array( $edited ) && $creator === $edited['creator_id'] && $initial['created_gmt'] === $edited['created_gmt']
		&& $second === $edited['editor_id'] && ! empty( $edited['edited_gmt'] ),
		'New editor preserves creation metadata'
	);
} finally {
	wp_set_current_user( $creator );
}

$repeat = Storage::save( $target, $edited['lock_version'], $edited['title'], $edited['language'], $edited['source'] );
$assert_history( $edited === $repeat, 'Identical save preserves editor, timestamps and pointers' );
$foreign = Storage::restore( $target, $edited['lock_version'], $other['draft_id'] );
$assert_history(
	is_wp_error( $foreign ) && 404 === ( $foreign->get_error_data()['status'] ?? null )
	&& Storage::get( $target ) === $edited && Storage::get( $other['id'] ) === $other,
	'Cross-snippet restore rejected without changing either snippet'
);
foreach ( array( 'events' => 'actor_id', 'revisions' => 'author_id' ) as $suffix => $field ) {
	$ids = $wpdb->get_col(
		$wpdb->prepare( 'SELECT %i FROM %i WHERE snippet_id = %d ORDER BY id', $field, $wpdb->prefix . 'sniptidy_' . $suffix, $target )
	);
	$assert_history( array( $creator, $second ) === array_map( 'intval', $ids ), "Only create and edit recorded in $suffix" );
}
