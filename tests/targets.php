<?php
/** Exercise the real WordPress query flags on a disposable CLI test site. */
use SnipTidy\{Conditions, Placement};

if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
( static function () {
	global $wp_query;
	$previous = $wp_query;
	$ids = array();
	$static = static fn() => 'page';
	$front = static function () use ( &$ids ) {
		return $ids['page'];
	};
	$check = static function ( array $input, bool $expected, string $label ) {
		$rules = Placement::parse( $input, 'css' );
		if ( ! $rules || Placement::matches( $rules ) !== $expected ) {
			throw new RuntimeException( $label );
		}
		echo "PASS $label\n";
	};
	try {
		foreach ( array( 'post', 'page' ) as $type ) {
			$id = wp_insert_post( array(
				'post_type' => $type,
				'post_title' => 'SnipTidy target fixture ' . wp_generate_uuid4(),
				'post_status' => 'publish',
			), true );
			if ( ! $id || is_wp_error( $id ) ) {
				throw new RuntimeException( "Cannot create temporary $type" );
			}
			$ids[ $type ] = $id;
		}
		add_filter( 'pre_option_show_on_front', $static, 999 );
		add_filter( 'pre_option_page_on_front', $front, 999 );
		foreach ( $ids as $type => $id ) {
			$wp_query = new WP_Query( array( ( 'page' === $type ? 'page_id' : 'p' ) => $id, 'post_type' => $type ) );
			if ( ! is_singular( $type ) || get_queried_object_id() !== $id ) {
				throw new RuntimeException( "Incorrect query for $type" );
			}
			$check( array( 'target' => 'all' ), true, "Entire Site on $type" );
			$check( array( 'target' => 'front' ), 'page' === $type, "Front Page on $type" );
			foreach ( $ids as $target => $target_id ) {
				$check( array( 'target' => 'single', 'page_id' => $target_id ), $target === $type, "Specific $target ID on $type" );
				if ( class_exists( Conditions::class ) ) {
					$check( array( 'target' => 'all', 'content_type' => $target ), $target === $type, "Content type $target on $type" );
				}
			}
		}
	} finally {
		remove_filter( 'pre_option_show_on_front', $static, 999 );
		remove_filter( 'pre_option_page_on_front', $front, 999 );
		$wp_query = $previous;
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}
} )();
