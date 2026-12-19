<?php
/**
 * Advisory syntax checks, independent of saving drafts.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy;

final class Diagnostics {
	public static function register(): void {
		add_action( 'wp_ajax_sniptidy_check', array( self::class, 'check' ) );
	}

	public static function check(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) || ! check_ajax_referer( 'sniptidy_draft', 'nonce', false ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sniptidy' ), 403 );
		}
		$lang   = $_POST['language'] ?? null;
		$source = $_POST['source'] ?? null;
		if ( ! in_array( $lang, array( 'php', 'xml', 'css' ), true ) || ! is_string( $source ) ) {
			wp_send_json_error( __( 'Expected CSS, PHP or XML source.', 'sniptidy' ), 400 );
		}
		$source = wp_unslash( $source );
		if ( strlen( $source ) > 262144 || ! preg_match( '//u', $source ) ) {
			wp_send_json_error( __( 'Expected UTF-8 up to 256 KiB.', 'sniptidy' ), 400 );
		}
		wp_send_json_success( array( 'issues' => self::issues( $lang, $source ) ) );
	}

	private static function issue( string $message, int $line = 1, int $column = 1 ): array {
		return array( array(
			'line'    => max( 1, $line ),
			'column'  => max( 1, $column ),
			'message' => $message,
		) );
	}

	public static function issues( string $language, string $source ): array {
		if ( 'css' === $language ) {
			$result = Runtime::validate( 'css', $source );
			return true === $result ? array() : self::issue( $result->get_error_message(), $result->get_error_data()['line'] ?? 1 );
		}
		if ( 'php' === $language ) {
			if ( ! function_exists( 'token_get_all' ) ) {
				return self::issue( __( 'PHP tokenizer unavailable.', 'sniptidy' ) );
			}
			// Prefix tagless snippets on the same line to preserve parser line numbers.
			$code = preg_match( '/^\s*<\?(?:php\b|=)/i', $source ) ? $source : '<?php ' . $source;
			try {
				token_get_all( $code, TOKEN_PARSE );
				return array();
			} catch ( \CompileError $error ) {
				return self::issue( $error->getMessage(), $error->getLine() );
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
