<?php
/**
 * Advisory syntax checks, independent of saving drafts.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class Diagnostics {
	public static function register(): void {
		add_action( 'wp_ajax_sniptidy_check', array( self::class, 'check' ) );
	}

	public static function check(): void {
		if ( 'POST' !== Runtime::method() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) || ! check_ajax_referer( 'sniptidy_draft', 'nonce', false ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sniptidy' ), 403 );
		}
		$lang   = isset( $_POST['language'] ) && is_string( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : null;
		// Source code is checked verbatim and never stored or printed here, so it is unslashed but not sanitized.
		$source = isset( $_POST['source'] ) && is_string( $_POST['source'] ) ? wp_unslash( $_POST['source'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! in_array( $lang, array( 'php', 'xml', 'css', 'js', 'html' ), true ) || ! is_string( $source ) ) {
			wp_send_json_error( __( 'Expected CSS, PHP, JS, HTML or XML source.', 'sniptidy' ), 400 );
		}
		if ( strlen( $source ) > 262144 || ! preg_match( '//u', $source ) ) {
			wp_send_json_error( __( 'Expected UTF-8 up to 256 KiB.', 'sniptidy' ), 400 );
		}
		$issues = self::issues( $lang, $source );
		if ( ! $issues && 'php' === $lang ) {
			$issues = self::php_policy( $source );
		}
		wp_send_json_success( array( 'issues' => $issues ) );
	}

	/**
	 * SnipTidy beta.2: list every unsupported PHP line, not only the first. After each error the failing line is
	 * blanked and the snippet is checked again (at most 20 times). It stops if blanking a line breaks the syntax.
	 */
	public static function php_policy( string $source ): array {
		$issues = array();
		$lines  = explode( "\n", $source );
		for ( $round = 0; $round < 20; $round++ ) {
			$result = Runtime::validate( 'php', implode( "\n", $lines ) );
			if ( ! is_wp_error( $result ) ) {
				break;
			}
			$line = (int) ( $result->get_error_data()['line'] ?? 1 );
			$issues[] = self::issue( $result->get_error_message(), $line )[0];
			if ( ! isset( $lines[ $line - 1 ] ) || '' === trim( $lines[ $line - 1 ] ) ) {
				break;
			}
			$lines[ $line - 1 ] = '';
			if ( self::issues( 'php', implode( "\n", $lines ) ) ) {
				break;
			}
		}
		return $issues;
	}

	private static function issue( string $message, int $line = 1, int $column = 1 ): array {
		return array( array(
			'line'    => max( 1, $line ),
			'column'  => max( 1, $column ),
			'message' => $message,
		) );
	}

	public static function issues( string $language, string $source ): array {
		if ( in_array( $language, array( 'css', 'js', 'html' ), true ) ) {
			$result = Runtime::validate( $language, $source );
			if (true === $result) return array();
			$line = $result->get_error_data()['line'] ?? 1;
			$text = explode("\n",$source)[$line-1] ?? '';
			$column = strspn($text," \t")+1;
			if ($language==='css' && str_contains($result->get_error_message(),'CSS escape') && false!==strpos($text,'\\')) $column=1+strpos($text,'\\');
			$message = $result->get_error_message();
			$token = '';
			if ( 'js' === $language && preg_match( '/: (\w+) is not supported in DOM Actions/', $message, $match ) ) {
				$token = $match[1];
			} elseif ( 'html' === $language && preg_match( '/(?:Unsupported HTML element: |Unsupported attribute: |Duplicate attribute: |Quote the value of |Attribute )([\w-]+)/i', $message, $match ) ) {
				$token = $match[1];
			} elseif ( 'css' === $language && preg_match( '/(?:property “|semicolon after )([-\w]+)/u', $message, $match ) ) {
				$token = $match[1];
			}
			if ( '' !== $token && preg_match( '~(?<![\w-])' . preg_quote( $token, '~' ) . '(?![\w-])~i', $text, $hit, PREG_OFFSET_CAPTURE ) ) {
				$column = 1 + preg_match_all( '/./u', substr( $text, 0, $hit[0][1] ) );
			}
			$issues = self::issue($message,$line,$column);
			// Recheck the remaining DOM actions in context, retaining const bindings and line numbers.
			if ( 'js' === $language && strlen( $source ) < 32768 ) {
				$lines = explode( "\n", $source );
				while ( count( $issues ) < 20 && ! empty( $result->get_error_data()['line'] ) ) {
					$lines[ $line - 1 ] = '';
					$result = DomActions::parse( implode( "\n", $lines ) );
					if ( ! is_wp_error( $result ) ) break;
					$next = $result->get_error_data()['line'] ?? 0;
					if ( $next <= $line ) break;
					$line = $next;
					$text = $lines[ $line - 1 ];
					$message = $result->get_error_message();
					$column = strspn( $text, " \t" ) + 1;
					if ( preg_match( '/: (\w+) is not supported in DOM Actions/', $message, $match ) && false !== strpos( $text, $match[1] ) ) {
						$column = 1 + preg_match_all( '/./u', strstr( $text, $match[1], true ) );
					}
					$issues[] = self::issue( $message, $line, $column )[0];
				}
			}
			if ('css' === $language && strlen($source)<32768 && preg_match_all('/^([ \t]*)([-\w]+:[^{};\n]+;)[ \t]*$/m',$source,$matches,PREG_OFFSET_CAPTURE)) {
				foreach (array_slice($matches[2],0,200) as [$decl,$offset]) {
					$n=1+substr_count(substr($source,0,$offset),"\n");
					if ($n===$line || str_starts_with($decl,'src:')) continue;
					$error=Runtime::validate('css','p{'.$decl.'}');
					if (is_wp_error($error)) $issues[]=array('line'=>$n,'column'=>$offset-(int)strrpos(substr($source,0,$offset),"\n"),'message'=>str_replace('CSS line 1:',"CSS line $n:",$error->get_error_message()));
				}
			}
			return $issues;
		}
		if ( 'php' === $language ) {
			if ( ! function_exists( 'token_get_all' ) ) {
				return self::issue( __( 'PHP tokenizer unavailable.', 'sniptidy' ) );
			}
			// Prefix tagless snippets on the same line to preserve parser line numbers.
			$trimmed = ltrim( $source );
			if ( str_starts_with( $trimmed, '<?' ) && ! preg_match( '/^<\?(?:php(?:\s|$)|=)/i', $trimmed ) ) {
				return self::issue( __( 'Use <?php followed by whitespace, or omit the opening tag.', 'sniptidy' ), 1 + substr_count( substr( $source, 0, strlen( $source ) - strlen( $trimmed ) ), "\n" ) );
			}
			$code = str_starts_with( $trimmed, '<?' ) ? $source : '<?php ' . $source;
			try {
				$names = array();
				$tokens = token_get_all( $code, TOKEN_PARSE );
				$depth = 0;
				$scope = 0;
				$namespace = false;
				$import = false;
				$function = false;
				foreach ( $tokens as $token ) {
					if ( ! is_array( $token ) ) {
						if ( '{' === $token ) {
							++$depth;
							if ( $namespace ) { $scope = $depth; }
						}
						if ( ';' === $token || '{' === $token ) { $namespace = false; $import = false; }
						if ( '}' === $token ) { --$depth; $scope = min( $scope, $depth ); }
						if ( '&' !== $token ) { $function = false; }
						continue;
					}
					[ $type, $text, $line ] = $token;
					if ( T_INLINE_HTML === $type && '' !== trim( $text ) ) {
						return self::issue( __( 'Unexpected HTML outside PHP.', 'sniptidy' ), $line );
					}
					if ( in_array( $type, array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) { ++$depth; }
					if ( in_array( $type, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) || '&' === $text ) { continue; }
					if ( T_NAMESPACE === $type ) { $namespace = true; $names = array(); }
					if ( T_USE === $type ) { $import = true; }
					if ( $function && T_STRING === $type ) {
						$name = strtolower( $text );
						if ( isset( $names[ $name ] ) ) {
							return self::issue( __( 'Duplicate top-level function name.', 'sniptidy' ), $line );
						}
						$names[ $name ] = true;
					}
					$function = ! $import && $scope === $depth && T_FUNCTION === $type;
				}
				return array();
			} catch ( \CompileError $error ) {
				$line = max(1,$error->getLine());
				$previous = rtrim(explode("\n",$source)[$line-2] ?? '');
				if ($line>1 && preg_match('/(?:echo|print|\$\w+\s*=)/',$previous) && !str_ends_with($previous,';')) {
					return self::issue('Check for a missing semicolon.', $line-1);
				}
				return self::issue('Check PHP syntax, matching quotes, parentheses and semicolons.', $line);
			}
		}

		if ( 'xml' !== $language || ! class_exists( \DOMDocument::class ) ) {
			return self::issue( __( 'Parser unavailable.', 'sniptidy' ) );
		}
		if ( '' === trim( $source ) ) {
			return self::issue( __( 'Expected an XML root element.', 'sniptidy' ) );
		}
		// Accept UTF-8 only so the declaration scan and the XML parser see the same bytes.
		if ( str_contains( $source, "\0" ) || ! preg_match( '//u', $source ) ||
			preg_match( '~<\?xml\s+[^?]*\bencoding\s*=\s*["\x27](?!utf-8["\x27])~i', $source ) ) {
			return self::issue( __( 'Use UTF-8 XML.', 'sniptidy' ) );
		}
		if ( preg_match( '/<!(?:DOCTYPE|ENTITY)\b/i', $source, $match, PREG_OFFSET_CAPTURE ) ) {
			return self::issue( __( 'DTDs and entity declarations are disabled.', 'sniptidy' ), 1 + substr_count( substr( $source, 0, $match[0][1] ), "\n" ) );
		}
		$previous = libxml_use_internal_errors( true );
		try {
			libxml_clear_errors();
			$document                     = new \DOMDocument();
			$document->resolveExternals   = false;
			$document->substituteEntities = false;
			$valid                        = $document->loadXML( $source, LIBXML_NONET );
			foreach ( libxml_get_errors() as $error ) {
				if ( $error->level >= LIBXML_ERR_ERROR ) {
					return self::issue( trim( $error->message ), $error->line, $error->column );
				}
			}
			return $valid ? array() : self::issue( __( 'Invalid XML.', 'sniptidy' ) );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
	}
}
