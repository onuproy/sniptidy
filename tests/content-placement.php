<?php
/** Run in an isolated CLI WordPress request. */
use SnipTidy\ContentPlacement;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
global $wp_query, $wp_the_query, $post;
$original = array( $wp_query, $wp_the_query, $post ?? null );
try {
	$wp_query = $wp_the_query = new WP_Query();
	// Prevent get_post() from reloading the synthetic fixture from the database.
	$post = new WP_Post( (object) array( 'ID' => 15, 'post_password' => '', 'filter' => 'raw' ) );
	$wp_query->is_singular = true;
	$wp_query->queried_object_id = 15;
	$wp_query->queried_object = $post;
	$wp_query->in_the_loop = true;
	ContentPlacement::register( 'before_content', 'START', 0 );
	ContentPlacement::register( 'after_content', 'END', 0 );
	ContentPlacement::register( 'after_paragraph', '<p>X</p>', 1 );
	ContentPlacement::register( 'after_paragraph', 'Y', 2 );
	ContentPlacement::register( 'after_paragraph', 'Z', 2 );
	ContentPlacement::register( 'after_paragraph', 'NEVER', 3 );
	$first = '<!-- <p>skip</p> --><script>"<p>skip</p>"</script><template><p>skip</p></template><p class="intro">এক</p>';
	$second = '<P>Two</P>';
	$source = $first . $second;
	$check = static function ( $expected ) use ( $source ) {
		if ( ContentPlacement::render( $source ) !== $expected ) {
			throw new RuntimeException( 'Content placement mismatch' );
		}
	};
	$check( 'START' . $first . '<p>X</p>' . $second . 'YZEND' );
	$wp_query->in_the_loop = false;
	$check( $source );
	$wp_query->in_the_loop = true;
	$wp_query->queried_object_id = 16;
	$check( $source );
	$wp_query->queried_object_id = 15;
	add_filter( 'pre_option_sniptidy_emergency', '__return_true' );
	$check( $source );
	echo "PASS main post, paragraph boundaries, exclusions and emergency stop\n";
} finally {
	remove_filter( 'pre_option_sniptidy_emergency', '__return_true' );
	remove_filter( 'the_content', array( ContentPlacement::class, 'render' ), 99 );
	list( $wp_query, $wp_the_query, $post ) = $original;
}
