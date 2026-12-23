<?php
/** Library organisation. @license GPL-2.0-or-later */
declare(strict_types=1);
namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen filters (page, id, status, sort, folder, tag). Every value is allow-listed or cast to int; nothing is saved.

final class Organize {
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', static function () {
			if ( in_array( $_GET['page'] ?? '', array( 'sniptidy', 'sniptidy-import', 'sniptidy-settings', 'sniptidy-recovery' ), true ) ) {
				wp_enqueue_script( 'sniptidy-organize', plugins_url( 'assets/organize.min.js', dirname( __DIR__ ) . '/sniptidy.php' ), array(), SNIPTIDY_VERSION, true );
			}
		} );
		add_action( 'wp_ajax_sniptidy_organize', static function () {
			$id = absint( wp_unslash( $_POST['snippet_id'] ?? 0 ) );
			check_ajax_referer( 'st_organize_' . $id, 'nonce' );
			// Labels are validated strictly in save(): a label that sanitize_text_field() would change is rejected, not silently altered.
			$folder = isset( $_POST['folder'] ) && is_string( $_POST['folder'] ) ? wp_unslash( $_POST['folder'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$tags = isset( $_POST['tags'] ) && is_string( $_POST['tags'] ) ? wp_unslash( $_POST['tags'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if (is_string($folder) && is_string($tags) && strpbrk($folder.$tags,'<>')!==false) wp_send_json_error('Remove angle brackets from folder and tag names.',422);
			if ( ! is_string( $folder ) || ! is_string( $tags ) || ! self::save( $id, $folder, $tags ) ) {
				wp_send_json_error( __( 'Could not save. Check permissions, status and labels (10 tags, 60 characters each).', 'sniptidy' ), 422 );
			}
			wp_send_json_success();
		} );
	}

	public static function save( int $id, string $folder, string $tags ): bool {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) || $id < 1 || strlen( $tags ) > 3000 ) {
			return false;
		}
		$list = array_filter( array_map( 'trim', explode( ',', $tags ) ), 'strlen' );
		if ( count( $list ) > 10 ) { return false; }
		$p = $wpdb->prefix . 'sniptidy_';
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return false; }
		$done = false;
		try {
			$status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id=%d FOR UPDATE', $p . 'snippets', $id ) );
			if ( ! in_array( $status, array( 'active', 'inactive', 'draft' ), true ) || false === $wpdb->delete( $p . 'links', array( 'snippet_id' => $id ) ) ) {
				return false;
			}
			$seen = array();
			foreach ( array( 'folder' => array( trim( $folder ) ), 'tag' => $list ) as $kind => $labels ) {
				foreach ( $labels as $label ) {
					if ( '' === $label ) { continue; }
					if ( ! preg_match( '/^.{1,60}$/uD', $label ) || sanitize_text_field( $label ) !== $label ) { return false; }
					$term = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE kind=%s AND label=%s ORDER BY id LIMIT 1 FOR UPDATE', $p . 'terms', $kind, $label ) );
					if ( $wpdb->last_error ) { return false; }
					if ( ! $term ) {
						if ( ! $wpdb->insert( $p . 'terms', compact( 'kind', 'label' ) ) ) { return false; }
						$term = $wpdb->insert_id;
					}
					if ( isset( $seen[ $term ] ) ) { continue; }
					$seen[ $term ] = true;
					if ( ! $wpdb->insert( $p . 'links', array( 'snippet_id' => $id, 'term_id' => $term ) ) ) { return false; }
				}
			}
			$done = false !== $wpdb->query( 'COMMIT' );
			return $done;
		} finally {
			if ( ! $done ) { $wpdb->query( 'ROLLBACK' ); }
		}
	}

	private static array $terms = array();

	public static function prepare( array $rows ): void {
		global $wpdb;
		self::$terms = array();
		$ids = wp_list_pluck( $rows, 'id' );
		if ( ! $ids ) { return; }
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// $marks is only a list of %d placeholders, one per ID.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$data = $wpdb->get_results( $wpdb->prepare(
			"SELECT l.snippet_id,t.kind,t.label FROM %i l JOIN %i t ON t.id=l.term_id WHERE l.snippet_id IN ($marks) ORDER BY t.label",
			array_merge( array( $wpdb->prefix . 'sniptidy_links', $wpdb->prefix . 'sniptidy_terms' ), $ids )
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		foreach ( $data ?: array() as $item ) {
			self::$terms[ $item->snippet_id ][ $item->kind ][] = $item->label;
		}
	}

	public static function filters(): array {
		$result = array();
		foreach ( array( 'st_folder', 'st_tag' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) && absint( $_GET[ $key ] ) ) {
				$result[ $key ] = absint( $_GET[ $key ] );
			}
		}
		return $result;
	}

	public static function toolbar(): void {
		global $wpdb;
		$terms = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT t.id,t.kind,t.label FROM %i t JOIN %i l ON l.term_id=t.id ORDER BY t.label', $wpdb->prefix . 'sniptidy_terms', $wpdb->prefix . 'sniptidy_links' ) );
		$filters = self::filters();
		foreach ( array( 'folder' => __( 'All Folders', 'sniptidy' ), 'tag' => __( 'All Tags', 'sniptidy' ) ) as $kind => $label ) {
			$key = 'st_' . $kind;
			echo '<select name="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '"><option value="">' . esc_html( $label ) . '</option>';
			foreach ( $terms ?: array() as $term ) {
				if ( $kind === $term->kind ) {
					echo '<option value="' . (int) $term->id . '" ' . selected( $filters[ $key ] ?? 0, $term->id, false ) . '>' . esc_html( $term->label ) . '</option>';
				}
			}
			echo '</select>';
		}
	}

	public static function portable(int $id): array {
		self::prepare(array((object)array('id'=>$id)));
		return array('folder'=>self::$terms[$id]['folder'][0] ?? '', 'tags'=>implode(', ',self::$terms[$id]['tag'] ?? array()));
	}

	public static function row( int $id ): void {
		$folder = self::$terms[ $id ]['folder'][0] ?? '';
		$tags = implode( ', ', self::$terms[ $id ]['tag'] ?? array() );
		?>
		<details><summary><?php echo esc_html( implode( ' · ', array_filter( array( $folder!==''?'Folder: '.$folder:'', $tags!==''?'Tags: '.$tags:'' ), 'strlen' ) ) ?: __( 'Organize', 'sniptidy' ) ); ?></summary>
		<form class="st-organize" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
			<input type="hidden" name="action" value="sniptidy_organize">
			<input type="hidden" name="snippet_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'st_organize_' . $id, 'nonce', false ); ?>
			<label><?php esc_html_e( 'Folder', 'sniptidy' ); ?><input type="text" name="folder" maxlength="60" value="<?php echo esc_attr( $folder ); ?>"></label>
			<label><?php esc_html_e( 'Tags (comma separated)', 'sniptidy' ); ?><input type="text" name="tags" value="<?php echo esc_attr( $tags ); ?>"></label>
			<button type="submit" class="button"><?php esc_html_e( 'Save Labels', 'sniptidy' ); ?></button>
			<span role="status"></span>
		</form></details>
		<?php
	}
}

