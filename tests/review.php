<?php
/** Run in the disposable CLI site. */
use SnipTidy\{Storage, Lifecycle, Preview};

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$expect = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	echo "PASS $message\n";
};
$css = '.article-title { color: #075e54; font-weight: 700; line-height: 1.25; } .article-title:hover { color: #163652; }';
$first = Storage::save( 0, 0, 'Preview example', 'css', $css );
$id = $first['id'];
$published = Lifecycle::change( $id, $first['lock_version'], 'activate' );
$next = Storage::save( $id, $published['lock_version'], $first['title'], 'css', 'body { color:', array( 'device' => 'mobile' ) );
$expect( $next['live']['source'] === $css && 'all' === $next['live']['placement']['device'] && $next['live_revision_no'] === 1 && $next['revision_no'] === 2, 'Live and draft split' );
$expect( is_wp_error( Preview::document( $next ) ), 'Invalid CSS blocked in preview' );
$expect( is_wp_error( Lifecycle::change( $id, $next['lock_version'], 'activate' ) ), 'Invalid CSS blocked on publish' );
$expect( Storage::get( $id )['live']['source'] === $css, 'Failed publication preserves live' );
$html = Preview::document( array( 'source' => $css, 'language' => 'css', 'device' => 'mobile' ) );
$expect( str_contains( $html, 'default-src' ) && str_contains( $html, '@media (max-width: 767px)' ) && str_contains( $html, $css ), 'Restricted sample rendering' );
$expect( is_wp_error( Preview::document( array( 'language' => 'xml', 'source' => '<hello/>' ) ) ), 'Draft-only language blocked' );
$expect( str_contains( Preview::document( array( 'language' => 'text', 'source' => '<p>Hello</p>' ) ), '&lt;p&gt;' ), 'Text remains literal' );
$expect( Storage::get( $id )['lock_version'] === $next['lock_version'], 'Preview is read-only' );
Lifecycle::change( $id, $next['lock_version'], 'trash' );
$sample = Preview::document( array( 'language' => 'html', 'source' => '<h3>Html test Tag</h3>', 'position' => 'shortcode' ) );
$expect( str_contains( $sample, '<div class="sniptidy-output"><h3>Html test Tag</h3></div>' ) && ! str_contains( $sample, ':where(.sniptidy-output){padding' ), 'Shortcode heading without preview padding' );
