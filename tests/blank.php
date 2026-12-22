<?php
use SnipTidy\{Storage,Lifecycle,Controls,Runtime};
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) { exit(1); }
foreach ( array( '', " \t\n" ) as $empty ) {
	$row = Storage::save( 0, 0, 'Test', 'css', 'body{background-color:red;font-size:15px;}' );
	$id = $row['id'];
	try {
		$on = Lifecycle::change( $id, $row['lock_version'], 'activate' );
		$saved = Storage::save( $id, $on['lock_version'], 'Test', 'css', $empty );
		if ( $saved['active_id'] !== $on['active_id'] || $saved['source'] !== $empty ) { throw new RuntimeException('Draft isolation'); }
		ob_start();
		Controls::buttons( $id, $saved['lock_version'], 'active', 'css', true, true );
		$buttons = ob_get_clean();
		if ( ! str_contains( $buttons, 'Publish Draft' ) || ! str_contains( $buttons, 'data-st-change="activate"' ) ) { throw new RuntimeException('Removal UI'); }
		if ( ! is_wp_error( Lifecycle::change( $id, $on['lock_version'], 'activate' ) ) ) { throw new RuntimeException('Stale request'); }
		$off = Lifecycle::change( $id, $saved['lock_version'], 'activate' );
		if ( $off['active_id'] || 'inactive' !== $off['status'] || $saved['draft_id'] !== $off['draft_id'] ) { throw new RuntimeException('Removal'); }
		echo "PASS empty draft, publish clears live output, stale request and preserved revision\n";
	} finally {
		Lifecycle::change( $id, Storage::get( $id )['lock_version'], 'trash' );
	}
}
