<?php
/**
 * Interpret a bounded PHP text-output subset. Never execute user PHP.
 *
 * SnipTidy never executes user PHP. This file is a token interpreter for a small
 * allow-listed text grammar (echo/print, quoted text, local variables, concatenation
 * and a few text helpers). Output is plain text and is escaped before it is printed.
 * There is no eval(), include or dynamic call anywhere in this file.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class PhpOutput {
	private array $tokens = array();
	private array $vars = array();
	private int $cursor = 0;
	private int $line = 1;
	private int $remaining = 65536;

	public static function compile( string $source ): string|\WP_Error {
		$parser = new self();
		if ( ! class_exists( \PhpToken::class ) || strlen( $source ) > 16384 || ! preg_match( '//u', $source ) ) {
			return new \WP_Error( 'sniptidy_php_limit', __( 'PHP output requires the tokenizer and UTF-8 source up to 16 KiB.', 'sniptidy' ), array( 'status' => 422, 'line' => 1 ) );
		}
		try {
			$code = str_starts_with( ltrim( $source ), '<?' ) ? $source : '<?php ' . $source;
			foreach ( \PhpToken::tokenize( $code, TOKEN_PARSE ) as $token ) {
				if ( $token->is( array( T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ) ) || ( T_INLINE_HTML === $token->id && '' === trim( $token->text ) ) ) {
					continue;
				}
				$parser->tokens[] = $token;
			}
			return esc_html( $parser->render() );
		} catch ( \Throwable $error ) {
			$line = $error instanceof \ParseError ? max( 1, $error->getLine() ) : $parser->line;
			if ( $error instanceof \UnexpectedValueException ) {
				$token = $parser->tokens[ $parser->cursor - 1 ] ?? null;
				$label = $token && preg_match( '/^[a-z0-9_$]+$/iD', $token->text ) ? substr( $token->text, 0, 40 ) : 'expression';
				$text = explode("\n",$source)[$line-1] ?? '';
				// SnipTidy beta.1 (M-3): clearer reasons for the most common unsupported PHP patterns.
				$why = match(true) {
					preg_match('/\b(add_action|add_filter|add_shortcode|remove_action|remove_filter)\s*\(/',$text,$hook) === 1 => sprintf( /* translators: WordPress function name. */ __( '%s() is not available. PHP snippets only print text. Hooks, filters and shortcodes stay draft-only.', 'sniptidy' ), $hook[1] ),
					preg_match('/\bfunction\s*\(|\bfn\s*\(/',$text) === 1 => __( 'Closures and anonymous functions are not available. Use echo with quoted text.', 'sniptidy' ),
					preg_match('/^\s*(if|else|elseif|foreach|for|while|switch|match)\b/',$text,$flow) === 1 => sprintf( /* translators: PHP keyword. */ __( '"%s" is not available. Use Conditional Logic in the sidebar to choose where the snippet shows.', 'sniptidy' ), $flow[1] ),
					preg_match('/\b(eval|exec|system|shell_exec|passthru|include|require|include_once|require_once|file_get_contents|file_put_contents)\b/',$text,$risky) === 1 => sprintf( /* translators: PHP function or keyword. */ __( '%s is blocked for safety.', 'sniptidy' ), $risky[1] ),
					str_contains($text,'<<<') => 'Heredoc syntax is unavailable.',
					preg_match('~/(?:\s*)0\b~',$text) === 1 => 'Division by zero. Arithmetic is unsupported.',
					str_contains($text,'home_url(') => 'Use home_url() without arguments.',
					preg_match('/\b(esc_html|is_user_logged_in)\s*\(/',$text,$fn) === 1 => $fn[1].'() is unsupported. Output is escaped automatically.',
					preg_match('/"[^"]*\$/',$text) === 1 => 'Use concatenation instead of interpolation.',
					str_starts_with($label,'$') => 'Undefined or unsupported variable '.$label.'.',
					is_numeric($label) => 'Numeric expressions are unsupported. Quote literal numbers.',
					$parser->remaining < 0 => 'Text output exceeds the size limit.',
					preg_match( '/\b([a-zA-Z_]\w*)\s*\(/', $text, $helper ) === 1 => sprintf( 
			/* translators: PHP helper name. */
			__( 'Check %s() and its arguments against the supported text helpers.', 'sniptidy' ), $helper[1] ),
					'expression' === $label => __( 'Check the expression. Use quoted text, local variables and concatenation only.', 'sniptidy' ),
					default => 'Unsupported PHP token or value ('.$label.'). Use quoted text and supported helpers.',
				};
				return new \WP_Error('sniptidy_php_output','Line '.$line.': '.$why,array('status'=>422,'line'=>$line));

			}
			return new \WP_Error(
				'sniptidy_php_output',
				sprintf( 
			/* translators: Source line number. */
			__( 'Line %d: Check PHP syntax. Use echo or print with quoted text, local variables, concatenation or supported text helpers. Only get_bloginfo("name") and home_url() provide site data. Other PHP stays draft-only.', 'sniptidy' ), $line ),
				array( 'status' => 422, 'line' => $line )
			);
		}
	}

	private function take( int|string|array $expected ): \PhpToken {
		$token = $this->tokens[ $this->cursor++ ] ?? null;
		$this->line = $token->line ?? $this->line;
		if ( ! $token || ! $token->is( $expected ) ) {
			throw new \UnexpectedValueException();
		}
		return $token;
	}

	private function render(): string {
		$tag = $this->take( array( T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO ) );
		$short = T_OPEN_TAG_WITH_ECHO === $tag->id;
		$output = '';
		while ( isset( $this->tokens[ $this->cursor ] ) ) {
			$name = null;
			if ( ! $short ) {
				$action = $this->take( array( T_VARIABLE, T_ECHO, T_PRINT ) );
				if ( T_VARIABLE === $action->id ) {
					$name = $action->text;
					if ( in_array( $name, array( '$GLOBALS', '$this' ), true ) || str_starts_with( $name, '$_' ) ) {
						throw new \UnexpectedValueException();
					}
					$this->take( '=' );
				}
			}
			$short = false;
			$value = $this->expression();
			if ( null === $name ) {
				$output .= $value;
			} else {
				$this->vars[ $name ] = $value;
			}
			if ( ( $this->tokens[ $this->cursor ]->text ?? '' ) === ';' ) {
				$this->take( ';' );
				if ( ( $this->tokens[ $this->cursor ]->id ?? null ) !== T_CLOSE_TAG ) {
					continue;
				}
			}
			$this->take( T_CLOSE_TAG );
			if ( isset( $this->tokens[ $this->cursor ] ) ) {
				throw new \UnexpectedValueException();
			}
		}
		if ( '' === trim( $output ) ) {
			throw new \UnexpectedValueException();
		}
		return $output;
	}

	private function expression( int $depth = 0 ): string {
		if ( $depth > 8 ) {
			throw new \UnexpectedValueException();
		}
		$result = '';
		do {
			$token = $this->take( array( T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, T_STRING, '(' ) );
			$text = $token->text;
			if ( T_VARIABLE === $token->id ) {
				$value = $this->vars[ $text ] ?? throw new \UnexpectedValueException();
			} elseif ( T_CONSTANT_ENCAPSED_STRING === $token->id ) {
				$raw = substr( $text, 1, -1 );
				if ( "'" === $text[0] ) {
					$value = strtr( $raw, array( "\\\\" => "\\", "\\'" => "'" ) );
				} elseif ( '"' === $text[0] && ! preg_match( '/\\\\[^\\\\"$nrt]/', $raw ) ) {
					$value = strtr( $raw, array( '\\\\' => '\\', '\"' => '"', '\$' => '$', '\n' => "\n", '\r' => "\r", '\t' => "\t" ) );
				} else {
					throw new \UnexpectedValueException();
				}
			} else {
				if ( '(' !== $text ) {
					$this->take( '(' );
				}
				$arg = ( $this->tokens[ $this->cursor ]->text ?? '' ) === ')' ? null : $this->expression( $depth + 1 );
				$this->take( ')' );
				$function = strtolower( $text );
				if ( null === $arg || 'get_bloginfo' === $function ) {
					// Never forward user-selected option names, paths, or callable names.
					$value = match ( true ) {
						'get_bloginfo' === $function && ( null === $arg || 'name' === $arg ) => get_bloginfo( 'name' ),
						'home_url' === $function && null === $arg => home_url(),
						default => throw new \UnexpectedValueException(),
					};
				} else {
					$value = match ( $function ) {
						'(' => $arg,
						'trim' => trim( $arg ),
						'ltrim' => ltrim( $arg ),
						'rtrim' => rtrim( $arg ),
						'ucfirst' => ucfirst( $arg ),
						'lcfirst' => lcfirst( $arg ),
						'ucwords' => ucwords( $arg ),
						'strlen' => (string) strlen( $arg ),
						'strtoupper' => strtoupper( $arg ),
						'strtolower' => strtolower( $arg ),
						default => throw new \UnexpectedValueException(),
					};
				}
			}
			$this->remaining -= strlen( $value );
			if ( $this->remaining < 0 ) {
				throw new \UnexpectedValueException();
			}
			$result .= $value;
			if ( ( $this->tokens[ $this->cursor ]->text ?? '' ) !== '.' ) {
				break;
			}
			$this->take( '.' );
		} while ( true );
		return $result;
	}
}
