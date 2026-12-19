<?php
/** Front-end rendering of explicitly published revisions only. */
declare(strict_types=1);

namespace SnipTidy;

final class Runtime {
	public const OPTION = 'sniptidy_emergency';

	public static function emergency(): bool {
		return ( defined( 'SNIPTIDY_SAFE_MODE' ) && SNIPTIDY_SAFE_MODE )
			|| wp_is_recovery_mode() || (bool) get_option( self::OPTION, false );
	}

	public static function validate( string $language, string $source ): true|\WP_Error {
		if ( '' === trim( $source ) || strlen( $source ) > 262144 || ! preg_match( '//u', $source ) ) {
			return new \WP_Error( 'sniptidy_empty', __( 'Enter valid UTF-8 content up to 256 KiB.', 'sniptidy' ), array( 'status' => 422 ) );
		}
		if ( 'text' === $language ) {
			return true;
		}
		if ( 'html' === $language && self::markup( $source ) ) {
			return true;
		}
		if ( 'css' === $language ) {
			$line = 1;
			$reason = __( 'Check braces and use simple selectors and supported CSS declarations.', 'sniptidy' );
			if ( self::css( $source, $line, $reason ) ) {
				return true;
			}
			return new \WP_Error(
				'sniptidy_css',
				sprintf( __( 'CSS line %1$d: %2$s', 'sniptidy' ), $line, $reason ),
				array( 'status' => 422, 'line' => $line )
			);
		}
		return new \WP_Error( 'sniptidy_unsupported', __( 'Activation blocked. Use plain text, basic formatting HTML without attributes, or simple CSS rules with supported properties. Your draft is unchanged.', 'sniptidy' ), array( 'status' => 422 ) );
	}

	// Small formatting grammar. No scripts, attributes, external resources or shortcode expansion.
	private static function markup( string $source ): bool {
		$stack = array();
		foreach ( explode( '<', $source ) as $index => $part ) {
			if ( ! $index ) {
				continue;
			}
			if ( preg_match( '~^br\s*/?>~i', $part ) ) {
				continue;
			}
			if ( ! preg_match( '~^(/?)(strong|em|b|i|span|code|small|p)>~i', $part, $match ) ) {
				return false;
			}
			$tag = strtolower( $match[2] );
			if ( $match[1] ) {
				if ( array_pop( $stack ) !== $tag ) {
					return false;
				}
			} elseif ( count( $stack ) >= 32 || ( 'p' === $tag && $stack ) ) {
				return false;
			} else {
				$stack[] = $tag;
			}
		}
		return ! $stack;
	}

	// Deliberately support a narrow CSS subset instead of guessing that arbitrary CSS is safe.
	private static function css( string $source, int &$line, string &$reason ): bool {
		$line += substr_count( substr( $source, 0, strspn( $source, " \t\n\r\f" ) ), "\n" );
		$source = trim( $source );
		if ( ! str_ends_with( $source, '}' ) || strpbrk( $source, '<>@\\' ) !== false ) {
			return false;
		}
		$colors = '/^(?:#[0-9a-f]{3}(?:[0-9a-f]{3})?|red|green|blue|navy|black|white|gray|grey|teal|orange|purple|yellow|pink|coral|tomato|rebeccapurple|currentcolor)$/iD';
		$rules  = array(
			'color'            => $colors,
			'background-color' => $colors,
			'border-color'     => $colors,
			'font-weight'      => '/^(?:normal|bold|[1-9]00)$/D',
			'line-height'      => '/^(?:normal|[12](?:[.][0-9]{1,2})?|3)$/D',
			'font-style'       => '/^(?:normal|italic)$/D',
			'text-align'       => '/^(?:left|right|center|start|end|justify)$/D',
			'text-decoration'  => '/^(?:none|underline|line-through)$/D',
			'font-size'        => '/^(?:[89]|[1-8][0-9]|9[0-6])px$/D',
			'border-radius'    => '/^(?:0|[0-9]{1,3}px)$/D',
			'padding'          => '/^(?:0|[0-9]{1,2}px)$/D',
			'margin'           => '/^(?:0|[0-9]{1,2}px)$/D',
		);
		foreach ( explode( '}', substr( $source, 0, -1 ) ) as $rule ) {
			$rule_line = $line;
			$line += substr_count( substr( $rule, 0, strspn( $rule, " \t\n\r\f" ) ), "\n" );
			$parts = explode( '{', $rule );
			if ( 2 !== count( $parts ) ) {
				return false;
			}
			foreach ( explode( ',', $parts[0] ) as $selector ) {
				$selector = preg_replace( '/:hover$/D', '', trim( $selector ) );
				if ( strlen( $selector ) > 160 || ! preg_match( '/^[.#]?[a-z_][\w-]*(?:\s+[.#]?[a-z_][\w-]*|[.#][a-z_][\w-]*)*$/iD', $selector ) ) {
					return false;
				}
			}
			$line = $rule_line + substr_count( $parts[0], "\n" );
			foreach ( explode( ';', rtrim( $parts[1], "; \t\n\r\f" ) ) as $pair ) {
				$next = $line + substr_count( $pair, "\n" );
				$line += substr_count( substr( $pair, 0, strspn( $pair, " \t\n\r\f" ) ), "\n" );
				$decl = array_map( 'trim', explode( ':', $pair ) );
				if ( 2 !== count( $decl ) ) {
					$reason = __( 'Expected property: value; — end the declaration with a semicolon.', 'sniptidy' );
					return false;
				}
				$property = strtolower( $decl[0] );
				if ( ! isset( $rules[ $property ] ) ) {
					$reason = __( 'This CSS property is not supported for publication.', 'sniptidy' );
					return false;
				}
				// Validate just the value. Keep the original priority in the saved and rendered CSS.
				$value = rtrim( preg_replace( '/![ \t\r\n\f]*important$/iD', '', $decl[1] ) );
				if ( ! preg_match( $rules[ $property ], $value ) ) {
					$reason = __( 'Unsupported value. Use one valid value followed by an optional !important.', 'sniptidy' );
					return false;
				}
				$line = $next;
			}
			$line = $rule_line + substr_count( $rule, "\n" );
		}
		return true;
	}

