<?php
/** Publication policy across all supported editor languages. Disposable WP CLI only. */
use SnipTidy\{Storage, Lifecycle, Runtime};

if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}

( static function () {
	$require = static function ( $result ) {
		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( $result->get_error_message() );
		}
		return $result;
	};
	foreach ( array(
		'css'  => '.hero-copy p.headline { color: #075e54 !important; }',
		'text' => '<strong>Literal</strong> & safe',
		'php'  => 'function sniptidy_demo_greeting() { return "Hello"; }',
		'js'   => 'document.body.insertAdjacentHTML("beforeend", "<p>Hello</p>");',
		'xml'  => '<greeting>Hello</greeting>',
		'html' => '<p>Original</p>',
	) as $language => $source ) {
		$title = "Language test $language";
		$item = $require( Storage::save( 0, 0, $title, $language, $source ) );
		$id = $item['id'];
		try {
			$draft = $require( Storage::get( $id ) );
			if ( $source !== $draft['source'] || $draft['active_id'] || $language !== $draft['language'] ) {
				throw new RuntimeException( "Draft mismatch $language" );
			}
			$result = Lifecycle::change( $id, $draft['lock_version'], 'activate' );
			$current = $require( Storage::get( $id ) );
			if ( in_array( $language, array( 'php', 'js', 'xml' ), true ) ) {
				if ( ! is_wp_error( $result ) || ( 'js' === $language ? 'sniptidy_js_rule' : ( 'php' === $language ? 'sniptidy_php_output' : 'sniptidy_unsupported' ) ) !== $result->get_error_code()
					|| $current['active_id'] || $source !== $current['source'] || 'draft' !== $current['status'] ) {
					throw new RuntimeException( "Draft-only policy $language" );
				}
				echo "PASS $language saved, activation blocked\n";
				continue;
			}
			$require( $result );
			if ( $current['live']['source'] !== $source || $current['active_id'] !== $draft['draft_id'] ) {
				throw new RuntimeException( "Publication mismatch $language" );
			}
			if ( 'text' === $language && '&lt;strong&gt;Literal&lt;/strong&gt; &amp; safe' !== Runtime::formatted( $language, $source ) ) {
				throw new RuntimeException( 'Text was not escaped' );
			}
			if ( 'html' === $language ) {
				$broken = '<p><strong>Broken</p>';
				$edit = $require( Storage::save( $id, $current['lock_version'], $title, $language, $broken ) );
				$blocked = Lifecycle::change( $id, $edit['lock_version'], 'activate' );
				$after = $require( Storage::get( $id ) );
				if ( ! is_wp_error( $blocked ) || $after['live']['source'] !== $source || $after['source'] !== $broken
					|| $after['active_id'] !== $current['active_id'] ) {
					throw new RuntimeException( 'Broken HTML affected publication' );
				}
				$fixed = '<p><strong>Repaired</strong></p>';
				$edit = $require( Storage::save( $id, $after['lock_version'], $title, $language, $fixed ) );
				$require( Lifecycle::change( $id, $edit['lock_version'], 'activate' ) );
				$after = $require( Storage::get( $id ) );
				if ( $after['active_id'] !== $edit['draft_id'] || $fixed !== Runtime::formatted( 'html', $after['live']['source'] ) ) {
					throw new RuntimeException( 'HTML repair failed' );
				}
				echo "PASS broken HTML isolated, repaired HTML republished\n";
			} else {
				echo 'PASS ' . ( 'text' === $language ? 'escaped text' : 'CSS with !important' ) . " published\n";
			}
		} finally {
			$last = $require( Storage::get( $id ) );
			$require( Lifecycle::change( $id, $last['lock_version'], 'trash' ) );
		}
	}
} )();
