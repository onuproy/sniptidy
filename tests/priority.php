<?php
/** Run in the disposable WordPress CLI site. */
use SnipTidy\{Diagnostics, Storage, Lifecycle, Runtime, Preview};

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$css = "h3 {\n    color: red !important;\n}";
foreach ( array(
	$css => true,
	'h3{color:red!important}' => true,
	'.tag {color: blue ! IMPORTANT; padding: 2px!important;}' => true,
	'h3 { color: red !important: }' => false,
	'h3 { color: red !important !important; }' => false,
	'h3 { color: !important; }' => false,
	'h3 {color: red!important blue;}' => false,
	'h3 {color: url(x) !important;}' => false,
	'h3 {display:none!important;}' => true,
) as $candidate => $expected ) {
	$preview = Preview::document( array( 'language' => 'css', 'source' => $candidate ) );
	if ( $expected !== ( true === Runtime::validate( 'css', $candidate ) )
		|| $expected !== empty( Diagnostics::issues( 'css', $candidate ) )
		|| $expected !== ( is_string( $preview ) && str_contains( $preview, Runtime::compact_css( $candidate ) ) ) ) {
		throw new RuntimeException( $candidate );
	}
}
echo "PASS 9 CSS priority checks across validation, diagnostics and preview\n";
$draft = Storage::save( 0, 0, 'Priority test', 'css', $css );
$live = Lifecycle::change( $draft['id'], $draft['lock_version'], 'activate' );
if ( is_wp_error( $live ) || $live['live']['source'] !== $css ) {
	throw new RuntimeException( 'Activation failed' );
}
Runtime::load();
$inline = wp_styles()->get_data( 'sniptidy-' . $live['id'], 'after' );
if ( ! in_array( 'h3 { color: red !important; }', $inline, true ) ) {
	throw new RuntimeException( 'Missing priority in output' );
}
echo "PASS active inline CSS retains !important\n";
$bad = str_replace( 'important;', 'important:', $css );
$edit = Storage::save( $live['id'], $live['lock_version'], 'Priority test', 'css', $bad );
$blocked = Lifecycle::change( $edit['id'], $edit['lock_version'], 'activate' );
if ( ! is_wp_error( $blocked ) || 2 !== $blocked->get_error_data()['line'] || Storage::get( $edit['id'] )['live']['source'] !== $css ) {
	throw new RuntimeException( 'Invalid draft isolation failed' );
}
echo "PASS invalid line 2 blocked without replacing live CSS\n";
Lifecycle::change( $edit['id'], $edit['lock_version'], 'trash' );
