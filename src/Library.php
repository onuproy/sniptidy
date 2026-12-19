<?php
/** Snippet library. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

final class Library {
	private static function timestamp( ?string $gmt ): string {
		return $gmt ? get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '—';
	}

	public static function render(): void {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) ) {
			return;
		}

		$languages = array(
			'css'  => 'CSS',
			'php'  => 'PHP',
			'js'   => 'JavaScript',
			'html' => 'HTML',
			'xml'  => 'XML',
			'text' => __( 'Plain text', 'sniptidy' ),
		);
		// Read-only filters. No state changes.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$lang   = isset( $_GET['language'] ) && is_string( $_GET['language'] ) ? sanitize_key( wp_unslash( $_GET['language'] ) ) : '';
		$lang   = isset( $languages[ $lang ] ) ? $lang : '';
		$page   = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$limit  = 20;
		$items  = $wpdb->prefix . 'sniptidy_snippets';
		$revs   = $wpdb->prefix . 'sniptidy_revisions';
		$stats  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total, COUNT(CASE WHEN status = 'draft' THEN 1 END) AS drafts,
				COUNT(CASE WHEN status = 'active' THEN 1 END) AS active FROM %i",
				$items
			)
		);

		$from = ' FROM %i s LEFT JOIN %i r ON r.id = s.draft_id AND r.snippet_id = s.id WHERE 1=1';
		$args = array( $items, $revs );
		if ( '' !== $search ) {
			$from  .= ' AND s.title LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		if ( '' !== $lang ) {
			$from  .= ' AND r.language = %s';
			$args[] = $lang;
		}
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $from, $args ) );
		$pages = max( 1, (int) ceil( (int) $count / $limit ) );
		$page  = min( $pages, $page );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id, s.title, s.creator_id, s.created_gmt, s.editor_id, s.edited_gmt, r.language,
				(SELECT COUNT(*) FROM %i v WHERE v.snippet_id = s.id) AS revisions'
				. $from . ' ORDER BY s.updated_gmt DESC, s.id DESC LIMIT %d OFFSET %d',
				array_merge( array( $revs ), $args, array( $limit, ( $page - 1 ) * $limit ) )
			)
		);
		if ( ! $stats || null === $count || $wpdb->last_error ) {
			echo '<p role="alert">' . esc_html__( 'Could not load the snippet library.', 'sniptidy' ) . '</p>';
			return;
		}

		$names = array();
		$ids   = array_unique( array_filter( array_merge( wp_list_pluck( $rows, 'creator_id' ), wp_list_pluck( $rows, 'editor_id' ) ) ) );
		if ( $ids ) {
			foreach ( get_users( array( 'include' => $ids, 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
				$names[ $user->ID ] = $user->display_name;
			}
		}
		$deleted = __( 'Deleted user', 'sniptidy' );
		$url     = admin_url( 'admin.php?page=sniptidy' );
		?>
		<div class="st-stats">
			<?php foreach ( array( 'total' => __( 'All snippets', 'sniptidy' ), 'drafts' => __( 'Drafts', 'sniptidy' ), 'active' => __( 'Active', 'sniptidy' ) ) as $key => $label ) : ?>
				<div><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( number_format_i18n( (int) $stats->$key ) ); ?></strong></div>
			<?php endforeach; ?>
		</div>
		<form class="st-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="sniptidy">
			<input type="search" name="s" aria-label="<?php esc_attr_e( 'Search titles', 'sniptidy' ); ?>" placeholder="<?php esc_attr_e( 'Search titles', 'sniptidy' ); ?>" value="<?php echo esc_attr( $search ); ?>">
			<select name="language" aria-label="<?php esc_attr_e( 'Language', 'sniptidy' ); ?>">
				<option value=""><?php esc_html_e( 'All languages', 'sniptidy' ); ?></option>
				<?php foreach ( $languages as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $lang, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button" type="submit"><?php esc_html_e( 'Filter', 'sniptidy' ); ?></button>
			<?php if ( '' !== $search || $lang ) : ?>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Reset', 'sniptidy' ); ?></a>
			<?php endif; ?>
		</form>
		<?php if ( ! $rows ) : ?>
			<div class="st-empty"><?php echo esc_html( (int) $stats->total ? __( 'No matching snippets. Try another title or language.', 'sniptidy' ) : __( 'Create your first draft to start your library.', 'sniptidy' ) ); ?></div>
			<?php return; ?>
		<?php endif; ?>
		<div class="st-scroll">
			<table class="st-table">
				<thead><tr>
					<?php foreach ( array( __( 'Title', 'sniptidy' ), __( 'Language', 'sniptidy' ), __( 'Created by', 'sniptidy' ), __( 'Last edited by', 'sniptidy' ), __( 'Revisions', 'sniptidy' ) ) as $label ) : ?>
						<th scope="col"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $item ) : ?>
					<tr>
						<th scope="row"><a href="<?php echo esc_url( add_query_arg( 'id', $item->id, $url ) ); ?>"><?php echo esc_html( '' !== $item->title ? $item->title : __( 'Untitled', 'sniptidy' ) ); ?></a></th>
						<td><span class="st-lang"><?php echo esc_html( $languages[ $item->language ] ?? '—' ); ?></span></td>
						<td><?php echo esc_html( $names[ $item->creator_id ] ?? $deleted ); ?><div class="st-muted"><?php echo esc_html( self::timestamp( $item->created_gmt ) ); ?></div></td>
						<td>
							<?php if ( $item->edited_gmt ) : ?>
								<?php echo esc_html( $names[ $item->editor_id ] ?? $deleted ); ?><div class="st-muted"><?php echo esc_html( self::timestamp( $item->edited_gmt ) ); ?></div>
							<?php else : ?>
								<span class="st-muted"><?php esc_html_e( 'Not edited yet', 'sniptidy' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( number_format_i18n( (int) $item->revisions ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		if ( $pages > 1 ) {
			$base = add_query_arg( array( 's' => rawurlencode( $search ), 'language' => $lang, 'paged' => 'STPAGE' ), $url );
			echo '<nav class="st-pagination" aria-label="' . esc_attr__( 'Library pages', 'sniptidy' ) . '">';
			echo wp_kses_post( paginate_links( array( 'base' => str_replace( 'paged=STPAGE', 'paged=%#%', $base ), 'current' => $page, 'total' => $pages ) ) );
			echo '</nav>';
		}
	}
}
