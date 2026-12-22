<?php
/** Run inside the disposable integration test site. */
use SnipTidy\Runtime;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}

foreach ( array(
	array( 'text', 'Plain message', true ),
	array( 'css', '.headline { color: #128576; font-weight: bold; }', true ),
	array( 'css', 'body { color:', false ),
	array( 'css', 'body { background: url(example.png); }', false ),
	array( 'html', '<p>A <strong>notice</strong></p>', true ),
	array( 'html', '<p><strong>Incomplete</p>', false ),
	array( 'html', '<p style="color:red">Example</p>', true ),
	array( 'php', 'echo 1;', false ),
	array( 'js', 'const value = 1;', false ),
	array( 'xml', '<root/>', false ),
) as list( $language, $source, $valid ) ) {
	if ( $valid !== ( true === Runtime::validate( $language, $source ) ) ) {
		throw new RuntimeException( 'Unexpected validation result for ' . $language );
	}
}
echo "PASS 10 publication policy cases\n";
foreach ( array( '', '    ', "\t", "\t\t\t", " \t  " ) as $indent ) {
	$source = "body{\n" . $indent . "background:red;\n}";
	if ( true !== Runtime::validate( 'css', $source ) || SnipTidy\Diagnostics::issues( 'css', $source ) || ! str_contains( SnipTidy\Preview::document( array( 'language' => 'css', 'source' => $source ) ), 'body{ background:red; }' ) ) {
		throw new RuntimeException( 'Indented CSS failure' );
	}
}
echo "PASS background:red with five indentation variants and preview\n";
if ( true !== Runtime::validate( 'css', 'body{background:#abc !important;}' ) || true === Runtime::validate( 'css', 'body{background:invalid;}' ) ) {
	throw new RuntimeException( 'Background value policy' );
}
echo "PASS background color priority and invalid value\n";
