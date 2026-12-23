<?php
/** Read-only preview of a validated revision on a static sample. */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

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
		wp_send_json_success( array( 'html' => $result, 'original' => self::document( array( 'language' => 'text', 'source' => 'sample' ), true ) ) );
	}

	public static function document( array $input, bool $original = false ): string|\WP_Error {
		$lang = $input['language'] ?? '';
		$source = $input['source'] ?? '';
		if ( ! is_string( $lang ) || ! is_string( $source ) || ! in_array( $lang, array( 'css', 'text', 'html', 'js', 'php' ), true ) ) {
			return new \WP_Error( 'preview_type', __( 'Preview supports CSS, DOM actions, plain text, supported HTML and limited PHP output.', 'sniptidy' ) );
		}
		$rules = Placement::parse( $input, $lang );
		if ( ! $rules ) { return Placement::problem( $input, $lang ); }
		$valid = Runtime::validate( $lang, $source );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( ! $rules || true !== $valid ) {
			return new \WP_Error( 'preview_invalid', __( 'Check the placement and output settings. No code has been published.', 'sniptidy' ) );
		}
		$head = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><meta name="viewport" content="width=device-width,initial-scale=1">';
		// SnipTidy beta.2: plain string instead of a nowdoc (WordPress.org reviewers ask plugins not to use heredoc/nowdoc).
		$head .= '<style>
*{box-sizing:border-box}
:where(body){margin:0;font:16px/1.5 system-ui;color:#183349;background:#fff;overflow-wrap:anywhere}
:where(#wpadminbar,body>footer){display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 5%;font-size:13px}
:where(#wpadminbar){background:#142e43;color:#fff}
:where(main){padding:34px 5%;background:linear-gradient(110deg,#f8fbfd,#edf7f5)}
:where(article){max-width:980px;margin:auto;display:grid;grid-template-columns:1.4fr 1fr;gap:32px;align-items:center}
:where(.headline){color:#59738c;font-size:13px;font-weight:650;margin:0 0 10px}
:where(h1.article-title){font:700 clamp(26px,4vw,42px)/1.1 system-ui;letter-spacing:-.035em;margin:0}
:where(.intro){color:#52687a;font-size:15px;margin:14px 0 20px}
:where(.button){border:0;border-radius:8px;padding:11px 18px;font:600 14px system-ui;background:#075e54;color:white}
:where(aside){background:#17384b;padding:22px;color:#d5f8f1;border-radius:16px;font:14px/2 monospace;box-shadow:0 12px 24px #102d431a}
:where(aside b){color:#74dfc7}
:where(.sniptidy-output){grid-column:1/-1;outline:1px dashed #7ab7ae;outline-offset:-1px;background:#e8f7f4;color:#17384b}
:where(body>footer){background:#25465b;color:#fff}

@media(max-width:620px){article{display:block}aside{display:none}main{padding:24px 6%}}
</style>';
		$sample = '<div id="wpadminbar"><strong>SnipTidy</strong><span>' . esc_html__( 'Sample site', 'sniptidy' ) . '</span></div>'
			. '<main><article class="post"><div class="hero-copy"><p class="headline">' . esc_html__( 'Design & development', 'sniptidy' ) . '</p>'
			. '<h1 class="article-title">' . esc_html__( 'Small changes, better pages', 'sniptidy' ) . '</h1>'
			. '<p class="intro">' . esc_html__( 'Try a new heading, change the colors or add a note to this article.', 'sniptidy' ) . '</p>'
			. '<p>Read the example and compare your draft with the original.</p><button class="button" disabled>' . esc_html__( 'Read more', 'sniptidy' ) . ' &rarr;</button></div>'
			. '<aside><b>&lt; / &gt;</b><br>.hero-copy p.headline<br>.article-title<br>.intro<br>.button</aside></article></main>'
			. '<footer><strong>' . esc_html__( 'Sample footer', 'sniptidy' ) . '</strong><span>SnipTidy</span></footer>';
		if ( $original ) {
			return $head . '</head><body>' . $sample . '</body></html>';
		}
		$media = Runtime::media( $rules['device'] );
		if ( 'js' === $lang ) {
			$nonce = bin2hex( random_bytes( 16 ) );
			$head = str_replace( 'default-src', "script-src 'nonce-" . $nonce . "'; default-src", $head );
			$output = DomActions::script( DomActions::parse( $source ), $media, $nonce );
		} elseif ( 'css' === $lang ) {
			$source = Runtime::compact_css( $source );
			$output = '<style>' . ( $media ? '@media ' . $media . '{' . $source . '}' : $source ) . '</style>';
		} else {
			if ( $media ) {
				$head .= '<style>@media not all and ' . $media . '{.sniptidy-output{display:none!important}}</style>';
			}
			$output = '<div class="sniptidy-output">' . Runtime::formatted( $lang, $source ) . '</div>';
		}
		if ( in_array( $rules['position'], array( 'before_content', 'after_content', 'after_paragraph', 'shortcode' ), true ) ) {
			if ( 'after_paragraph' === $rules['position'] ) {
				if ( $rules['paragraph'] > 2 ) {
					// The parent dialog shows the out-of-range notice outside the iframe.
				} else {
					$parts = explode( '</p>', $sample );
					$index = $rules['paragraph'] + 1;
					$parts[$index] = $output . $parts[$index];
					$sample = implode( '</p>', $parts );
				}
			} elseif ( 'shortcode' === $rules['position'] ) {
				$sample = str_replace( '<button class="button"', '<section><small>Shortcode sample</small>' . $output . '</section><button class="button"', $sample );
			} else {
				$sample = 'before_content' === $rules['position'] ? str_replace( '<article class="post">', '<article class="post">' . $output, $sample ) : str_replace( '</article>', $output . '</article>', $sample );
			}
		}
		if ( 'get_footer' === $rules['position'] ) { $sample = str_replace( '<footer>', $output . '<footer>', $sample ); }
		if ( 'get_sidebar' === $rules['position'] ) { $sample = str_replace( '<aside>', $output . '<aside>', $sample ); }
		if ( 'body' === $rules['position'] ) { $sample = str_replace( '<main>', $output . '<main>', $sample ); }
		return $head . ( 'head' === $rules['position'] ? $output : '' ) . '</head><body>'
			. $sample
			. ( 'footer' === $rules['position'] ? $output : '' ) . '</body></html>';
	}
}
