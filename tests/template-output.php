<?php
/** Run each mode separately in a disposable WordPress CLI site. */
use SnipTidy\{Storage, Lifecycle};
if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$mode = $argv[1] ?? 'missing';
$_SERVER['REQUEST_METHOD'] = 'GET';
http_response_code( 200 );
global $wp_query;
$wp_query->is_home = 'inner' !== $mode;
$wp_query->is_singular = true;
$wp_query->queried_object_id = 15;
$wp_query->queried_object = (object) array( 'ID' => 15 );
add_filter( 'pre_option_show_on_front', static fn() => 'posts' );
$items = array();
try {
	foreach ( array( 'head' => ( 'inner' === $mode ? 'all' : 'front' ), 'footer' => 'single', 'exclude' => 'single', 'every' => 'all' ) as $key => $target ) {
		$rules = array( 'position' => 'footer' === $key ? 'footer' : 'head', 'target' => $target, 'page_id' => 'exclude' === $key ? 16 : 15 );
		$item = Storage::save( 0, 0, 'Template test', 'css', ".test-$key { color: #075e54 !important; }", $rules );
		$items[] = Lifecycle::change( $item['id'], $item['lock_version'], 'activate' );
	}
	ob_start();
	$level = ob_get_level();
	do_action_ref_array( 'wp', array( &$GLOBALS['wp'] ) );
	echo '<!doctype html><html><head>';
	if ( 'normal' === $mode ) {
		wp_head();
	}
	echo '</head><body>Content';
	if ( ! in_array( $mode, array( 'inner', 'missing' ), true ) ) {
		wp_footer();
	}
	echo '</body></html>';
	while ( ob_get_level() > $level ) {
		ob_end_flush();
	}
	$html = ob_get_clean();
	[ $head, $body ] = explode( '</head>', $html, 2 );
	foreach ( array( 'head' => $head, 'footer' => $body, 'every' => $head ) as $key => $part ) {
		if ( 1 !== substr_count( $html, ".test-$key " ) || ! str_contains( $part, ".test-$key { color: #075e54 !important; }" ) || str_contains( $html, '.test-exclude ' ) ) {
			throw new RuntimeException( "Failed $mode $key" );
		}
	}
	echo "PASS $mode placement and targeting\n";
} finally {
	foreach ( $items as $item ) {
		Lifecycle::change( $item['id'], $item['lock_version'], 'trash' );
	}
}
