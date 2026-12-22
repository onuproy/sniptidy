<?php
/** Standalone PHP parser regression checks. */
declare(strict_types=1);

use SnipTidy\Diagnostics;

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' ); // beta.1: src files now refuse direct access.
require __DIR__ . '/../src/Diagnostics.php';

function __( string $text, string $domain ): string {
	return $text;
}

$cases = array(
	'malformed opening tag' => array( "\n  <?phpecho 1;", 2, 'opening tag' ),
	'duplicate top-level function' => array( "function sample() {}\nfunction SAMPLE() {}", 2, 'Duplicate' ),
	'same method in separate classes' => array( 'class FirstExample { function show() {} } class SecondExample { function show() {} }', 0, '' ),
	'no snippet execution' => array( '<?php $GLOBALS["sniptidy_static_probe"] = true; throw new Exception("Do not execute");', 0, '' ),
);
foreach ( $cases as $name => list( $source, $line, $fragment ) ) {
	$issues = Diagnostics::issues( 'php', $source );
	if ( ( $line === 0 && $issues ) || ( $issues[0]['line'] ?? 0 ) !== $line
		|| ! str_contains( $issues[0]['message'] ?? '', $fragment )
		|| isset( $GLOBALS['sniptidy_static_probe'] ) || class_exists( 'FirstExample', false ) ) {
		throw new RuntimeException( "Failed $name" );
	}
	echo "PASS $name\n";
}
