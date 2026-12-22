<?php
use SnipTidy\PhpOutput;
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
foreach ( array(
	"<?php\necho 'Hello World';" => 'Hello World',
	'$name = " world "; print("Hello " . strtoupper(trim($name)));' => 'Hello WORLD',
	'<?= "<b>text</b>" ?>' => '&lt;b&gt;text&lt;/b&gt;',
	'echo "Hello\n";' => "Hello\n",
) as $source => $expected ) {
	if ( PhpOutput::compile( $source ) !== $expected ) {
		throw new RuntimeException( 'Unexpected output: ' . $source );
	}
}
foreach ( array( 'echo $missing;', 'echo "bad"', 'echo "ok"; exit;', 'echo phpversion();', 'echo "text"; ?>extra', 'echo "ok"; while(true){}', '$v="abc";' . str_repeat( '$v=$v.$v;', 24 ) . 'echo $v;', str_repeat( ' ', 16385 ) ) as $source ) {
	if ( ! is_wp_error( PhpOutput::compile( $source ) ) ) {
		throw new RuntimeException( 'Expected PHP output rejection' );
	}
}
echo "PASS PHP output (4 allowed, 8 blocked)\n";
