<?php
/** Run in the disposable integration site after runtime.php. */
use SnipTidy\{Storage, Lifecycle, Placement, Runtime, Controls};

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$check( 'head' === Placement::parse( array(), 'css' )['position'] && 'footer' === Placement::parse( array(), 'html' )['position'], 'Legacy defaults' );
$check( ! Placement::parse( array( 'target' => 'single' ), 'css' ) && ! Placement::parse( array( 'position' => 'head' ), 'html' ), 'Invalid targeting rejected' );
$rules = array( 'position' => 'footer', 'device' => 'mobile' );
$css = '.demo { color: teal; }';
$draft = Storage::save( 0, 0, 'Placement test', 'css', $css, $rules );
$id = $draft['id'];
$live = Lifecycle::change( $id, $draft['lock_version'], 'activate' );
$edit = Storage::save( $id, $live['lock_version'], $live['title'], 'css', $css, array( 'target' => 'single', 'page_id' => 123 ) );
$check( $edit['draft_id'] !== $live['draft_id'] && $edit['active_id'] === $live['active_id'] && ! Placement::matches( $edit['placement'] ), 'Placement edit isolated from live and non-matching page excluded' );
$restore = Storage::restore( $id, $edit['lock_version'], $live['draft_id'] );
$check( 'mobile' === $restore['placement']['device'] && 'footer' === $restore['placement']['position'], 'Revision restores placement' );
ob_start();
Controls::buttons( $id, $restore['lock_version'], 'active', 'css', true );
$html = ob_get_clean();
$check( str_contains( $html, 'aria-checked="true"' ) && str_contains( $html, 'Publish draft' ), 'Switch and publish are separate' );
Runtime::load();
ob_start();
do_action( 'wp_footer' );
$output = ob_get_clean();
$check( str_contains( $output, '@media (max-width: 767px) {' . $css ), 'Mobile CSS emitted at footer' );
Lifecycle::change( $id, $restore['lock_version'], 'trash' );
