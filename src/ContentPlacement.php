<?php
/** Placement in the main public post only. */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class ContentPlacement {
	private static array $pieces = array();
	private static bool $running = false;

	public static function register( string $position, string $html, int $paragraph ): void {
		if ( ! in_array( $position, array( 'before_content', 'after_content', 'after_paragraph' ), true )
			|| ( 'after_paragraph' === $position && $paragraph < 1 ) || '' === $html ) {
			return;
		}
		// Keep straight quotes in text nodes if a theme runs wptexturize again.
		$html = Runtime::literal_content($html);
		// Register once so paragraphs in snippets never affect subsequent positions.
		if ( ! self::$pieces ) {
			add_filter( 'the_content', array( self::class, 'render' ), 99 );
		}
		$key = 'after_paragraph' === $position ? $paragraph : $position;
		self::$pieces[ $key ] = ( self::$pieces[ $key ] ?? '' ) . $html;
	}

	public static function render( string $content ): string {
		if ( self::$running ) {
			return $content;
		}
		self::$running = true;
		try {
			if ( is_admin() || wp_doing_ajax() || is_feed() || is_embed() || wp_is_json_request()
				|| ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! is_singular()
				|| ! is_main_query() || ! in_the_loop() || ! get_the_ID()
				|| get_the_ID() !== get_queried_object_id() || post_password_required() || Runtime::emergency() ) {
				return $content;
			}
			$pieces = self::$pieces;
			$before = $pieces['before_content'] ?? '';
			$after = $pieces['after_content'] ?? '';
			unset( $pieces['before_content'], $pieces['after_content'] );
			if ( $pieces ) {
				$content = ( new ParagraphScanner( $content ) )->insert( $content, $pieces );
			}
			return $before . $content . $after;
		} finally {
			self::$running = false;
		}
	}
}

/** Read real closing tags, preserving all original markup including block comments. */
final class ParagraphScanner extends \WP_HTML_Tag_Processor {
	public function insert( string $source, array $pieces ): string {
		$number = 0;
		$open = false;
		$skip = array();
		$cursor = 0;
		$result = '';
		while ( $pieces && $this->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $this->get_tag();
			if ( in_array( $tag, array( 'TEMPLATE', 'SVG', 'MATH', 'PRE', 'CODE', 'SELECT', 'NOSCRIPT' ), true ) ) {
				if ( ! $this->is_tag_closer() ) {
					$skip[] = $tag;
				} elseif ( end( $skip ) === $tag ) {
					array_pop( $skip );
				}
				continue;
			}
			if ( $skip || 'P' !== $tag ) {
				continue;
			}
			if ( ! $this->is_tag_closer() ) {
				$open = true;
				continue;
			}
			if ( ! $open ) {
				continue;
			}
			$open = false;
			++$number;
			if ( isset( $pieces[ $number ] ) && $this->set_bookmark( 'paragraph' ) ) {
				$span = $this->bookmarks['paragraph'] ?? null;
				if ( ! isset( $span->start, $span->length ) ) {
					return $source;
				}
				$end = $span->start + $span->length;
				$result .= substr( $source, $cursor, $end - $cursor ) . $pieces[ $number ];
				$cursor = $end;
				unset( $pieces[ $number ] );
			}
		}
		return $result . substr( $source, $cursor );
	}
}