	public static function media( string $device ): string {
		return match ( $device ) {
			'mobile' => '(max-width: 767px)',
			'desktop' => '(min-width: 768px)',
			default => '',
		};
	}

	public static function formatted( string $language, string $source ): string {
		return 'text' === $language ? esc_html( $source ) : wp_kses( $source, array_fill_keys( array( 'br', 'strong', 'em', 'b', 'i', 'span', 'code', 'small', 'p' ), array() ) );
	}

	public static function load(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request() || is_feed() || is_embed()
			|| ! Schema::ready() || self::emergency() || is_trackback() ) {
			return;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id, r.language, r.source, r.settings_json FROM %i s INNER JOIN %i r ON r.id=s.active_id AND r.snippet_id=s.id
				WHERE s.status='active' ORDER BY s.id",
				$wpdb->prefix . 'sniptidy_snippets', $wpdb->prefix . 'sniptidy_revisions'
			)
		);
		foreach ( $rows ?: array() as $row ) {
			$settings = json_decode( $row->settings_json, true );
			$rules = is_array( $settings ) ? Placement::parse( $settings, $row->language ) : null;
			if ( ! $rules || ! Placement::matches( $rules ) || true !== self::validate( $row->language, $row->source ) ) {
				continue;
			}
			$handle = 'sniptidy-' . (int) $row->id;
			$query = self::media( $rules['device'] );
			if ( 'css' === $row->language ) {
				$css = $query ? '@media ' . $query . ' {' . $row->source . '}' : $row->source;
				wp_register_style( $handle, false, array(), null );
				wp_add_inline_style( $handle, $css );
				if ( 'head' === $rules['position'] ) {
					wp_enqueue_style( $handle );
				} else {
					add_action( 'wp_footer', static function () use ( $handle ) {
						if ( ! self::emergency() ) {
							wp_print_styles( array( $handle ) );
						}
					} );
				}
				continue;
			}
			if ( $query ) {
				$hide = 'mobile' === $rules['device'] ? self::media( 'desktop' ) : self::media( 'mobile' );
				wp_register_style( $handle, false, array(), null );
				wp_enqueue_style( $handle );
				wp_add_inline_style( $handle, '@media ' . $hide . ' {#' . $handle . '{display:none!important}}' );
			}
			add_action(
				'body' === $rules['position'] ? 'wp_body_open' : 'wp_footer',
				static function () use ( $row, $handle ) {
					if ( self::emergency() ) {
						return;
					}
					echo '<div class="sniptidy-output" id="' . esc_attr( $handle ) . '">';
					echo self::formatted( $row->language, $row->source );
					echo '</div>';
				}
			);
		}
	}
}
