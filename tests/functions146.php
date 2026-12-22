<?php
/** Local tests for fixed, text-only PHP helpers. */
use SnipTidy\PhpOutput;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}

foreach ( array(
	'echo "Site: " . get_bloginfo();' => esc_html( 'Site: ' . get_bloginfo( 'name' ) ),
	'echo "Site: " . get_bloginfo("name") . " " . home_url();' => esc_html( 'Site: ' . get_bloginfo( 'name' ) . ' ' . home_url() ),
	'echo ucwords(ltrim("  hello world"));' => 'Hello World',
	'echo ucfirst(rtrim("foo  ")) . lcfirst("BAR");' => 'FoobAR',
	'echo strlen("ক");' => '3',
	'echo strlen("");' => '0',
	'echo ucfirst("<b>test</b>");' => '&lt;b&gt;test&lt;/b&gt;',
) as $input => $expected ) {
	if ( PhpOutput::compile( $input ) !== $expected ) {
		throw new RuntimeException( 'Unexpected text helper result for ' . $input );
	}
}
foreach ( array( 'get_bloginfo("admin_email")', 'get_bloginfo("")', 'home_url("/path")', 'get_option("blogname")', 'trim()', 'strlen()', 'ucwords("abc", "a")', 'get_bloginfo("name", "display")' ) as $expression ) {
	if ( ! is_wp_error( PhpOutput::compile( 'echo ' . $expression . ';' ) ) ) {
		throw new RuntimeException( 'Unexpected helper accepted: ' . $expression );
	}
}
echo "PASS PHP text helpers (7 allowed, 8 rejected)\n";
