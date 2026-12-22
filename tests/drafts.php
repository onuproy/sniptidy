<?php
declare(strict_types=1);

use SnipTidy\Domain\Snippet;

require __DIR__ . '/../src/Domain/Snippet.php';

function check( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	echo "PASS $message\n";
}

$snippet = new Snippet();
$css     = 'p { color: navy; }';
// A fixture for publication policy, not a CSS parser.
$check   = static fn( string $source ): bool => $css === $source;
$first   = $snippet->save_draft( $css );
check( null === $snippet->live_source(), 'Saving does not publish' );
$snippet->publish( $first, $check );
check( $css === $snippet->live_source(), 'Explicit publication' );
$bad = $snippet->save_draft( 'p { color red;' );
check( 'p { color red;' === $snippet->revision( $bad ), 'Invalid draft preserved' );
foreach ( array( $first, $bad ) as $id ) {
	try {
		$snippet->publish( $id, $check );
		throw new RuntimeException( 'Unexpected publication' );
	} catch ( DomainException $error ) {
		check( $css === $snippet->live_source(), "Rejected revision $id keeps live CSS" );
	}
}
$snippet->pause();
$restored = $snippet->restore_as_draft( $first );
check( null === $snippet->live_source() && $restored > $bad && $css === $snippet->revision( $restored ), 'Restore stays offline' );
