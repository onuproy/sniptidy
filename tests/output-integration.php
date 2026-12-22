<?php
use SnipTidy\{Storage, Lifecycle, Placement, Preview, Runtime};
if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) { exit( 1 ); }
$verify = static function ( $ok, $label ) {
	if ( is_wp_error( $ok ) || ! $ok ) { throw new RuntimeException( $label . ( is_wp_error( $ok ) ? $ok->get_error_message() : '' ) ); }
	echo "PASS $label\n";
};
$code = "<?php\necho 'Hello World';";
foreach ( array( 'body', 'footer', 'before_content', 'after_content', 'after_paragraph', 'shortcode' ) as $pos ) {
	$input = array( 'position' => $pos, 'language' => 'php', 'source' => $code );
	$doc = Preview::document( $input );
	$verify( is_string( $doc ) && 1 === substr_count( $doc, 'Hello World' ) && ! str_contains( $doc, '<?php' ), "PHP test $pos" );
}
$verify( ! Placement::matches( Placement::parse( array( 'audience' => 'guest' ), 'php' ) ), 'Guest rule excludes logged-in user' );
$verify( ! Placement::matches( Placement::parse( array( 'start_at' => '2099-01-01T00:00' ), 'php' ) ), 'Future PHP hidden' );
$item = Storage::save( 0, 0, 'PHP test', 'php', $code, array( 'position' => 'shortcode', 'audience' => 'logged_in' ) );
$verify( $item, 'PHP save' );
$id = $item['id'];
$tag = '[sniptidy id="' . $id . '"]';
try {
	$verify( '' === do_shortcode( $tag ), 'Draft hidden' );
	$item = Lifecycle::change( $id, $item['lock_version'], 'activate' );
	$verify( $item, 'PHP activation' );
	$verify( str_contains( do_shortcode( $tag ), 'Hello World' ), 'Live PHP shortcode' );
	$bad = Storage::save( $id, $item['lock_version'], 'Broken', 'php', 'echo ;' );
	$verify( $bad, 'Invalid PHP saved' );
	$verify( is_wp_error( Lifecycle::change( $id, $bad['lock_version'], 'activate' ) ) && str_contains( do_shortcode( $tag ), 'Hello World' ), 'Invalid PHP preserves live' );
} finally {
	Lifecycle::change( $id, Storage::get( $id )['lock_version'], 'trash' );
}
