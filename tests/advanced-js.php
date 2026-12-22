<?php
/** Local CLI regression tests for the declarative JavaScript editor. */
declare(strict_types=1);

use SnipTidy\{DomActions, Preview};

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || true !== SNIPTIDY_TESTING || ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
$check = static function ( bool $ok, string $label ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS advanced JS $label\n";
};
$preview = static fn( string $source ) => Preview::document( array( 'language' => 'js', 'source' => $source ) );
$selector = 'document.querySelector(".intro").';
$by_id = 'document.getElementById("headline").';
$lines = array(
	$selector . 'classList.add("qa-visible");',
	$by_id . 'classList.remove("qa-hidden");',
	$selector . 'classList.toggle("qa-selected");',
	$by_id . 'style.fontWeight = "700";',
	$selector . 'style.fontSize = "18px";',
	$selector . 'style.textAlign = "center";',
	$selector . 'textContent = "বাংলা";',
	$by_id . 'style.color = "#a1B2c3";',
	$selector . 'style.backgroundColor = "#fafafa";',
	'console.log("QA ready");',
);
$source = "  // QA ignored\r\n\r\n" . implode( "\r\n", $lines );
$parsed = DomActions::parse( $source );
$check( is_array( $parsed ) && 10 === count( $parsed ), 'mixed actions ignore comments and blank lines' );
$html = $preview( $source );
$check( is_string( $html ) && str_contains( $html, 'qa-selected' ) && str_contains( $html, 'QA ready' ) && ! str_contains( $html, 'QA ignored' ), 'preview carries action data' );
$check( preg_match( "/script-src 'nonce-([a-f0-9]+)'/", $html, $match ) && str_contains( $html, 'nonce="' . $match[1] . '"' ), 'preview nonce matches policy' );
$check( 20 === count( DomActions::parse( $source . "\n" . $source ) ), 'twenty actions accepted' );
foreach ( array( 'fontWeight' => array( '100', '900' ), 'fontSize' => array( '1px', '200px' ), 'textAlign' => array( 'left', 'right', 'start', 'end' ) ) as $property => $values ) {
	foreach ( $values as $value ) {
		$check( is_array( DomActions::parse( $selector . 'style.' . $property . ' = "' . $value . '";' ) ), "$property accepts $value" );
	}
}
foreach ( array(
	'weight too low' => $selector . 'style.fontWeight = "0";',
	'weight too high' => $selector . 'style.fontWeight = "1000";',
	'size zero' => $selector . 'style.fontSize = "0px";',
	'size too large' => $selector . 'style.fontSize = "201px";',
	'invalid alignment' => $selector . 'style.textAlign = "absolute";',
	'multiple tokens' => $by_id . 'classList.add("one two");',
	'unsupported method' => $selector . 'remove();',
	'expression' => 'console.log(document.title);',
	'second statement' => 'console.log("hello"); alert(1);',
	'empty actions' => '// comments only',
	'action limit' => $source . "\n" . $source . "\n" . $lines[0],
) as $label => $bad ) {
	$check( is_wp_error( DomActions::parse( $bad ) ) && is_wp_error( $preview( $bad ) ), "parser and preview reject $label" );
}
$error = DomActions::parse( "// comment\n\n<script>console.log(\"QA\");</script>" );
$check( is_wp_error( $error ) && str_contains( strtolower( $error->get_error_message() ), 'script' ) && 3 === ( $error->get_error_data()['line'] ?? null ), 'script tag guidance on correct line' );
