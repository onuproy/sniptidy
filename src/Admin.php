<?php
/** Draft administration. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen filters (page, id, status, sort, folder, tag). Every value is allow-listed or cast to int; nothing is saved.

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
		add_action( 'wp_ajax_sniptidy_lookup', static function () {
			global $wpdb;
			check_ajax_referer( 'sniptidy_draft', 'nonce' );
			if ( ! self::allowed() ) { wp_send_json_error( null, 403 ); }
			if (isset($_POST['safe_state'])) wp_send_json_success(Runtime::emergency());
			if ( isset($_POST['recent']) ) {
				ob_start();
				self::recent();
				wp_send_json_success(ob_get_clean());
			}
			$id = absint( $_POST['id'] ?? 0 );
			if ( isset($_POST['inspect_rules']) ) {
				$input = wp_unslash($_POST);
				$lang = sanitize_key($input['language'] ?? '');
				$rules = Placement::parse($input,$lang);
				if (!$rules) { wp_send_json_error('Check placement settings.',422); }
				$count = null;
				if ('single' === $rules['target'] && 'after_paragraph' === $rules['position'] && current_user_can('read_post',$rules['page_id'])) {
					$page = get_post($rules['page_id']);
					if ($page && in_array($page->post_type,array('page','post'),true)) { $count = Placement::paragraphs($page->post_content); }
				}
				wp_send_json_success(array('count'=>$count,'warnings'=>Placement::warnings($rules)));
			}
			$rev = absint( $_POST['rev'] ?? 0 );
			if ( $rev && $id ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT revision_no, language, source, settings_json FROM %i WHERE snippet_id=%d AND id=%d', $wpdb->prefix . 'sniptidy_revisions', $id, $rev ), ARRAY_A );
				if ( ! $row ) { wp_send_json_error( null, 404 ); }
				$row['placement'] = json_decode( $row['settings_json'], true );
				unset( $row['settings_json'] );
				wp_send_json_success( $row );
			}
			$q = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
			$ids = array_slice( wp_parse_id_list( wp_unslash( $_POST['ids'] ?? '' ) ), 0, 100 );
			$args = array( 'post_type'=>array('page','post'), 'post_status'=>array('publish','private','draft','future','pending'), 'numberposts'=>12, 's'=>$q );
			if ( $ids ) { $args['post__in']=$ids; $args['numberposts']=count($ids); }
			elseif ( $id || ctype_digit($q) ) { $args['p']=$id ?: (int)$q; unset($args['s']); }
			$rows = get_posts($args);
			$list = array();
			foreach ( $rows as $p ) { if ( current_user_can('read_post', $p->ID) ) { $list[] = array('id'=>$p->ID,'title'=>($p->post_title ?: '(Untitled)') . ' · ' . ucfirst($p->post_type) . ('publish' === $p->post_status ? '' : ' · ' . ucfirst($p->post_status))); } }
			wp_send_json_success( $list );
		} );
		add_action( 'wp_ajax_sniptidy_library', static function () {
			check_ajax_referer( 'sniptidy_draft', 'nonce' );
			if ( ! self::allowed() ) {
				wp_send_json_error( null, 403 );
			}
			$section = isset( $_POST['section'] ) && is_string( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : 'sniptidy';
			if ( ! is_string( $section ) || ( 'sniptidy' !== $section && ! isset( self::sections()[ $section ] ) ) ) {
				wp_send_json_error( null, 400 );
			}
			ob_start();
			self::section_content( $section );
			wp_send_json_success( ob_get_clean() );
		} );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'wp_ajax_sniptidy_save', array( self::class, 'save' ) );
		add_action( 'wp_ajax_sniptidy_restore', array( self::class, 'restore' ) );
	}

	private static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'edit_plugins' );
	}

	private static function sections(): array {
		return array('sniptidy-import'=>__('Import JSON','sniptidy'),'sniptidy-recovery'=>__('Recovery Log','sniptidy'),'sniptidy-settings'=>__('Settings','sniptidy'));
	}

	public static function menu(): void {
		if ( self::allowed() ) {
			$hook = add_menu_page( 'SnipTidy', 'SnipTidy', 'manage_options', 'sniptidy', array( self::class, 'render' ), 'dashicons-editor-code' );
			add_submenu_page( 'sniptidy', 'SnipTidy', __( 'All Snippets', 'sniptidy' ), 'manage_options', 'sniptidy' );
			add_submenu_page( 'sniptidy', 'SnipTidy', __( 'Add New', 'sniptidy' ), 'manage_options', 'admin.php?page=sniptidy&new=1' );
			$screens = array($hook);
			foreach (self::sections() as $slug=>$name) {
				$screens[] = add_submenu_page('sniptidy',$name,$name,'manage_options',$slug,array(self::class,'render'));
			}
			add_action( 'admin_enqueue_scripts', static function ( $screen ) use ( $screens ) {
				if ( ! in_array($screen,$screens,true) ) {
					return;
				}
				$base = plugin_dir_url( dirname( __DIR__ ) . '/sniptidy.php' );
				wp_enqueue_style( 'sniptidy-admin', $base . 'assets/admin.min.css', array(), SNIPTIDY_VERSION );
				wp_enqueue_script( 'sniptidy-controls', $base . 'assets/controls.min.js', array(), SNIPTIDY_VERSION, true );
				wp_localize_script( 'sniptidy-controls', 'snipTidyControls', array(
					'nonce'     => wp_create_nonce( 'sniptidy_draft' ),
					'cancel' => __( 'Cancel', 'sniptidy' ),
					'confirm' => __( 'Confirm', 'sniptidy' ),
					'done' => __( 'Status updated.', 'sniptidy' ),
					'archive' => __( 'Archive this snippet?', 'sniptidy' ),
					'trash' => __( 'Move this snippet to Trash and stop its output?', 'sniptidy' ),
					'saveFirst' => __( 'Save your changes before changing status.', 'sniptidy' ),
					'error'     => __( 'Status update failed. Reload and try again.', 'sniptidy' ),
				) );
				if ( ! isset( $_GET['id'] ) && ! isset( $_GET['new'] ) ) {
					return;
				}
				$parsers = array();
				$scripts = wp_scripts();
				foreach ( array( 'html'=>'htmlhint', 'js'=>'esprima' ) as $lang=>$parser ) {
					$url = $scripts->registered[$parser]->src ?? '';
					if ( $url ) { $parsers[$lang] = str_starts_with($url,'/') ? $scripts->base_url . $url : $url; }
				}
				$editor = wp_enqueue_code_editor( array( 'type'=>'text/plain', 'codemirror'=>array('lint'=>false) ) );
				wp_enqueue_script( 'sniptidy-admin', plugins_url( 'assets/editor.min.js', dirname( __DIR__ ) . '/sniptidy.php' ), array_merge( array('wp-i18n','sniptidy-controls'), $editor ? array('code-editor') : array() ), SNIPTIDY_VERSION, true );
				wp_enqueue_style( 'sniptidy-review', $base . 'assets/review.min.css', array( 'sniptidy-admin' ), SNIPTIDY_VERSION );
				wp_localize_script(
					'sniptidy-admin',
					'snipTidy',
					array(
						'editor'  => $editor,
						'parsers' => $parsers,
						'types'   => self::TYPES,
						'error'   => __( 'Could not confirm the save. Your edits are still here.', 'sniptidy' ),
						'saved'   => __( 'Draft saved. No code was run.', 'sniptidy' ),
						'unavailable' => __( 'Syntax check unavailable', 'sniptidy' ),
						'clear' => __( 'No issues reported', 'sniptidy' ),
						'phpMismatch' => __( 'PHP tags found in HTML. Select PHP for limited text output or remove the PHP tags.', 'sniptidy' ),
						'testPHP' => __( 'Private Preview', 'sniptidy' ),
						'previewLabel' => __( 'Preview', 'sniptidy' ),
						'phpChecked' => __( 'Static checks passed. Use Private Preview to check output before publishing.', 'sniptidy' ),
						'missingValue' => __( 'Add a CSS value after the colon and close the rule with }.', 'sniptidy' ),
						'checking' => __( 'Checking…', 'sniptidy' ),
						'pending' => __( 'Saving draft…', 'sniptidy' ),
						'saveControls' => __( 'Save Draft to update live controls. Saving does not publish.', 'sniptidy' ),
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
			if ( isset( $result->get_error_data()['field'] ) ) { header( 'X-SnipTidy-Field: ' . sanitize_key( $result->get_error_data()['field'] ) ); }
			if ( ! empty( $result->get_error_data()['latest'] ) ) { header( 'X-SnipTidy-Version: ' . (int) $result->get_error_data()['latest'] ); }
			wp_send_json_error( $result->get_error_message(), $result->get_error_data()['status'] ?? 500 );
		}
		ob_start();
		self::actions( $result );
		$result['controls'] = ob_get_clean();
		$result['localTime'] = get_date_from_gmt( $result['updated_gmt'], get_option('date_format').' '.get_option('time_format') );
		$result['authorName'] = wp_get_current_user()->display_name;
		ob_start();
		self::recent();
		$result['recent'] = ob_get_clean();
		wp_send_json_success( $result );
	}

	private static function actions( array $item ): void {
		echo '<strong data-status="' . esc_attr( $item['status'] ) . '">' . esc_html__( 'Live Output', 'sniptidy' ) . '</strong> ';
		if ( 'xml' !== $item['language'] && !empty($item['placement']) ) {
			foreach ( Placement::warnings($item['placement']) as $warning ) {
				echo '<p class="st-rule-warning st-unpublished" role="status">' . esc_html($warning) . '</p>';
			}
		}
		$draft = (int) $item['revision_no'];
		$live  = (int) ( $item['live_revision_no'] ?? 0 );
		?>
		
		<div class="st-revision-summary" aria-live="polite">
			<span><?php printf( 
			/* translators: Draft revision number. */
			esc_html__( 'Draft v%d', 'sniptidy' ), (int) $draft ); ?></span>
			<?php if ( $live && 'active' === $item['status'] ) : ?>
				<span><?php printf( 
			/* translators: Live revision number. */
			esc_html__( 'Live v%d', 'sniptidy' ), (int) $live ); ?></span>
				<?php if ( $draft !== $live && ( $item['source'] !== $item['live']['source'] || $item['language'] !== $item['live']['language'] || $item['placement'] != $item['live']['placement'] ) ) : ?>
					<p><?php printf( '' === trim( $item['source'] ) ? 
			/* translators: Revision number visible to visitors. */
			esc_html__( 'Empty draft saved. Visitors still see v%d. Publish Draft will remove the live output and keep version history.', 'sniptidy' ) : 
			/* translators: Revision number visible to visitors. */
			esc_html__( 'Draft changes are not live. Visitors see v%d.', 'sniptidy' ), (int) $live ); ?></p>
					<button type="button" class="button" data-copy-live data-recover-revision="<?php echo (int) $item['active_id']; ?>"><?php esc_html_e( 'Copy Live to Draft', 'sniptidy' ); ?></button>
				<?php elseif ( $draft !== $live ) : ?>
					<p><?php esc_html_e( 'Draft matches live.', 'sniptidy' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		
		if ( 'php' === $item['language'] && '' !== trim( $item['source'] ) ) {
			$issues = Diagnostics::issues( 'php', $item['source'] );
			$eligibility = $issues ? true : Runtime::validate( 'php', $item['source'] );
			// SnipTidy beta.1 (L-12) + beta.2: syntax errors and blocked functions both use error styling.
			echo '<div class="st-php-check' . ( $issues || is_wp_error( $eligibility ) ? ' st-php-error' : '' ) . '" role="status">';
			if ( $issues ) {
				printf( 
			/* translators: 1: Source line number. 2: Validation message. */
			esc_html__( 'Saved PHP draft · Line %1$d — %2$s', 'sniptidy' ), (int) $issues[0]['line'], esc_html( $issues[0]['message'] ) );
				$previous = Storage::php_checkpoint( (int) $item['id'], $draft );
				if ( $previous ) {
					printf( '<button type="button" class="button" data-recover-revision="%d">' . 
			/* translators: Revision number to restore. */
			esc_html__( 'Restore Checked PHP v%d as Draft', 'sniptidy' ) . '</button>', (int) $previous['id'], (int) $previous['revision_no'] );
				}
			} else {
				// SnipTidy beta.1 (L-11): no "test before publishing" hint once the draft is the live version.
				$is_live = $live && $draft === $live;
				echo is_wp_error( $eligibility ) ? esc_html( $eligibility->get_error_message() ) : ( $is_live ? esc_html__( 'PHP output checks passed.', 'sniptidy' ) : esc_html__( 'PHP output checks passed. Test before publishing.', 'sniptidy' ) );
			}
			echo '</div>';
		}
		Controls::buttons( $item['id'], $item['lock_version'], $item['status'], $item['language'], ! $live || $item['source'] !== $item['live']['source'] || $item['language'] !== $item['live']['language'] || $item['placement'] != $item['live']['placement'], '' === trim( $item['source'] ), true );
	}

	public static function save(): void {
		$post   = self::request();
		$title = preg_replace( '/[ \t]+/', ' ', sanitize_text_field( $post['title'] ?? '' ) );
		$lang   = $post['language'] ?? null;
		$source = $post['source'] ?? null;
		// Keep draft source verbatim. Never execute it or render it as HTML.
		$bad = static function ( $field, $message ) {
			header( 'X-SnipTidy-Field: ' . $field );
			wp_send_json_error( $message, 400 );
		};
		if ( '' === trim( $title ) ) { $bad( 'title', 'Enter a snippet title.' ); }
		if ( ! preg_match( '/^.{1,190}$/usD', $title ) ) { $bad( 'title', 'Use at most 190 characters in the title.' ); }
		if ( ! is_string( $lang ) || ! isset( self::TYPES[$lang] ) ) { $bad( 'language', 'Choose a supported language.' ); }
		if ( ! is_string( $source ) || ! preg_match( '//u', $source ) ) { $bad( 'source', 'Use UTF-8 text for Source.' ); }
		if ( strlen( $source ) > 262144 ) { $bad( 'source', 'Source exceeds 256 KiB.' ); }
		if ( 'xml' !== $lang && 'single' === ( $post['target'] ?? '' ) && Placement::parse( $post, $lang ) ) {
			$page = get_post( (int) $post['page_id'] );
			if ( ! $page || !in_array($page->post_type,array('post','page'),true) || in_array( $page->post_status, array('trash','auto-draft'), true ) || ! current_user_can( 'read_post', $page->ID ) ) { $bad( 'page_id', 'Choose an existing page or post.' ); }
		}
		if ( 'xml' !== $lang && !empty($post['exclude_ids']) && ($rules = Placement::parse($post,$lang)) ) {
			foreach ( Placement::warnings($rules) as $warning ) {
				if ( str_starts_with($warning, 'Unknown or inaccessible excluded IDs:') ) { $bad('exclude_ids', $warning); }
			}
		}
		self::respond( Storage::save( (int) $post['id'], (int) $post['version'], $title, $lang, $source, $post ) );
	}

	public static function restore(): void {
		$post = self::request();
		$rev  = filter_var( $post['revision_id'] ?? null, FILTER_VALIDATE_INT );
		if ( $rev < 1 || (int) $post['id'] < 1 ) {
			wp_send_json_error( __( 'Invalid revision.', 'sniptidy' ), 400 );
		}
		self::respond( Storage::restore( (int) $post['id'], (int) $post['version'], $rev, '1' === ( $post['code_only'] ?? '' ) ) );
	}

	/** SnipTidy beta.1 (L-2): show history notes with the same field names as the editor. */
	private static function change_label( string $label ): string {
		return strtr( $label, array(
			'Exclude Ids' => __( 'Excluded IDs', 'sniptidy' ),
			'Page Id'     => __( 'Page or Post ID', 'sniptidy' ),
			'Target'      => __( 'Show On', 'sniptidy' ),
			'Position'    => __( 'Insert At', 'sniptidy' ),
			'Device'      => __( 'Screen Width', 'sniptidy' ),
			'Paragraph'   => __( 'Paragraph Number', 'sniptidy' ),
		) );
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
				<span class="st-lang st-recent-type" data-language="<?php echo esc_attr( $lang ); ?>"><?php echo esc_html( 'unknown' === $lang ? '—' : strtoupper( $lang ) ); ?></span>
			</a></li>
			<?php
		}
	}

	private static function section_content( string $section ): void {
		if ( 'sniptidy-import' === $section ) {
			Transfer::toolbar();
		} elseif ( isset( self::sections()[ $section ] ) ) {
			Preferences::panel( 'sniptidy-settings' === $section );
		} else {
			Library::render();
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
			'sniptidy-admin',
			'window.snipTidyReview = ' . wp_json_encode( array( 'live' => $item['live'] ?? null ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
		$url  = admin_url( 'admin.php?page=sniptidy' );
		$editing = isset( $_GET['id'] ) || isset( $_GET['new'] );
		?>
		<div class="wrap st-app">
		<div class="wp-header-end"></div>
		<header class="st-top">
			<h1><span class="st-icon dashicons dashicons-editor-code" aria-hidden="true"></span> SnipTidy</h1>
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'new', 1, $url ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'New Draft', 'sniptidy' ); ?></a>
			<?php Controls::panel(); ?>
		</header>
		<?php

		// SnipTidy beta.2: specific import/duplicate errors in error style (labels-only is a warning because the draft was saved).
		if ( isset( $_GET['st_transfer_error'] ) ) {
			$transfer_code = sanitize_key( wp_unslash( $_GET['st_transfer_error'] ) );
			echo '<div role="alert" class="notice ' . ( 'labels' === $transfer_code ? 'notice-warning' : 'notice-error' ) . ' inline st-transfer-error" data-st-clear-param="st_transfer_error"><p>' . esc_html( Transfer::message( $transfer_code ) ) . '</p></div>';
		}
		if ( ! $editing ) {
			$section = sanitize_key($_GET['page'] ?? 'sniptidy');
			$links = array('sniptidy'=>__('All Snippets','sniptidy')) + self::sections();
			echo '<nav class="st-shortcuts" aria-label="SnipTidy">';
			foreach ($links as $slug=>$name) {
				$icon = array( 'sniptidy'=>'list-view', 'sniptidy-import'=>'upload', 'sniptidy-recovery'=>'backup', 'sniptidy-settings'=>'admin-settings' )[ $slug ];
				echo '<a href="'.esc_url(admin_url('admin.php?page='.$slug)).'"'.($slug===$section?' aria-current="page"':'').'><span aria-hidden="true" class="dashicons dashicons-'.esc_attr($icon).'"></span>'.esc_html($name).'</a>';
			}
			echo '</nav>';
			echo '<div id="st-section" class="' . ( 'sniptidy' === $section ? 'st-library' : 'st-section-panel' ) . '">';
			self::section_content( $section );
			echo '</div></div>';
			return;
		}
		$history_limit = max(20,min(500,absint($_GET['history_limit'] ?? 20)));
		$revs = $id ? $wpdb->get_results( $wpdb->prepare( 'SELECT r.id,r.settings_json,r.language,r.revision_no,r.author_id,r.created_gmt, (BINARY r.source <> BINARY p.source OR r.language<>p.language) AS code_changed, BINARY r.settings_json <> BINARY p.settings_json AS rules_changed FROM %i r LEFT JOIN %i p ON p.snippet_id=r.snippet_id AND p.revision_no=r.revision_no-1 WHERE r.snippet_id=%d AND (r.revision_no > %d OR r.id=%d) ORDER BY r.revision_no DESC LIMIT %d', $wpdb->prefix . 'sniptidy_revisions', $wpdb->prefix . 'sniptidy_revisions', $id, max(0, (int)$item['revision_no'] - $history_limit), (int)($item['active_id'] ?? 0),$history_limit+1 ) ) : array();
		?>
		<nav class="st-crumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'sniptidy' ); ?>">
			<a href="<?php echo esc_url( $url ); ?>"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><?php esc_html_e( 'All Snippets', 'sniptidy' ); ?></a>
			<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
			<span aria-current="page"><?php esc_html_e( 'Draft Editor', 'sniptidy' ); ?></span>
		</nav>

		<form novalidate id="sniptidy-form" class="st-layout" method="post">
			<section class="st-editor-head">
			<?php wp_nonce_field( 'sniptidy_draft', 'nonce', false ); ?>
			<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="version" value="<?php echo (int) ( $item['lock_version'] ?? 0 ); ?>">
			<?php Autosave::panel( $id ); ?>
			<div class="st-fields">
				<label><?php esc_html_e( 'Title', 'sniptidy' ); ?><input required maxlength="190" placeholder="<?php esc_attr_e( 'Name This Snippet', 'sniptidy' ); ?>" name="title" value="<?php echo esc_attr( $item['title'] ?? '' ); ?>"></label>
				<label><?php esc_html_e( 'Language', 'sniptidy' ); ?><select name="language" data-language="<?php echo esc_attr( $item['language'] ?? 'css' ); ?>">
				<?php foreach ( self::TYPES as $key => $mime ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $item['language'] ?? 'css', $key ); ?>><?php echo esc_html( array('php'=>'PHP','js'=>'JavaScript','text'=>'Plain text')[$key] ?? strtoupper( $key ) ); ?></option>
				<?php endforeach; ?>
				</select></label>
			</div>
			<div class="st-actions"><button type="button" class="button" id="st-preview" title="Preview without publishing"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span id="st-preview-label"><?php esc_html_e( 'Preview', 'sniptidy' ); ?></span></button>
				<button type="submit" class="button button-primary"><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 3h14l4 4v14H3zM7 3v7h9V3M7 21v-7h10v7"/></svg><?php esc_html_e( 'Save Draft', 'sniptidy' ); ?></button> <span role="status"></span></div>
			</section>
			<section class="st-editor-main">
			<div class="st-tools">
				<label for="sniptidy-source"><?php esc_html_e( 'Source', 'sniptidy' ); ?></label>
				<button type="button" id="st-undo" title="Undo (Ctrl+Z)" class="button"><?php esc_html_e( 'Undo', 'sniptidy' ); ?></button>
				<button type="button" id="st-redo" title="Redo (Ctrl+Y)" class="button"><?php esc_html_e( 'Redo', 'sniptidy' ); ?></button>
				<small>Ctrl + Space · Suggestions &nbsp; Ctrl+S · Save Draft &nbsp; Ctrl+Z · Undo &nbsp; Ctrl+Y · Redo</small>
			</div>
			<textarea class="large-text code" id="sniptidy-source" name="source" rows="16">
<?php echo esc_textarea( $item['source'] ?? '' ); ?></textarea>
			<div id="st-diagnostics" aria-live="polite"></div>
			<details class="st-info"><summary><?php esc_html_e( 'What is allowed', 'sniptidy' ); ?></summary>
			<p data-help-lang="php" hidden>PHP · Limited Text Output · echo, print, local string variables only (no numeric, boolean, null or array literals), concatenation, trim, strtoupper, strtolower, ucfirst, lcfirst, ucwords, ltrim, rtrim, strlen, get_bloginfo("name"), home_url(). Opening PHP tag optional. Choose a supported theme hook under Insert At. No arbitrary execution.<br><code>echo "Hello";</code></p>
			<p data-help-lang="js" hidden>Use up to 20 DOM actions, one per line. Single and double quotes, const selector bindings and trailing // comments are supported. No let or var.<br>
				<?php esc_html_e( 'Use querySelector for one class or ID, or getElementById for an ID without #. Change textContent on plain text elements, add, remove or toggle a class, or log a message.', 'sniptidy' ); ?><br>
				<?php esc_html_e( 'Style options include color and backgroundColor (#RRGGBB), fontSize (1–200px), fontWeight (100–900 in steps of 100) and textAlign (left, right, center, start or end).', 'sniptidy' ); ?><br>
				<code>document.querySelector(".intro").textContent = "Hello";</code><br>
				<code>document.querySelector(".intro").style.fontSize = "18px";</code><br>
				<code>document.getElementById("hero").classList.add("highlight");</code><br>
				<code>console.log("Ready");</code><br>
				<code>const intro = document.querySelector(".intro");<br>intro.addEventListener("click", () =&gt; intro.classList.toggle("highlight"));<br>setTimeout(() =&gt; intro.style.color = "#075e54", 500);</code><br>
				Theme hooks require theme support. DOM actions make no network requests and cannot load jQuery or other scripts. HTML and CSS snippets can still load images, fonts and embeds from the HTTPS addresses you enter.
			</p>
			<p data-help-lang="text" hidden>Literal text · <code>Hello world</code></p>
			<p data-help-lang="xml" hidden>Draft only · <code>&lt;note&gt;Hello&lt;/note&gt;</code></p>
			<p data-help-lang="html" hidden>Tags · <?php echo esc_html( implode( ', ', array_keys( Runtime::allowed_html() ) ) ); ?><br>Attributes · src, srcset, alt, width, height, target, rel, tabindex, hidden, loading, role, id, class, title, lang, dir, data-*, aria-*, safe style, a[href], time[datetime]. WordPress may filter inline styles. Image sources may be local paths or HTTPS URLs. Comments allowed. Forms, input fields, submit buttons, autoplay and custom iframe permissions are not supported.<br><code>&lt;div id="intro" style="color:red"&gt;Hello&lt;/div&gt;</code></p>
			<p data-help-lang="css" data-css-extra="<?php echo esc_attr( Runtime::EXTRA ); ?>" hidden>CSS · @supports, @keyframes, @font-face, @container, @layer, @media, comments, variables, var(), clamp(), calc(). Use url() with HTTPS raster images or /wp-content/ paths, and HTTPS fonts in @font-face. Background shorthand accepts a single image followed by limited positioning and repeat options. No imports or escapes.<br>color background background-color border-color font-family font-size font-weight font-style text-align text-decoration line-height border-radius padding margin <?php foreach(explode(' ',Runtime::EXTRA) as $property) echo '<span style="white-space:nowrap">'.esc_html($property).'</span> '; ?><br><code>.card { display:flex; gap:12px; }</code></p>
			</details>
				<section class="st-card st-versions">
					<div class="st-history-head">
						<h2><span class="dashicons dashicons-backup" aria-hidden="true"></span> <?php esc_html_e( 'Version History', 'sniptidy' ); ?></h2>
						<button type="button" class="button" id="st-compare" title="Compare two revisions"><?php esc_html_e( 'Compare', 'sniptidy' ); ?></button>
					</div>
					<?php
					$incident = $id ? $wpdb->get_row(
						$wpdb->prepare(
							"SELECT e.event_type, e.result_code, e.created_gmt, r.revision_no
							FROM %i e INNER JOIN %i r ON r.id=e.revision_id AND r.snippet_id=e.snippet_id
							WHERE e.snippet_id=%d AND e.event_type IN ('rollback','auto_pause')
							ORDER BY e.created_gmt DESC, e.id DESC LIMIT 1",
							$wpdb->prefix . 'sniptidy_events',
							$wpdb->prefix . 'sniptidy_revisions',
							$id
						)
					) : null;
					if ( $incident ) :
						$reason = match ( $incident->result_code ) {
							'invalid_source'   => __( 'The code failed validation.', 'sniptidy' ),
							'invalid_settings' => __( 'The placement settings failed validation.', 'sniptidy' ),
							default            => __( 'An error occurred while preparing output.', 'sniptidy' ),
						};
						?>
						<div class="notice notice-warning inline">
							<p><strong><?php
							/* translators: 1: local event date and time, 2: failed revision number. */
							printf( esc_html__( 'Last automatic recovery · %1$s · v%2$d', 'sniptidy' ), esc_html( get_date_from_gmt( $incident->created_gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ), (int) $incident->revision_no );
							?></strong><br>
							<?php
							echo esc_html( $reason ) . ' ';
							echo 'rollback' === $incident->event_type
								? esc_html__( 'SnipTidy restored the previous live version and kept your draft.', 'sniptidy' )
								: esc_html__( 'SnipTidy paused this snippet and kept your draft.', 'sniptidy' );
							?></p>
						</div>
					<?php endif; ?>
					<details open>
					<summary><?php esc_html_e( 'Versions', 'sniptidy' ); ?></summary>
					<div id="sniptidy-history" data-limit="<?php echo (int) $history_limit; ?>">
					<?php foreach ( $revs as $rev ) : ?>
						<div class="st-history-row"><span>v<?php echo (int)$rev->revision_no; ?> · <?php echo esc_html( get_the_author_meta('display_name',$rev->author_id) . ' · ' . get_date_from_gmt($rev->created_gmt, get_option('date_format').' '.get_option('time_format')) ); ?>
						<small><?php echo esc_html( self::change_label( json_decode($rev->settings_json,true)['_changes'] ?? (1 === (int)$rev->revision_no ? 'Created' : implode(' + ',array_filter(array($rev->code_changed?'Code':'',$rev->rules_changed?'Earlier settings edit':'')))) ) ); ?></small></span>
						<button type="button" class="button" title="<?php esc_attr_e( 'Restore this version as a draft', 'sniptidy' ); ?>" data-number="<?php echo (int)$rev->revision_no; ?>" data-rev="<?php echo (int)$rev->id; ?>"><?php esc_html_e( 'Restore', 'sniptidy' ); ?></button></div>
					<?php endforeach; ?>
					</div>
					<?php if (($item['revision_no'] ?? 0)>$history_limit && $history_limit<500) : ?>
					<a class="button" href="<?php echo esc_url(add_query_arg(array('id'=>$id,'history_limit'=>$history_limit+20),$url).'#sniptidy-history'); ?>">Load More</a>
					<?php endif; ?>
				</details>
				</section>
			</section>
			<aside>
				<div class="st-card" id="st-lifecycle"><?php if ( $id ) { self::actions( $item ); } else { echo '<strong data-status="draft">' . esc_html__( 'Live Output', 'sniptidy' ) . '</strong>'; Controls::disabled_switch( 0, __( 'Save a draft first. Saving does not publish it.', 'sniptidy' ) ); } ?></div>
				<p id="st-mixed-media" role="status" class="st-unpublished" hidden>HTTP media may be blocked on HTTPS pages. Use HTTPS.</p>
				<div class="st-info" id="st-offline-help" hidden><?php esc_html_e( 'Draft only. Live output, preview and placement are unavailable for XML. Earlier published revisions stay unchanged.', 'sniptidy' ); ?></div>
				<?php Placement::fields( $item ); ?>
				<div class="st-info" id="st-publication-help"><?php esc_html_e( 'Save keeps the live revision unchanged. Publish a saved revision separately.', 'sniptidy' ); ?></div>
				<section class="st-card"><h2><?php esc_html_e( 'Recent Snippets', 'sniptidy' ); ?></h2><ul id="sniptidy-recent">
				<?php self::recent(); ?>
				</ul></section>
			</aside>
		</form></div>
		<?php
	}
}
