<?php
/** Read-only preview of a validated revision on a static sample. */
declare(strict_types=1);

namespace SnipTidy;

final class Preview {
	public static function request(): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' )
			|| ! check_ajax_referer( 'sniptidy_draft', 'nonce', false ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sniptidy' ), 403 );
		}
		nocache_headers();
		$result = self::document( wp_unslash( $_POST ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), 422 );
		}
		wp_send_json_success( array( 'html' => $result ) );
	}

	public static function document( array $input ): string|\WP_Error {
		$lang = $input['language'] ?? '';
		$source = $input['source'] ?? '';
		if ( ! is_string( $lang ) || ! is_string( $source ) || ! in_array( $lang, array( 'css', 'text', 'html' ), true ) ) {
			return new \WP_Error( 'preview_type', __( 'Preview supports CSS, plain text and simple HTML.', 'sniptidy' ) );
		}
		$rules = Placement::parse( $input, $lang );
		$valid = Runtime::validate( $lang, $source );
		if ( 'css' === $lang && is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( ! $rules || true !== $valid ) {
			return new \WP_Error( 'preview_invalid', __( 'Check placement and use supported CSS or simple formatting without attributes. No code has been published.', 'sniptidy' ) );
		}
		$head = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><meta name="viewport" content="width=device-width,initial-scale=1">';
		$head .= '<style>body{margin:0;font:16px/1.6 system-ui;color:#193348;background:#fff}main,footer,.sniptidy-output{padding:20px}#wpadminbar{background:#1d2327;color:white;padding:6px 16px;font-size:13px}footer{border-top:1px solid #dde6ed}</style>';
		$sample = '<div id="wpadminbar">WordPress</div><main><article class="post"><h1 class="article-title">' . esc_html__( 'A sample article', 'sniptidy' ) . '</h1><p class="intro">' . esc_html__( 'Preview typography, spacing and colours here.', 'sniptidy' ) . '</p><button class="button">' . esc_html__( 'Read more', 'sniptidy' ) . '</button></article></main><footer>' . esc_html__( 'Sample footer', 'sniptidy' ) . '</footer>';
		$media = Runtime::media( $rules['device'] );
		if ( 'css' === $lang ) {
			// The same restricted CSS grammar used for publication excludes angle brackets and URLs.
			$output = '<style>' . ( $media ? '@media ' . $media . '{' . $source . '}' : $source ) . '</style>';
		} else {
			if ( $media ) {
				$head .= '<style>@media not all and ' . $media . '{.sniptidy-output{display:none!important}}</style>';
			}
			$output = '<div class="sniptidy-output">' . Runtime::formatted( $lang, $source ) . '</div>';
		}
		return $head . ( 'head' === $rules['position'] ? $output : '' ) . '</head><body>'
			. ( 'body' === $rules['position'] ? $output : '' ) . $sample
			. ( 'footer' === $rules['position'] ? $output : '' ) . '</body></html>';
	}
}
