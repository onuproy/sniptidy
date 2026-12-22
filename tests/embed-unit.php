<?php
/** Run standalone with the path to wp-includes. No WordPress DB or network needed. */
if ( PHP_SAPI !== 'cli' || ! isset( $argv[1] ) ) {
	exit( 1 );
}
foreach ( array( 'plugin', 'formatting', 'shortcodes', 'class-wp-error' ) as $lib ) {
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' ); // beta.1: src files now refuse direct access.
	require $argv[1] . '/' . $lib . '.php';
}
foreach ( array( 'Schema', 'Conditions', 'Placement', 'Runtime', 'Shortcode' ) as $class ) {
	require dirname( __DIR__ ) . '/src/' . $class . '.php';
}
function get_option( $key ) { return 'sniptidy_schema_version' === $key ? '1' : false; }
function wp_is_recovery_mode() { return false; }
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function wp_doing_cron() { return false; }
function wp_is_json_request() { return false; }
function is_feed() { return false; }
function is_embed() { return false; }
function is_trackback() { return false; }
function is_user_logged_in() { return false; }
function wp_kses_normalize_entities( $text ) { return $text; }
function wp_is_valid_utf8( $text ) { return true; }
$wpdb = new class {
	public $prefix = 'wp_';
	public $calls = 0;
	public $settings = array( 'position' => 'shortcode', 'device' => 'mobile' );
	public function prepare( $sql, $a, $b, $id ) { return $id; }
	public function get_row( $id ) {
		++$this->calls;
		return 3 === $id ? (object) array(
			'language' => 'text',
			'source' => '[sniptidy id=3] [embedprobe] <b>Hello</b>',
			'settings_json' => json_encode( $this->settings ),
		) : null;
	}
};
function verify_embed( $ok, $name ) {
	if ( ! $ok ) { throw new RuntimeException( $name ); }
	echo "PASS $name\n";
}
SnipTidy\Shortcode::register();
add_shortcode( 'embedprobe', static function () { throw new RuntimeException( 'Nested shortcode ran' ); } );
$tag = '[sniptidy id="3"]';
$html = do_shortcode( $tag );
verify_embed( str_contains( $html, '&#x5B;embedprobe&#x5D;' ) && str_contains( $html, '&lt;b&gt;Hello&lt;/b&gt;' ), 'Core do_shortcode preserves hex brackets and escaped text' );
verify_embed( do_shortcode( $html ) === $html && 1 === $wpdb->calls, 'Second pass cannot expand nested shortcodes' );
verify_embed( str_contains( $html, 'sniptidy-embed-mobile' ) && '' === do_shortcode( '[sniptidy id="3abc"]' ) && 1 === $wpdb->calls, 'Mobile class and strict ID' );
$wpdb->settings['audience'] = 'logged_in';
verify_embed( '' === do_shortcode( $tag ), 'Guest excluded' );
$wpdb->settings = array( 'position' => 'footer' );
verify_embed( '' === do_shortcode( $tag ), 'Automatic placement excluded' );
function is_utf8_charset() { return true; }
function _canonical_charset() { return 'UTF-8'; }
