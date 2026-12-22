<?php
/** Run in the disposable WordPress CLI test site. */
use SnipTidy\{Storage, Lifecycle, Runtime};

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$assert_embed = static function ( bool $valid, string $label ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$assert_embed( shortcode_exists( 'sniptidy' ) && '' === do_shortcode( '[sniptidy id="1x"]' ), 'Shortcode registered and strict ID checked' );
preg_match( "/html: '([^']+)'/", file_get_contents( dirname( __DIR__ ) . '/assets/admin.js' ), $suggestions );
$assert_embed( ! empty( $suggestions[1] ), 'Editor HTML suggestions available' );
foreach ( explode( ' ', $suggestions[1] ) as $tag_name ) {
	$value = 'br' === $tag_name ? '<br>' : "<$tag_name>Hello</$tag_name>";
	$assert_embed( true === Runtime::validate( 'html', $value ) && Runtime::formatted( 'html', $value ) === $value, "Suggestion $tag_name supported" );
}
foreach ( range( 1, 6 ) as $level ) {
	$heading = "<h$level>Hello</h$level>";
	$input = array( 'language' => 'html', 'position' => 'shortcode', 'source' => $heading );
	$assert_embed( ! SnipTidy\Diagnostics::issues( 'html', $heading ) && str_contains( SnipTidy\Preview::document( $input ), $heading ), "Heading h$level diagnostics and preview" );
}
foreach ( array( '<h7>Hello</h7>', '<h3>Hello</h2>', '<p><h3>Hello</h3></p>', '<h3 onclick="demo">Hello</h3>', '<h2><h3>Hello</h3></h2>' ) as $invalid ) {
	$assert_embed( is_wp_error( Runtime::validate( 'html', $invalid ) ), 'Invalid or unsupported heading rejected' );
}
foreach ( array(
	array( 'html', '<h3>Hello</h3>', array( 'position' => 'shortcode' ), '<h3>Hello</h3>' ),
	array( 'html', '<strong>Visible</strong>', array( 'position' => 'shortcode' ), '<strong>Visible</strong>' ),
	array( 'text', '<b>[sniptidy]</b>', array( 'position' => 'shortcode', 'device' => 'mobile' ), 'sniptidy-embed-mobile">&lt;b&gt;&#x5B;sniptidy&#x5D;&lt;/b&gt;' ),
	array( 'text', 'Excluded', array( 'position' => 'shortcode', 'target' => 'single', 'page_id' => 432109 ), '' ),
	array( 'text', 'Automatic', array( 'position' => 'footer' ), '' ),
) as list( $language, $source, $settings, $expected ) ) {
	$record = Storage::save( 0, 0, 'Embed test', $language, $source, $settings );
	if ( is_wp_error( $record ) ) {
		throw new RuntimeException( $record->get_error_message() );
	}
	$embed_id = $record['id'];
	$tag = '[sniptidy id="' . $embed_id . '"]';
	try {
		$assert_embed( '' === do_shortcode( $tag ), 'Unpublished embed hidden' );
		$record = Lifecycle::change( $embed_id, $record['lock_version'], 'activate' );
		$output = do_shortcode( $tag );
		$assert_embed( str_replace('id="sniptidy-'.$embed_id.'"','id="sniptidy-'.$embed_id.'-2"',$output) === do_shortcode( '[sniptidy id=" ' . $embed_id . ' "]' ), 'Whitespace around shortcode ID' );
		$assert_embed( '' === $expected ? '' === $output : str_contains( $output, $expected ), 'Placement and formatting respected' );
		$record = Storage::save( $embed_id, $record['lock_version'], 'Edited', 'text', 'Private revision', array( 'position' => 'shortcode' ) );
		$assert_embed( str_replace('id="sniptidy-'.$embed_id.'"','id="sniptidy-'.$embed_id.'-3"',$output) === do_shortcode( $tag ), 'Draft edits isolated' );
		add_filter( 'pre_option_' . Runtime::OPTION, '__return_true' );
		try {
			$assert_embed( '' === do_shortcode( $tag ), 'Emergency stop respected' );
		} finally {
			remove_filter( 'pre_option_' . Runtime::OPTION, '__return_true' );
		}
		$record = Lifecycle::change( $embed_id, $record['lock_version'], 'pause' );
		$assert_embed( '' === do_shortcode( $tag ), 'Paused embed hidden' );
	} finally {
		$record = Storage::get( $embed_id );
		Lifecycle::change( $embed_id, $record['lock_version'], 'trash' );
	}
}
