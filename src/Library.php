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
		$tabs = array(
			'all'      => __( 'All', 'sniptidy' ),
			'draft'    => __( 'Draft', 'sniptidy' ),
			'active'   => __( 'Active', 'sniptidy' ),
			'inactive' => __( 'Inactive', 'sniptidy' ),
			'archived' => __( 'Archived', 'sniptidy' ),
			'trash'    => __( 'Trash', 'sniptidy' ),
		);
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$status = isset( $tabs[ $status ] ) ? $status : 'all';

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
		$totals = $wpdb->get_results( $wpdb->prepare( 'SELECT s.status, COUNT(*) AS tally' . $from . ' GROUP BY s.status', $args ) );
		if ( $wpdb->last_error ) {
			echo '<p role="alert">' . esc_html__( 'Could not load the snippet library.', 'sniptidy' ) . '</p>';
			return;
		}
		$counts = array_fill_keys( array_keys( $tabs ), 0 );
		foreach ( $totals as $total ) {
			$counts[ $total->status ] = (int) $total->tally;
		}
		$counts['all'] = $counts['draft'] + $counts['active'] + $counts['inactive'];
		if ( 'all' === $status ) {
			$from .= " AND s.status IN ('draft', 'active', 'inactive')";
		} else {
			$from  .= ' AND s.status = %s';
			$args[] = $status;
		}
		$count = $counts[ $status ];
		$pages = max( 1, (int) ceil( (int) $count / $limit ) );
		$page  = min( $pages, $page );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id, s.title, s.status, s.lock_version, s.draft_id, s.active_id, s.creator_id, s.created_gmt, s.editor_id, s.edited_gmt, r.language,
				(SELECT COUNT(*) FROM %i v WHERE v.snippet_id = s.id) AS revisions'
				. $from . ' ORDER BY s.updated_gmt DESC, s.id DESC LIMIT %d OFFSET %d',
				array_merge( array( $revs ), $args, array( $limit, ( $page - 1 ) * $limit ) )
			)
		);
		if ( $wpdb->last_error ) {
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
		$filters = array( 's' => rawurlencode( $search ), 'language' => $lang );
		?>
		<div class="st-stats">
			<?php foreach ( array( 'all' => __( 'All Snippets', 'sniptidy' ), 'draft' => __( 'Drafts', 'sniptidy' ), 'active' => __( 'Active', 'sniptidy' ) ) as $key => $label ) : ?>
				<div><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></strong></div>
			<?php endforeach; ?>
		</div>
		<nav class="st-tabs" aria-label="<?php esc_attr_e( 'Snippet status', 'sniptidy' ); ?>">
			<?php foreach ( $tabs as $key => $label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( $filters + array( 'status' => $key ), $url ) ); ?>" <?php echo $key === $status ? 'class="current" aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?> <span><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
		<form class="st-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="sniptidy">
			<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
			<input type="search" name="s" aria-label="<?php esc_attr_e( 'Search titles', 'sniptidy' ); ?>" placeholder="<?php esc_attr_e( 'Search titles', 'sniptidy' ); ?>" value="<?php echo esc_attr( $search ); ?>">
			<select name="language" aria-label="<?php esc_attr_e( 'Language', 'sniptidy' ); ?>">
				<option value=""><?php esc_html_e( 'All Languages', 'sniptidy' ); ?></option>
				<?php foreach ( $languages as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $lang, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button" type="submit"><?php esc_html_e( 'Filter', 'sniptidy' ); ?></button>
			<?php if ( '' !== $search || $lang ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'status', $status, $url ) ); ?>"><?php esc_html_e( 'Reset', 'sniptidy' ); ?></a>
			<?php endif; ?>
		</form>
		<?php if ( ! $rows ) : ?>
			<div class="st-empty"><?php echo esc_html( ( $totals || $search || $lang || 'all' !== $status ) ? __( 'No matching snippets in this view.', 'sniptidy' ) : __( 'Create your first draft to start your library.', 'sniptidy' ) ); ?></div>
			<?php return; ?>
		<?php endif; ?>
		<div class="st-scroll">
			<table class="st-table">
				<thead><tr>
					<?php foreach ( array( __( 'ID', 'sniptidy' ), __( 'Title', 'sniptidy' ), __( 'Language', 'sniptidy' ), __( 'Status', 'sniptidy' ), __( 'Created By', 'sniptidy' ), __( 'Last Edited By', 'sniptidy' ), __( 'Revisions', 'sniptidy' ), __( 'Actions', 'sniptidy' ) ) as $label ) : ?>
						<th scope="col"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $item ) : ?>
					<tr>
						<td class="st-snippet-id">#<?php echo (int) $item->id; ?></td>
						<th scope="row">
							<?php $locked = in_array( $item->status, array( 'archived', 'trash' ), true ); ?>
							<a class="st-open-snippet" href="<?php echo esc_url( add_query_arg( 'id', $item->id, $url ) ); ?>">
								<span><?php echo esc_html( '' !== $item->title ? $item->title : __( 'Untitled', 'sniptidy' ) ); ?></span>
								<span class="st-edit-label">
									<span class="dashicons <?php echo $locked ? 'dashicons-visibility' : 'dashicons-edit'; ?>" aria-hidden="true"></span>
									<?php echo $locked ? esc_html__( 'View', 'sniptidy' ) : esc_html__( 'Edit', 'sniptidy' ); ?>
								</span>
							</a>
						</th>
						<td><span class="st-lang"><?php echo esc_html( $languages[ $item->language ] ?? '—' ); ?></span></td>
						<td>
							<span class="st-status st-status-<?php echo esc_attr( $item->status ); ?>"><?php echo esc_html( $tabs[ $item->status ] ); ?></span>
							<?php if ( 'active' === $item->status && (int) $item->draft_id !== (int) $item->active_id ) : ?>
								<div class="st-unpublished"><?php esc_html_e( 'Unpublished changes', 'sniptidy' ); ?></div>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $names[ $item->creator_id ] ?? $deleted ); ?><div class="st-muted"><?php echo esc_html( self::timestamp( $item->created_gmt ) ); ?></div></td>
						<td>
							<?php if ( $item->edited_gmt ) : ?>
								<?php echo esc_html( $names[ $item->editor_id ] ?? $deleted ); ?><div class="st-muted"><?php echo esc_html( self::timestamp( $item->edited_gmt ) ); ?></div>
							<?php else : ?>
								<span class="st-muted"><?php esc_html_e( 'Not edited yet', 'sniptidy' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( number_format_i18n( (int) $item->revisions ) ); ?></td>
						<td class="st-actions"><div class="st-row-actions"><?php Controls::buttons( (int) $item->id, (int) $item->lock_version, $item->status, $item->language, (int) $item->draft_id !== (int) $item->active_id ); ?></div></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		if ( $pages > 1 ) {
			$base = add_query_arg( $filters + array( 'status' => $status, 'paged' => 'STPAGE' ), $url );
			echo '<nav class="st-pagination" aria-label="' . esc_attr__( 'Library pages', 'sniptidy' ) . '">';
			echo wp_kses_post( paginate_links( array( 'base' => str_replace( 'paged=STPAGE', 'paged=%#%', $base ), 'current' => $page, 'total' => $pages ) ) );
			echo '</nav>';
		}
	}
}
