<?php
declare(strict_types=1);

use SnipTidy\Diagnostics;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' ); // beta.1: src files now refuse direct access.
require __DIR__ . '/../src/Diagnostics.php';

function __( string $text, string $domain ): string {
	return $text;
}

$cases = array(
	array( 'php', 'throw new Exception("must not execute");', 0 ),
	array( 'php', '<?php echo "ok";', 0 ),
	array( 'php', "echo 1;\necho ;", 2 ),
	array( 'php', "<?php\nif ( ) {}", 2 ),
	array( 'xml', '<root>বাংলা &amp; 🎯</root>', 0 ),
	array( 'xml', "<root>\n</wrong>", 2 ),
	array( 'xml', "<!-- sample -->\n<!DOCTYPE doc><doc/>", 2 ),
	array( 'xml', '<!ENTITY sample "value">', 1 ),
	array( 'xml', '<?xml version="1.0" encoding="UTF-16"?><doc/>', 1 ),
	array( 'xml', '', 1 ),
	array( 'xml', '<one/><two/>', 1 ),
);
foreach ( $cases as $index => list( $type, $source, $line ) ) {
	$issues = Diagnostics::issues( $type, $source );
	if ( $line !== ( $issues[0]['line'] ?? 0 ) || ( $line && ( $issues[0]['column'] < 1 || empty( $issues[0]['message'] ) ) ) ) {
		throw new RuntimeException( "Failed case $index" );
	}
}
echo count( $cases ) . " diagnostics checks passed\n";
