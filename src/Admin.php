<?php
/** Draft administration. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

final class Admin {
	private const TYPES = array(
		'css'  => 'text/css',
		'php'  => 'application/x-httpd-php',
		'js'   => 'application/javascript',
		'html' => 'text/html',
		'xml'  => 'application/xml',
		'text' => 'text/plain',
	);

	public static function register(): void {
		add_action( 'wp_ajax_sniptidy_library', static function () {
			check_ajax_referer( 'sniptidy_draft', 'nonce' );
			if ( ! self::allowed() ) {
				wp_send_json_error( null, 403 );
			}
			ob_start();
			Library::render();
			wp_send_json_success( ob_get_clean() );
		} );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'wp_ajax_sniptidy_save', array( self::class, 'save' ) );
		add_action( 'wp_ajax_sniptidy_restore', array( self::class, 'restore' ) );
	}

	private static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'edit_plugins' );
	}

	public static function menu(): void {
		if ( self::allowed() ) {
			$hook = add_menu_page( 'SnipTidy', 'SnipTidy', 'manage_options', 'sniptidy', array( self::class, 'render' ), 'dashicons-editor-code' );
			add_submenu_page( 'sniptidy', 'SnipTidy', __( 'All Snippets', 'sniptidy' ), 'manage_options', 'sniptidy' );
			add_submenu_page( 'sniptidy', 'SnipTidy', __( 'Add New', 'sniptidy' ), 'manage_options', 'admin.php?page=sniptidy&new=1' );
			add_action( 'admin_enqueue_scripts', static function ( $screen ) use ( $hook ) {
				if ( $screen !== $hook ) {
					return;
				}
				$base = plugin_dir_url( dirname( __DIR__ ) . '/sniptidy.php' );
				wp_enqueue_style( 'sniptidy-admin', $base . 'assets/admin.css', array(), '0.1.0-alpha.10' );
				wp_enqueue_script( 'sniptidy-controls', $base . 'assets/controls.js', array(), '0.1.0-alpha.10', true );
				wp_localize_script( 'sniptidy-controls', 'snipTidyControls', array(
					'nonce'     => wp_create_nonce( 'sniptidy_draft' ),
					'cancel' => __( 'Cancel', 'sniptidy' ),
					'confirm' => __( 'Confirm', 'sniptidy' ),
					'done' => __( 'Status updated.', 'sniptidy' ),
					'archive' => __( 'Archive this snippet and stop its output?', 'sniptidy' ),
					'trash' => __( 'Move this snippet to Trash and stop its output?', 'sniptidy' ),
					'saveFirst' => __( 'Save your changes before changing status.', 'sniptidy' ),
					'error'     => __( 'Status update failed. Reload and try again.', 'sniptidy' ),
				) );
				if ( ! isset( $_GET['id'] ) && ! isset( $_GET['new'] ) ) {
					return;
				}
				foreach ( array( 'htmlhint', 'csslint', 'esprima' ) as $parser ) {
					wp_enqueue_script( $parser );
				}
				$editor = wp_enqueue_code_editor( array( 'type' => 'text/css' ) );
				wp_enqueue_script( 'sniptidy-admin', plugins_url( 'assets/admin.js', dirname( __DIR__ ) . '/sniptidy.php' ), $editor ? array( 'code-editor' ) : array(), '0.1.0-alpha.10', true );
				wp_enqueue_style( 'sniptidy-review', $base . 'assets/review.css', array( 'sniptidy-admin' ), '0.1.0-alpha.10' );
				wp_enqueue_script( 'sniptidy-review', $base . 'assets/review.js', array( 'wp-i18n', 'sniptidy-admin', 'sniptidy-controls' ), '0.1.0-alpha.10', true );
				wp_localize_script(
					'sniptidy-admin',
					'snipTidy',
					array(
						'editor'  => $editor,
						'types'   => self::TYPES,
						'error'   => __( 'Could not confirm the save. Your edits are still here.', 'sniptidy' ),
						'saved'   => __( 'Draft saved. No code was run.', 'sniptidy' ),
						'unavailable' => __( 'Syntax check unavailable', 'sniptidy' ),
						'clear' => __( 'No issues reported', 'sniptidy' ),
						'missingValue' => __( 'Add a CSS value after the colon and close the rule with }.', 'sniptidy' ),
						'checking' => __( 'Checking…', 'sniptidy' ),
						'pending' => __( 'Saving draft…', 'sniptidy' ),
						'dirty'   => __( 'Unsaved changes', 'sniptidy' ),
						'confirm' => __( 'Replace unsaved changes with this revision?', 'sniptidy' ),
					)
				);
			} );
		}
	}

	private static function request(): array {
		if ( ! self::allowed() || ! check_ajax_referer( 'sniptidy_draft', 'nonce', false ) ) {
			wp_send_json_error( __( 'Permission denied.', 'sniptidy' ), 403 );
		}
		$post = wp_unslash( $_POST );
		foreach ( array( 'id', 'version' ) as $key ) {
			if ( ! isset( $post[ $key ] ) || false === filter_var( $post[ $key ], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) ) {
				wp_send_json_error( __( 'Invalid draft identifier.', 'sniptidy' ), 400 );
			}
		}
		return $post;
	}

	public static function respond( $result ): void {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), $result->get_error_data()['status'] ?? 500 );
		}
		ob_start();
		self::actions( $result );
		$result['controls'] = ob_get_clean();
		ob_start();
		self::recent();
		$result['recent'] = ob_get_clean();
		wp_send_json_success( $result );
	}

	private static function actions( array $item ): void {
		echo '<strong data-status="' . esc_attr( $item['status'] ) . '">' . esc_html( ucfirst( $item['status'] ) ) . '</strong> ';
		$draft = (int) $item['revision_no'];
		$live  = (int) ( $item['live_revision_no'] ?? 0 );
		?>
		<div class="st-revision-summary" aria-live="polite">
			<span><?php printf( esc_html__( 'Draft v%d', 'sniptidy' ), $draft ); ?></span>
			<?php if ( $live && 'active' === $item['status'] ) : ?>
				<span><?php printf( esc_html__( 'Live v%d', 'sniptidy' ), $live ); ?></span>
				<?php if ( $draft !== $live ) : ?>
					<p><?php printf( esc_html__( 'Visitors still see v%d. Publish to replace it.', 'sniptidy' ), $live ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		Controls::buttons( $item['id'], $item['lock_version'], $item['status'], $item['language'], $item['draft_id'] !== $item['active_id'] );
	}

	public static function save(): void {
		$post   = self::request();
		$title  = sanitize_text_field( $post['title'] ?? '' );
		$lang   = $post['language'] ?? null;
		$source = $post['source'] ?? null;
		// Keep draft source verbatim. Never execute it or render it as HTML.
		if ( ! preg_match( '/^.{1,190}$/usD', $title ) || ! is_string( $lang ) || ! isset( self::TYPES[ $lang ] ) || ! is_string( $source ) || strlen( $source ) > 262144 || ! preg_match( '//u', $source ) ) {
			wp_send_json_error( __( 'Check the title (1–190 characters), language and source (up to 256 KiB).', 'sniptidy' ), 400 );
		}
		self::respond( Storage::save( (int) $post['id'], (int) $post['version'], $title, $lang, $source, $post ) );
	}

	public static function restore(): void {
		$post = self::request();
		$rev  = filter_var( $post['revision_id'] ?? null, FILTER_VALIDATE_INT );
		if ( $rev < 1 || (int) $post['id'] < 1 ) {
			wp_send_json_error( __( 'Invalid revision.', 'sniptidy' ), 400 );
		}
		self::respond( Storage::restore( (int) $post['id'], (int) $post['version'], $rev ) );
	}

	private static function recent(): void {
		global $wpdb;
		$list = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id, s.title, r.language FROM %i s
				JOIN %i r ON r.snippet_id = s.id AND r.id = s.draft_id
				WHERE s.status IN (%s,%s,%s) ORDER BY s.updated_gmt DESC, s.id DESC LIMIT 8',
				$wpdb->prefix . 'sniptidy_snippets', $wpdb->prefix . 'sniptidy_revisions', 'draft', 'active', 'inactive'
			)
		);
		foreach ( $list as $snippet ) {
			$lang = isset( self::TYPES[ $snippet->language ] ) ? $snippet->language : 'unknown';
			$url = add_query_arg( 'id', $snippet->id, admin_url( 'admin.php?page=sniptidy' ) );
			?>
			<li><a data-item="<?php echo (int) $snippet->id; ?>" href="<?php echo esc_url( $url ); ?>">
				<span class="st-recent-title"><?php echo esc_html( $snippet->title ); ?></span>
				<span class="st-recent-type" data-language="<?php echo esc_attr( $lang ); ?>"><?php echo esc_html( 'unknown' === $lang ? '—' : strtoupper( $lang ) ); ?></span>
			</a></li>
			<?php
		}
	}

	public static function render(): void {
		global $wpdb;
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Permission denied.', 'sniptidy' ) );
		}
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$item = $id ? Storage::get( $id ) : array();
		if ( is_wp_error( $item ) ) {
			wp_die( esc_html( $item->get_error_message() ) );
		}
		wp_add_inline_script(
			'sniptidy-review',
			'window.snipTidyReview = ' . wp_json_encode( array( 'live' => $item['live'] ?? null ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
		$url  = admin_url( 'admin.php?page=sniptidy' );
		$editing = isset( $_GET['id'] ) || isset( $_GET['new'] );
		?>
		<div class="wrap st-app">
		<header class="st-top">
			<h1><span class="st-icon dashicons dashicons-editor-code" aria-hidden="true"></span> SnipTidy</h1>
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'new', 1, $url ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'New Draft', 'sniptidy' ); ?></a>
			<?php Controls::panel(); ?>
		</header>
		<?php

		if ( ! $editing ) {
			echo '<div class="st-library">';
			Library::render();
			echo '</div>';
			echo '</div>';
			return;
		}
		$revs = $id ? $wpdb->get_results( $wpdb->prepare( 'SELECT id,revision_no,author_id,created_gmt FROM %i WHERE snippet_id=%d ORDER BY revision_no DESC LIMIT 25', $wpdb->prefix . 'sniptidy_revisions', $id ) ) : array();
		?>
		<nav class="st-crumb"><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'All Snippets', 'sniptidy' ); ?></a> / <?php esc_html_e( 'Draft Editor', 'sniptidy' ); ?></nav>

		<form id="sniptidy-form" class="st-layout" method="post">
			<section class="st-editor-head">
			<?php wp_nonce_field( 'sniptidy_draft', 'nonce', false ); ?>
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="version" value="<?php echo (int) ( $item['lock_version'] ?? 0 ); ?>">
			<?php Autosave::panel( $id ); ?>
			<div class="st-fields">
				<label><?php esc_html_e( 'Title', 'sniptidy' ); ?><input required maxlength="190" placeholder="<?php esc_attr_e( 'Name This Snippet', 'sniptidy' ); ?>" name="title" value="<?php echo esc_attr( $item['title'] ?? '' ); ?>"></label>
				<label><?php esc_html_e( 'Language', 'sniptidy' ); ?><select name="language">
				<?php foreach ( self::TYPES as $key => $mime ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $item['language'] ?? 'css', $key ); ?>><?php echo esc_html( strtoupper( $key ) ); ?></option>
				<?php endforeach; ?>
				</select></label>
			</div>
			<div class="st-actions"><button type="button" class="button" id="st-preview"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><?php esc_html_e( 'Preview', 'sniptidy' ); ?></button>
				<button type="submit" class="button button-primary"><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 3h14l4 4v14H3zM7 3v7h9V3M7 21v-7h10v7"/></svg><?php esc_html_e( 'Save Draft', 'sniptidy' ); ?></button> <span role="status"></span></div>
			</section>
			<section class="st-editor-main">
			<div class="st-tools">
				<label for="sniptidy-source"><?php esc_html_e( 'Source', 'sniptidy' ); ?></label>
				<button type="button" id="st-undo" class="button"><?php esc_html_e( 'Undo', 'sniptidy' ); ?></button>
				<button type="button" id="st-redo" class="button"><?php esc_html_e( 'Redo', 'sniptidy' ); ?></button>
				<small>Ctrl + Space</small>
			</div>
			<textarea class="large-text code" id="sniptidy-source" name="source" rows="16">
<?php echo esc_textarea( $item['source'] ?? '' ); ?></textarea>
			<div id="st-diagnostics" aria-live="polite"></div>
				<section class="st-card st-versions">
					<div class="st-history-head">
						<h2><span class="dashicons dashicons-backup" aria-hidden="true"></span> <?php esc_html_e( 'Version History', 'sniptidy' ); ?></h2>
						<button type="button" class="button" id="st-compare"><?php esc_html_e( 'Compare', 'sniptidy' ); ?></button>
					</div>
					<details>
					<summary><?php esc_html_e( 'Restore as Draft', 'sniptidy' ); ?></summary>
					<div id="sniptidy-history">
					<?php foreach ( $revs as $rev ) : ?>
						<button type="button" class="button" data-rev="<?php echo (int) $rev->id; ?>">v<?php echo (int) $rev->revision_no; ?> · <?php echo esc_html( get_the_author_meta( 'display_name', $rev->author_id ) . ' · ' . $rev->created_gmt ); ?> UTC</button>
					<?php endforeach; ?>
					</div>
				</details>
				</section>
			</section>
			<aside>
				<div class="st-card" id="st-lifecycle"><?php if ( $id ) { self::actions( $item ); } else { esc_html_e( 'Output is off. Save a draft to enable publishing.', 'sniptidy' ); } ?></div>
				<?php Placement::fields( $item ); ?>
				<div class="st-info"><?php esc_html_e( 'Save keeps the live revision unchanged. Switch on to publish the saved revision. Screen rules control visibility only. PHP, JavaScript and XML are draft-only.', 'sniptidy' ); ?></div>
				<section class="st-card"><h2><?php esc_html_e( 'Recent Snippets', 'sniptidy' ); ?></h2><ul id="sniptidy-recent">
				<?php self::recent(); ?>
				</ul></section>
			</aside>
		</form></div>
		<?php
	}
}
