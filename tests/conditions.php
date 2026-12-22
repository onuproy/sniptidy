<?php
/** Run in the disposable WordPress CLI site. */
use SnipTidy\Conditions;

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
( static function () {
	global $wp_query;
	$original = $wp_query;
	$user = get_current_user_id();
	try {
		$wp_query = new WP_Query();
		$wp_query->is_singular = true;
		$wp_query->queried_object = (object) array( 'ID' => 15, 'post_type' => 'page' );
		$wp_query->queried_object_id = 15;
		wp_set_current_user( 0 );
		$rules = array( 'audience' => 'guest', 'content_type' => 'page', 'exclude_ids' => '5, 55,5', 'start_at' => '2000-01-01T00:00', 'end_at' => '2099-01-01T00:00' );
		if ( ! Conditions::matches( array() ) || ! Conditions::matches( $rules ) || '5,55' !== Conditions::parse( $rules )['exclude_ids'] ) {
			throw new RuntimeException( 'Valid conditions rejected' );
		}
		foreach ( array(
			array( 'audience' => 'logged_in' ), array( 'content_type' => 'post' ), array( 'exclude_ids' => '1,15' ),
			array( 'start_at' => '2098-01-01T00:00' ), array( 'end_at' => '2001-01-01T00:00' ),
		) as $override ) {
			if ( Conditions::matches( $override + $rules ) ) {
				throw new RuntimeException( 'Condition ignored' );
			}
		}
		foreach ( array(
			array( 'audience' => null ), array( 'content_type' => 'bad' ), array( 'exclude_ids' => '1,0' ),
			array( 'exclude_ids' => '1,-5' ), array( 'exclude_ids' => array() ), array( 'start_at' => '2026-02-30T12:00' ),
			array( 'end_at' => '2000-01-01T00:00' ), array( 'start_at' => '2100-01-01T00:00' ),
		) as $override ) {
			if ( null !== Conditions::parse( $override + $rules ) ) {
				throw new RuntimeException( 'Invalid condition accepted' );
			}
		}
		wp_set_current_user( 1 );
		if ( Conditions::matches( $rules ) || ! Conditions::matches( array( 'audience' => 'logged_in' ) + $rules ) ) {
			throw new RuntimeException( 'Logged-in audience failed' );
		}
		echo "PASS conditional logic and schedule validation\n";
	} finally {
		$wp_query = $original;
		wp_set_current_user( $user );
	}
} )();
