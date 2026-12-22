<?php
/** Run under the disposable integration test bootstrap only. */
use SnipTidy\Autosave;
use SnipTidy\Storage;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || true !== SNIPTIDY_TESTING || ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
$verify = static function ( bool $value ): void {
	if ( ! $value ) {
		throw new RuntimeException( 'Recovery assertion failed.' );
	}
};
$draft = Storage::save( 0, 0, 'Recovery', 'php', 'echo 1;' );
foreach ( array( 0, $draft['id'] ) as $sid ) {
	$args = array( 'id' => $sid );
	$read = array( 'op' => 'read' ) + $args;
	$verify( null === Autosave::process( $read )['copy'] );
	$write = array( 'op' => 'write', 'language' => 'php', 'title' => '', 'source' => 'echo !!!', 'version' => $sid ? 1 : 0 ) + $args;
	$reply = Autosave::process( $write );
	$verify( ! empty( $reply['token'] ) );
	$verify( is_wp_error( Autosave::process( $write ) ) );
	$verify( 'echo !!!' === Autosave::process( $read )['copy']['source'] );
	$verify( $draft === Storage::get( $draft['id'] ) );
	$verify( ! is_wp_error( Autosave::process( array( 'op' => 'discard', 'token' => $reply['token'] ) + $args ) ) );
	$verify( null === Autosave::process( $read )['copy'] );
}
echo "PASS Recovery isolation, stale token rejection and discard\n";
