<?php
/** Disposable CLI site only. */
use SnipTidy\{Storage, Lifecycle, Runtime, Preview, Diagnostics};
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	echo "PASS $label\n";
};
$source = 'document.querySelector(".article-title").textContent = "স্নিপেট প্রস্তুত";' . "\n"
	. 'document.querySelector(".article-title").style.color = "#075e54";' . "\n"
	. 'document.querySelector("#missing").textContent = "Skip";' . "\n"
	. 'document.querySelector(".intro").textContent = "<strong>Literal text</strong>";';
$check( true === Runtime::validate( 'js', $source ), 'Four supported statements' );
foreach ( array( 'alert(1);', 'while (true) {}', 'document.querySelector("body").textContent = "A";', 'document.querySelector("#test").innerHTML = "Hello";', 'document.querySelector(".intro").style.color = "red";', 'document.querySelector(".intro").textContent = 1;' ) as $bad ) {
	$check( is_wp_error( Runtime::validate( 'js', $bad ) ), 'Blocked unsupported code ' . $bad );
}
$check( is_wp_error( Runtime::validate( 'js', str_repeat( $source . "\n", 6 ) ) ), 'Statement limit' );
$bad = $source . "\ninvalid();";
$check( 5 === Diagnostics::issues( 'js', $bad )[0]['line'] && is_wp_error( Preview::document( array( 'language'=>'js', 'source'=>$bad ) ) ), 'Line five reported and preview blocked' );
$preview = Preview::document( array( 'language'=>'js', 'source'=>$source ) );
$check( str_contains( $preview, "script-src 'nonce-" ) && str_contains( $preview, 'nonce="' ) && ! str_contains( $preview, '<strong>Literal' ), 'Nonce preview and escaped data' );
$item = Storage::save( 0, 0, 'DOM test', 'js', $source, array( 'device' => 'desktop' ) );
$id = $item['id'];
try {
	$live = Lifecycle::change( $id, $item['lock_version'], 'activate' );
	$edit = Storage::save( $id, $live['lock_version'], 'Edited', 'js', $bad );
	$check( is_wp_error( Lifecycle::change( $id, $edit['lock_version'], 'activate' ) ) && Storage::get( $id )['active_id'] === $live['active_id'], 'Draft isolation' );
	Runtime::load();
	ob_start();
	wp_footer();
	$html = ob_get_clean();
	$check( str_contains( $html, 'min-width: 768px' ) && ! str_contains( $html, 'invalid();' ), 'Published desktop renderer only' );
	add_filter( 'pre_option_sniptidy_emergency', '__return_true' );
	ob_start();
	wp_footer();
	$stopped = ob_get_clean();
	remove_filter( 'pre_option_sniptidy_emergency', '__return_true' );
	$check( ! str_contains( $stopped, 'min-width: 768px' ), 'Emergency stop' );
	if ( isset( $argv[1] ) ) {
		preg_match_all( '~<script[^>]*>.*?</script>~s', $html, $scripts );
		$renderer = implode( '', array_filter( $scripts[0], static fn( $s ) => str_contains( $s, 'const [selector, property, value]' ) ) );
		$check( 1 === substr_count( $renderer, 'const [selector, property, value]' ), 'One DOM renderer' );
		$demo = '<!doctype html><meta charset="utf-8"><style>body{font:16px system-ui;padding:28px;color:#183349;background:#f4f8fb}article,iframe{background:white;border:1px solid #cbd8e2;border-radius:14px}article{padding:20px}iframe{width:100%;height:300px}small{color:#075e54;font-weight:600}</style>';
		$demo .= '<small>SNIPTIDY · ALPHA 13 / LOCAL WORDPRESS</small><h2>Published output · Desktop only</h2><article><h1 class="article-title">Original title</h1><p class="intro">Original text</p><p class="intro">Second match stays unchanged</p></article>' . $renderer;
		$demo .= '<h2>Isolated preview</h2><iframe sandbox="allow-scripts" srcdoc="' . htmlspecialchars( $preview, ENT_QUOTES, 'UTF-8' ) . '"></iframe>';
		file_put_contents( $argv[1], $demo );
	}
} finally {
	$last = Storage::get( $id );
	Lifecycle::change( $id, $last['lock_version'], 'trash' );
}
