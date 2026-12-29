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
		// SnipTidy Lite: only CSS and HTML have live checks. PHP, JavaScript and XML snippets were removed.
		if ( ! in_array( $lang, array( 'css', 'html' ), true ) || ! is_string( $source ) ) {
			wp_send_json_error( __( 'Expected CSS or HTML source.', 'sniptidy' ), 400 );
		}
		if ( strlen( $source ) > 262144 || ! preg_match( '//u', $source ) ) {
			wp_send_json_error( __( 'Expected UTF-8 up to 256 KiB.', 'sniptidy' ), 400 );
		}
		$issues = self::issues( $lang, $source );
		wp_send_json_success( array( 'issues' => $issues ) );
	}

	private static function issue( string $message, int $line = 1, int $column = 1 ): array {
		return array( array(
			'line'    => max( 1, $line ),
			'column'  => max( 1, $column ),
			'message' => $message,
		) );
	}

	public static function issues( string $language, string $source ): array {
		if ( in_array( $language, array( 'css', 'html' ), true ) ) {
			$result = Runtime::validate( $language, $source );
			if (true === $result) return array();
			$line = $result->get_error_data()['line'] ?? 1;
			$text = explode("\n",$source)[$line-1] ?? '';
			$column = strspn($text," \t")+1;
			if ($language==='css' && str_contains($result->get_error_message(),'CSS escape') && false!==strpos($text,'\\')) $column=1+strpos($text,'\\');
			$message = $result->get_error_message();
			$token = '';
			if ( 'html' === $language && preg_match( '/(?:Unsupported HTML element: |Unsupported attribute: |Duplicate attribute: |Quote the value of |Attribute )([\w-]+)/i', $message, $match ) ) {
				$token = $match[1];
			} elseif ( 'css' === $language && preg_match( '/(?:property “|semicolon after )([-\w]+)/u', $message, $match ) ) {
				$token = $match[1];
			}
			if ( '' !== $token && preg_match( '~(?<![\w-])' . preg_quote( $token, '~' ) . '(?![\w-])~i', $text, $hit, PREG_OFFSET_CAPTURE ) ) {
				$column = 1 + preg_match_all( '/./u', substr( $text, 0, $hit[0][1] ) );
			}
			$issues = self::issue($message,$line,$column);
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
		return self::issue( __( 'Parser unavailable.', 'sniptidy' ) );
	}
}
