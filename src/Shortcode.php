<?php
/** Published text and HTML embeds. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().

final class Shortcode {
	private static array $blocks = array();
	private static array $instances = array();

	public static function finish( string $content ): string {
		foreach ( self::$blocks as $marker => $block ) {
			$at = strpos($content,$marker);
			if ( false === $at ) { continue; }
			$left = substr($content,0,$at);
			$right = substr($content,$at+strlen($marker));
			if ( preg_match('~<p(?:\s[^>]*)?>((?:(?!</?p\b).)*)$~isD',$left,$p) && preg_match('~^((?:(?!</?p\b).)*)</p>~is',$right,$q) ) {
				$reopen = preg_match('~^<p\b[^>]*\sclass=(["\x27])([^"\x27]*)\1~i',$p[0],$class) ? '<p class="'.esc_attr($class[2]).'">' : '<p>';
				$left = '' === trim($p[1]) ? substr($left,0,-strlen($p[0])) : $left.'</p>';
				$right = '' === trim($q[1]) ? substr($right,strlen($q[0])) : $reopen.$right;
			}
			$content = $left.$block.$right;
			unset(self::$blocks[$marker]);
		}
		return $content;
	}

	public static function register(): void {
		add_filter('the_content',array(self::class,'finish'),12);
		add_shortcode( 'sniptidy', array( self::class, 'render' ) );
		add_action( 'wp_enqueue_scripts', static function () {
			if ( ! Runtime::$embed_styles || Runtime::emergency() ) {
				return;
			}
			// Shortcodes commonly run after wp_head. Prepare both visibility rules up front.
			wp_register_style( 'sniptidy-embeds', false, array(), SNIPTIDY_VERSION );
			wp_enqueue_style( 'sniptidy-embeds' );
			wp_add_inline_style(
				'sniptidy-embeds',
				'@media ' . Runtime::media( 'desktop' ) . '{.sniptidy-embed-mobile{display:none!important}}'
				. '@media ' . Runtime::media( 'mobile' ) . '{.sniptidy-embed-desktop{display:none!important}}'
			);
		} );
	}

	public static function render( $attributes ): string {
		global $wpdb;
		$id = $attributes['id'] ?? '';
		if ( is_string( $id ) ) { $id = trim( $id ); }
		if ( ! is_string( $id ) || (string) (int) $id !== $id || (int) $id < 1
			// SnipTidy beta.1 (SEC-07): REST content.rendered has no queried object, so Exclude IDs and Content Type cannot be checked there.
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request()
			|| is_feed() || is_embed() || is_trackback() || ! Schema::ready() || Runtime::emergency() ) {
			return '';
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT s.id AS snippet_id, s.lock_version, r.id, r.language, r.source, r.settings_json, r.validator_version FROM %i s
				INNER JOIN %i r ON r.id = s.active_id AND r.snippet_id = s.id
				WHERE s.id = %d AND s.status = 'active' AND r.language IN ('text','html','php')",
				$wpdb->prefix . 'sniptidy_snippets', $wpdb->prefix . 'sniptidy_revisions', (int) $id
			)
		);
		if ( ! $row ) {
			return '';
		}
		$rules = Runtime::checked_rules( $row, true );
		if ( ! $rules ) { return ''; }
		$rendered = Runtime::output( $row );
		if ( null === $rendered ) { return ''; }
		// Preserve literal brackets even when another content filter expands shortcodes again.
		$output = str_replace( array( '[', ']' ), array( '&#x5B;', '&#x5D;' ), $rendered );
		$output = Runtime::literal_content($output);
		$tag = preg_match( '~<(?:article|aside|section|header|footer|nav|div|h[1-6]|p|hr|blockquote|pre|ul|ol|li|dl|dt|dd|figure|figcaption|details|summary|table|video)\b~i', $output ) ? 'div' : 'span';
		$instance = self::$instances[$id] = (self::$instances[$id] ?? 0) + 1;
		$html = '<' . $tag . ' id="sniptidy-'.(int)$id.($instance>1?'-'.$instance:'').'" data-snippet="' . (int) $id . '" class="sniptidy-embed-' . esc_attr( $rules['device'] ) . '">' . $output . '</' . $tag . '>';
		if ( 'div' === $tag && function_exists('doing_filter') && doing_filter('the_content') && in_array( $GLOBALS['wp_filter']['the_content']->current_priority(), array(9,11), true ) ) {
			$marker = '<!--sniptidy-' . wp_generate_uuid4() . '-->';
			self::$blocks[$marker] = $html;
			return $marker;
		}
		return $html;
	}
}
