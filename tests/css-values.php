<?php
/** Validate supported CSS completion values in the disposable WordPress CLI site. */
use SnipTidy\Runtime;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}

( static function () {
	$check = static function ( string $property, string $value, bool $expected = true ): void {
		$source = "body {\n\t$property: $value;\n}";
		$result = Runtime::validate( 'css', $source );
		if ( $expected ? true !== $result : ! is_wp_error( $result ) ) {
			throw new RuntimeException( "Unexpected CSS validation for $property = $value" );
		}
	};
	foreach ( range( 1, 200 ) as $size ) {
		$check( 'font-size', $size . 'px' );
	}
	foreach ( array( '-1px', '0px', '201px', '999px', '16', 'absolute', 'after', 'position' ) as $value ) {
		$check( 'font-size', $value, false );
	}
	echo "PASS CSS sizes 1–200px and rejected out-of-range values\n";
	foreach ( array( 'Arial', 'system-ui', 'sans-serif', '"Open Sans", Arial, sans-serif', "'Times New Roman', serif" ) as $name ) {
		$check( 'font-family', $name );
	}
	$check( 'font-family', 'url(example.org)', false );
	$check( 'font-family', 'Arial,,sans-serif', false );
	foreach ( array_merge( array( 'normal', 'bold' ), range( 100, 900, 100 ) ) as $weight ) {
		$check( 'font-weight', (string) $weight );
	}
	$check( 'font-weight', '16px', false );
	$check( 'font-weight', '1000', false );
	echo "PASS CSS families, fallback lists and weights\n";
	foreach ( array( 'color', 'background', 'background-color', 'border-color' ) as $property ) {
		foreach ( array( '#abc', '#075e54', 'currentColor', 'red', 'rebeccapurple', 'blue !important' ) as $value ) {
			$check( $property, $value );
		}
		foreach ( array( 'absolute', '#ggg', 'url(example.org)' ) as $value ) {
			$check( $property, $value, false );
		}
	}
	echo "PASS CSS color properties, named colors, hex and priority\n";
} )();
