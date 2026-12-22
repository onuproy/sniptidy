<?php
/** Convert a small set of JS statements into data for a fixed DOM renderer. */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class DomActions {
	private static function statement( string $line ): ?array {
		if ( preg_match( '~^console\.log\(\s*(".*")\s*\)\s*;?$~D', $line, $log ) ) {
			$message = json_decode( $log[1] );
			return is_string( $message ) ? array( '', 'log', $message ) : null;
		}
		if ( ! preg_match( '~^document\.(querySelector|getElementById)\(\s*"([.#]?[a-zA-Z_][\w-]{0,63})"\s*\)\.(.+)$~D', $line, $parts ) ) {
			return null;
		}
		$by_id = 'getElementById' === $parts[1];
		if ( $by_id === str_contains( '.#', $parts[2][0] ) ) {
			return null;
		}
		$selector = $by_id ? '#' . $parts[2] : $parts[2];
		if ( preg_match( '~^classList\.(add|remove|toggle)\(\s*"([a-zA-Z_][\w-]{0,63})"\s*\)\s*;?$~D', $parts[3], $method ) ) {
			return array( $selector, $method[1], $method[2] );
		}
		if ( ! preg_match( '~^([\w.]+)\s*=\s*(".*")\s*;?$~D', $parts[3], $assignment ) ) {
			return null;
		}
		$value = json_decode( $assignment[2] );
		if ( ! is_string( $value ) ) {
			return null;
		}
		$allowed = match ( $assignment[1] ) {
			'textContent' => true,
			'style.color', 'style.backgroundColor' => preg_match( '/^#[a-f0-9]{6}$/iD', $value ),
			'style.fontSize' => preg_match( '/^(?:[1-9]\d?|1\d\d|200)px$/D', $value ),
			'style.fontWeight' => preg_match( '/^[1-9]00$/D', $value ),
			'style.textAlign' => in_array( $value, array( 'left', 'right', 'center', 'start', 'end' ), true ),
			default => false,
		};
		return $allowed ? array( $selector, $assignment[1], $value ) : null;
	}

	public static function parse( string $source ): array|\WP_Error {
		$actions = array();
		$refs = array();
		foreach ( explode( "\n", $source ) as $index => $line ) {
			$line = trim( $line, " \t\r" );
			$line = preg_replace('~"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|\\x27(?:[^\\x27\\\\]|\\\\.)*\\x27(*SKIP)(*F)|//.*$~', '', $line) ?? $line;
			$line = rtrim($line);
			if ( '' === $line || str_starts_with( $line, '//' ) ) {
				continue;
			}
			if ( preg_match( '~^</?script\b~i', $line ) ) {
				$error = __( 'Remove the script tags. Enter JavaScript actions only.', 'sniptidy' );
			} elseif ( count( $actions ) >= 20 || strlen( $line ) > 1024 ) {
				$error = __( 'Use up to 20 actions and 1024 bytes per action.', 'sniptidy' );
			} else {
				$line = preg_replace_callback( "~\"(?:[^\"\\\\]|\\\\.)*\"(*SKIP)(*F)|'([^'\"\\\\\r\n]*)'~", static fn( $m ) => wp_json_encode( $m[1] ), $line );
				if ( count( $refs ) < 20 && preg_match( '~^const\s+([a-zA-Z_]\w*)\s*=\s*(document\.(?:querySelector|getElementById)\("[.#]?[\w-]+"\))\s*;?$~D', $line, $binding ) && ! isset( $refs[$binding[1]] ) && self::statement( $binding[2] . '.textContent = "";' ) ) {
					$refs[$binding[1]] = $binding[2];
					continue;
				}
				$expand = static fn( $s ) => preg_replace_callback( '~^(\w+)\.~', static fn( $m ) => ( $refs[$m[1]] ?? $m[1] ) . '.', trim( $s ) );
				$line = $expand( $line );
				$action = self::statement( $line );
				if ( ! $action && preg_match( '~^setTimeout\(\s*\(\)\s*=>\s*(.+),\s*(\d{1,5})\s*\)\s*;?$~D', $line, $delay ) ) {
					$inner = self::statement( $expand( $delay[1] ) );
					if ( $inner && (int) $delay[2] <= 30000 ) { $action = array( '', 'delay', array( (int) $delay[2], $inner ) ); }
				}
				if ( ! $action && preg_match( '~^(document\.\w+\("[.#]?[\w-]+"\))\.addEventListener\(\s*"click"\s*,\s*\(\)\s*=>\s*(.+)\)\s*;?$~D', $line, $click ) ) {
					$target = self::statement( $click[1] . '.textContent = "";' );
					$inner = self::statement( $expand( $click[2] ) );
					if ( $target && $inner ) { $action = array( $target[0], 'click', $inner ); }
				}
				if ( null !== $action ) {
					$actions[] = $action;
					continue;
				}
				// SnipTidy beta.1 (M-3): name the fix for let/var and for HTML pasted into JavaScript.
				$error = match ( true ) {
					preg_match('~^\s*(let|var)\s~',$line,$bad) === 1 => $bad[1].' is not supported. Use const with querySelector or getElementById.',
					preg_match('~^\s*<\s*(script|div|p|span|style|a|!--)~i',$line) === 1 => 'This looks like HTML. Change the language to HTML, or remove the tags.',
					preg_match('~\b(innerHTML|insertAdjacentHTML|dataset|localStorage|jQuery|import|class|async|setInterval|let|var)\b~',$line,$bad) === 1 => $bad[1].' is not supported in DOM Actions. Use a fixed selector and a supported action.',
					str_contains($line,'/*') => 'Block comments are unsupported. Use // comments.',
					str_contains( $line, 'eval(' ) => 'eval() is blocked.',
					str_contains( $line, 'fetch(' ) => 'fetch() is unavailable. Network requests are disabled.',
					str_starts_with( $line, 'const ' ) => 'Bind const to a querySelector or getElementById target.',
					! str_contains( $line, ')' ) => 'Check statement syntax and parentheses.',
					str_contains( $line, '.style.' ) => 'Unsupported style or value. Check units and colors.',
					default => 'Unsupported statement. Use one supported action per line with a quoted value.',
				};
			}
			return new \WP_Error( 'sniptidy_js_rule', sprintf( 
			/* translators: 1: Source line number. 2: JavaScript validation message. */
			__( 'JavaScript line %1$d: %2$s', 'sniptidy' ), $index + 1, $error ), array( 'status' => 422, 'line' => $index + 1 ) );
		}
		return $actions ?: new \WP_Error( 'sniptidy_js_empty', __( 'Enter a DOM action.', 'sniptidy' ), array( 'status' => 422 ) );
	}

	public static function script( array $actions, string $media, string $nonce = '', bool $print = false ): string {
		$data = wp_json_encode( array( $actions, $media ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS );
		if ( ! $data ) {
			return '';
		}
		$js = <<<'JS'
(function (actions, media) {
	const warn = (selector) => {
		if (typeof document.createElement !== "function" || typeof window === 'undefined' || !window.parent || window.parent === window) return;
		const note = document.createElement('p');
		note.setAttribute('role','status');
		note.textContent = 'No eligible sample element for ' + selector + '. Check the selector, element type and nested content.';
		document.body.append(note);
	};
	const run = (batch = actions) => {
		if (media && !window.matchMedia(media).matches) return;
		for (const [selector, property, value] of batch) {
			if (property === 'delay') { setTimeout(() => run([value[1]]), value[0]); continue; }
			if (property === 'log') {
				console.log(value);
				continue;
			}
			const node = document.querySelector(selector);
			if (!node || !node.matches('h1,h2,h3,h4,h5,h6,p,span,strong,em,small,li,div,section,article')
				|| node.closest('#wpadminbar,form,[contenteditable]')) { warn(selector); continue; }
			if (property === 'click') node.addEventListener('click', () => run([value]));
			if (property === 'textContent' && node.childElementCount) { warn(selector); console.warn('SnipTidy skipped nested content', selector); }
			if (property === 'textContent' && !node.childElementCount) node.textContent = value;
			if (property === 'add') node.classList.add(value);
			if (property === 'remove') node.classList.remove(value);
			if (property === 'toggle') node.classList.toggle(value);
			if (property === 'style.fontSize') node.style.fontSize = value;
			if (property === 'style.fontWeight') node.style.fontWeight = value;
			if (property === 'style.textAlign') node.style.textAlign = value;
			if (property === 'style.color') node.style.color = value;
			if (property === 'style.backgroundColor') node.style.backgroundColor = value;
		}
	};
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => run(), {once:true});
	else run();
})
JS;
		if ( '' === $nonce ) {
			$js = preg_replace('/const warn = .*?const run = /s','const warn = () => {}; const run = ',$js);
		}
		$js = preg_replace('/[\\t\\r\\n]+/', ' ', $js) ?? $js;
		if ( '' === $nonce && ( doing_action('wp_footer') || doing_action('wp_body_open') ) ) {
			// SnipTidy beta.1: global renamed from snipTidyRun146 (no version number in a public name).
			static $sent = false;
			$init = $sent ? '' : 'window.snipTidyRun = ' . $js . ';';
			$sent = true;
			$script = $init . 'window.snipTidyRun(...' . $data . ');';
			if ( $print ) {
				wp_print_inline_script_tag( $script );
				return '';
			}
			return wp_get_inline_script_tag( $script );
		}
		return wp_get_inline_script_tag( $js . '(...' . $data . ');', $nonce ? array( 'nonce' => $nonce ) : array() );
	}
}
