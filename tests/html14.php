<?php
use SnipTidy\Runtime;
if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
foreach ( array( '<section class="hero"><h3>Hello</h3><p><a href="/news">News</a></p></section>', '<ul><li><mark>Hello</mark></li></ul>', '<a href="https://example.org">Test</a>' ) as $valid ) {
	if ( true !== Runtime::validate( 'html', $valid ) || Runtime::formatted( 'html', $valid ) !== $valid ) {
		throw new RuntimeException( $valid );
	}
}
foreach ( array( '<div onclick="oops">x</div>', '<script>x</script>', '<a href="javascript:noop">x</a>', '<p><h1>Test</h1></p>', '<h3 class="a" CLASS="b">test</h3>', '<div>', '<p style="color:expression(x)">text</p>' ) as $invalid ) {
	if ( ! is_wp_error( Runtime::validate( 'html', $invalid ) ) ) {
		throw new RuntimeException( $invalid );
	}
}
echo "PASS Advanced HTML validation and rendering\n";
