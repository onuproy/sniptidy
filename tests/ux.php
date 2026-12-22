<?php
use SnipTidy\{Controls,Storage,Library,Lifecycle};
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) { exit(1); }
foreach ( array(
	array( 'draft', 'css', true, 'Add code' ),
	array( 'inactive', 'xml', false, 'XML is draft-only' ),
	array( 'inactive', 'css', false, 'data-st-change="activate"' ),
	array( 'active', 'css', true, 'Publish Draft' ),
	array( 'archived', 'css', true, 'Restore for Editing' ),
) as list( $state, $lang, $blank, $expected ) ) {
	ob_start();
	Controls::buttons( 22, 1, $state, $lang, true, $blank );
	$html = ob_get_clean();
	if ( ! str_contains( $html, $expected ) || ( in_array( $state, array( 'draft', 'inactive' ), true ) && ( $blank || 'xml' === $lang ) && ( ! str_contains( $html, 'aria-disabled="true"' ) || str_contains( $html, 'data-st-change="activate"' ) ) ) ) {
		throw new RuntimeException( $expected );
	}
	echo "PASS controls $state $lang $expected\n";
}
$row = Storage::save( 0, 0, 'Empty CSS example', 'css', " \t\n" );
try {
	ob_start();
	Library::render();
	$list = ob_get_clean();
	if ( ! str_contains( $list, 'id="st-reason-' . $row['id'] . '"' ) ) { throw new RuntimeException( 'Missing library reason' ); }
	echo "PASS library query and visible empty reason\n";
} finally {
	Lifecycle::change( $row['id'], $row['lock_version'], 'trash' );
}
ob_start();
Controls::buttons( 1, 2, 'inactive', 'css', true, false, true );
$controls = ob_get_clean();
if ( 1 !== substr_count( $controls, 'Publish Draft' ) || ! str_contains( $controls, 'aria-checked="false"' ) ) { throw new RuntimeException('Publish missing'); }
echo "PASS saved inactive draft offers publish and off toggle\n";
foreach ( array( 'Arial, sans-serif', '"Open Sans", Arial, sans-serif', "'Times New Roman', serif", 'system-ui !important' ) as $font ) {
	if ( true !== SnipTidy\Runtime::validate( 'css', 'body{ font-family: ' . $font . '; }' ) ) { throw new RuntimeException( $font ); }
}
foreach ( array( 'url(example.png)', '"unfinished', 'Arial,,serif' ) as $font ) {
	if ( true === SnipTidy\Runtime::validate( 'css', 'body{ font-family: ' . $font . '; }' ) ) { throw new RuntimeException( $font ); }
}
echo "PASS font-family lists, quotes, priority and invalid values\n";
