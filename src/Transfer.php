<?php
/** Portable single-draft transfers. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class Transfer {
	private const LIMIT = 2097152;

	public static function register(): void {
		add_action( 'admin_post_sniptidy_transfer', array( self::class, 'handle' ) );
	}

	private static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'edit_plugins' );
	}

	private static function fields( int $id ): void {
		wp_nonce_field( 'sniptidy_transfer_' . $id, '_st_transfer_' . $id, false );
		echo '<input type="hidden" name="action" value="sniptidy_transfer"><input type="hidden" name="snippet" value="' . (int) $id . '">';
	}

	public static function toolbar(): void {
		?>
		<?php // SnipTidy beta.1 (L-14): the import page is a plain section, not a fold-out. ?>
		<section class="st-transfer">
			<h2><?php esc_html_e( 'Import JSON', 'sniptidy' ); ?></h2>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::fields( 0 ); ?>
				<p><?php esc_html_e( 'Import one SnipTidy JSON file (up to 2 MiB) as a new draft. It stays off until you publish it. Review the code, page IDs and schedule before publishing.', 'sniptidy' ); ?></p>
				<label><?php esc_html_e( 'Source File', 'sniptidy' ); ?> <input type="file" name="draft" accept=".json,application/json" required></label>
				<button type="submit" class="button button-primary" name="operation" value="import"><?php esc_html_e( 'Import Draft', 'sniptidy' ); ?></button>
			</form>
		</section>
		<?php
	}

	public static function buttons( int $id ): void {
		?>
		<form method="post" class="st-transfer-actions" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php self::fields( $id ); ?>
			<button type="submit" class="button" name="operation" value="duplicate"><?php esc_html_e( 'Duplicate', 'sniptidy' ); ?></button>
			<button type="submit" class="button" name="operation" value="export"><?php esc_html_e( 'Export JSON', 'sniptidy' ); ?></button>
		</form>
		<?php
	}

	// SnipTidy beta.2: each failure has its own code so the Import page can say what went wrong.
	private static function bad( string $code = 'format' ): \WP_Error {
		return new \WP_Error( $code, __( 'Invalid SnipTidy draft file or placement. Check the format, size and destination page ID.', 'sniptidy' ) );
	}

	/** SnipTidy beta.2: plain message for each transfer error code (shown on the Import page). */
	public static function message( string $code ): string {
		$messages = array(
			'file'      => __( 'Choose a SnipTidy JSON file up to 2 MiB.', 'sniptidy' ),
			'json'      => __( 'This file is not valid JSON. Export the snippet again and import the new file.', 'sniptidy' ),
			'format'    => __( 'This is not a SnipTidy export file. It needs format, title, language, source and placement.', 'sniptidy' ),
			'title'     => __( 'The title in the file must be plain text up to 190 characters.', 'sniptidy' ),
			'language'  => __( 'The language in the file is not supported.', 'sniptidy' ),
			'labels'    => __( 'Draft saved. Folder and tags could not be imported.', 'sniptidy' ),
			'labelfile' => __( 'The folder or tags in the file are not valid. Use plain text, up to 10 tags.', 'sniptidy' ),
			'placement' => __( 'The placement rules in the file are not valid.', 'sniptidy' ),
			'page'      => __( 'The page or post chosen in the file does not exist on this site. Edit the file or import it on the original site.', 'sniptidy' ),
			'copy'      => __( 'The snippet could not be duplicated.', 'sniptidy' ),
		);
		return $messages[ $code ] ?? $messages['format'];
	}

	public static function encode( int $id ): string|\WP_Error {
		if ( ! self::allowed() ) { return self::bad(); }
		$row = Storage::get( $id );
		if ( is_wp_error( $row ) || ! $row['placement'] || 'trash' === $row['status'] ) { return self::bad(); }
		$data = array_intersect_key( $row, array_flip( array( 'title', 'language', 'source', 'placement' ) ) );
		$labels = Organize::portable($id);
		if (''!==$labels['folder'] || ''!==$labels['tags']) $data['labels']=$labels;
		$json = wp_json_encode( array( 'format' => 'sniptidy/1' ) + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return $json ?: self::bad();
	}

	public static function create( string $json, bool $copy = false ): array|\WP_Error {
		if ( ! self::allowed() || strlen( $json ) > self::LIMIT ) { return self::bad( 'file' ); }
		$data = json_decode( $json, true, 8 );
		if ( ! is_array( $data ) ) { return self::bad( 'json' ); }
		if ( 5 !== count( array_diff_key($data,array('labels'=>true)) ) || 'sniptidy/1' !== ( $data['format'] ?? null )
			|| ! is_string( $data['source'] ?? null ) || strlen( $data['source'] ) > 262144
			|| str_contains( $data['source'], "\0" ) || ! is_array( $data['placement'] ?? null ) ) {
			return self::bad( 'format' );
		}
		if ( ! is_string( $data['title'] ?? null ) || ! preg_match( '/^.{1,190}$/uD', $data['title'] )
			|| sanitize_text_field( $data['title'] ) !== $data['title'] ) {
			return self::bad( 'title' );
		}
		if ( ! in_array( $data['language'] ?? '', array( 'html','text','php','js','css','xml' ), true ) ) {
			return self::bad( 'language' );
		}
		if (array_key_exists('labels',$data)) {
			$labels=$data['labels'];
			if (!is_array($labels) || count($labels)!==2 || !is_string($labels['folder']??null) || !is_string($labels['tags']??null) || count(explode(',',$labels['tags']))>10) return self::bad( 'labelfile' );
			foreach(array_merge(array($labels['folder']),explode(',',$labels['tags'])) as $label) {
				if (sanitize_text_field(trim($label))!==trim($label) || !preg_match('/^.{0,60}$/uD',trim($label))) return self::bad( 'labelfile' );
			}
		}
		$rules = Placement::parse( $data['placement'], $data['language'] );
		if ( ! $rules || count( $rules ) !== count( $data['placement'] ) ) { return self::bad( 'placement' ); }
		foreach ( $rules as $key => $value ) {
			if ( ( $data['placement'][ $key ] ?? null ) !== $value ) { return self::bad( 'placement' ); }
		}
		if ( 'single' === $rules['target'] ) {
			$page = get_post( $rules['page_id'] );
			if ( ! $page || !in_array($page->post_type,array('post','page'),true) || in_array( $page->post_status, array( 'trash', 'auto-draft' ), true ) || ! current_user_can( 'read_post', $page->ID ) ) { return self::bad( 'page' ); }
		}
		$title = $copy ? wp_html_excerpt( __( 'Copy of', 'sniptidy' ) . ' ' . $data['title'], 190 ) : wp_html_excerpt($data['title'],179).' (imported)';
		$saved = Storage::save( 0, 0, $title, $data['language'], $data['source'], $rules );
		if (!is_wp_error($saved) && isset($labels) && !Organize::save($saved['id'],$labels['folder'],$labels['tags'])) return new \WP_Error('labels','Draft saved but labels could not be imported.');
		return $saved;
	}

	public static function handle(): void {
		if ( ! self::allowed() || 'POST' !== Runtime::method() ) {
			wp_die( esc_html__( 'Permission denied.', 'sniptidy' ), '', 403 );
		}
		$id = absint( $_POST['snippet'] ?? 0 );
		check_admin_referer( 'sniptidy_transfer_' . $id, '_st_transfer_' . $id );
		$op = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$result = self::bad( $id ? 'copy' : 'file' );
		if ( ! $id && 'import' === $op ) {
			// Only the temporary path is read; the file contents are validated by create().
			$file = $_FILES['draft'] ?? array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( UPLOAD_ERR_OK === ( $file['error'] ?? null ) && is_string( $file['tmp_name'] ?? null ) && is_uploaded_file( $file['tmp_name'] ) ) {
				$result = self::create( (string) file_get_contents( $file['tmp_name'], false, null, 0, self::LIMIT + 1 ) );
			}
		} elseif ( $id && in_array( $op, array( 'duplicate', 'export' ), true ) ) {
			$json = self::encode( $id );
			if ( is_string( $json ) && 'export' === $op ) {
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'X-Content-Type-Options: nosniff' );
				header( 'Content-Disposition: attachment; filename="sniptidy-' . $id . '.json"' );
				echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment.
				exit;
			}
			if ( is_string( $json ) ) { $result = self::create( $json, true ); }
		}
		if ( is_wp_error( $result ) ) {
			// SnipTidy beta.2: import errors go back to the Import page with a specific code; duplicate errors to the list.
			$code = sanitize_key( $result->get_error_code() );
			wp_safe_redirect( admin_url( 'admin.php?page=' . ( $id || 'labels' === $code ? 'sniptidy' : 'sniptidy-import' ) . '&st_transfer_error=' . $code ), 303 );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=sniptidy&id=' . $result['id'] ), 303 );
		exit;
	}
}
