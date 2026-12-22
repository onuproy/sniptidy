<?php
/** Exercise real published revisions and export the rendered article in the disposable lab. */
use SnipTidy\{Storage,Lifecycle,Runtime};
if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
global $wp_query, $wp_the_query, $post;
$wp_query = $wp_the_query = new WP_Query();
$post = new WP_Post( (object) array( 'ID' => 15, 'post_type' => 'page', 'post_password' => '', 'filter' => 'raw' ) );
$wp_query->is_page = $wp_query->is_singular = $wp_query->in_the_loop = true;
$wp_query->queried_object = $post;
$wp_query->queried_object_id = 15;
$purges = array();
add_action( 'litespeed_purge_url', static function ( $url ) use ( &$purges ) { $purges[] = $url; } );
$items = array();
try {
	foreach ( array(
		'before_content' => 'Before content · Pages only',
		'after_paragraph' => 'After paragraph 2 · Logged in',
		'after_content' => 'After content · Entire site',
		'shortcode' => 'Shortcode · Published HTML',
		'footer' => 'Excluded guest message',
	) as $position => $message ) {
		$settings = array( 'position' => $position, 'paragraph' => 2, 'content_type' => 'before_content' === $position ? 'page' : 'all',
			'audience' => match ( $position ) { 'footer' => 'guest', 'after_paragraph' => 'logged_in', default => 'all' } );
		$item = Storage::save( 0, 0, 'Lab output', 'html', '<strong>' . $message . '</strong>', $settings );
		if ( is_wp_error( $item ) ) { throw new RuntimeException( $item->get_error_message() ); }
		$items[ $position ] = Lifecycle::change( $item['id'], $item['lock_version'], 'activate' );
	}
	if ( count( $purges ) !== 5 || $purges[0] !== home_url( '/' ) ) { throw new RuntimeException( 'Missing cache invalidation' ); }
	Runtime::load();
	$tag = '[sniptidy id="' . $items['shortcode']['id'] . '"]';
	$article = apply_filters( 'the_content', "<p>First paragraph.</p>\n<p>Second paragraph.</p>\n<p>Third paragraph.</p>\n\n" . $tag );
	ob_start();
	wp_footer();
	$footer = ob_get_clean();
	$previous = -1;
	foreach ( array( 'Before content', 'First paragraph', 'Second paragraph', 'After paragraph 2', 'Third paragraph', 'Shortcode ·', 'After content' ) as $label ) {
		$offset = strpos( $article, $label );
		if ( false === $offset || $offset <= $previous || 1 !== substr_count( $article, $label ) ) { throw new RuntimeException( $label ); }
		$previous = $offset;
	}
	if ( str_contains( $footer . $article, 'Excluded guest message' ) || str_contains( $footer, 'Shortcode ·' ) ) { throw new RuntimeException( 'Audience or embed leaked' ); }
	echo "PASS content order, shortcode, audience exclusion and URL purge action\n";
	if ( isset( $argv[1] ) ) {
		file_put_contents( $argv[1], '<!doctype html><meta charset="utf-8"><title>SnipTidy | Rendered article</title><style>body{background:#eff4f7;color:#18304a;font:18px system-ui;margin:5vh auto;width:min(90%,880px)}article{background:white;border-radius:16px;padding:22px 36px}strong{display:block;padding:13px 18px;background:#ddf6ef;color:#075e54;border-radius:8px;margin:10px 0}h1{font-size:32px}small{color:#476481}</style><small>SNIPTIDY / LOCAL WORDPRESS / LOGGED IN</small><h1>Published snippet placements</h1><article>' . $article . '</article><p>Guest-only footer excluded · ' . esc_html( $tag ) . '</p>' );
	}
} finally {
	foreach ( $items as $item ) { Lifecycle::change( $item['id'], $item['lock_version'], 'trash' ); }
}
