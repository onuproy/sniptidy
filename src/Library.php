<?php
/** Snippet library. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen filters (page, id, status, sort, folder, tag). Every value is allow-listed or cast to int; nothing is saved.

final class Library {
	private static function timestamp( ?string $gmt ): void {
		if ( ! $gmt ) { echo '—'; return; }
		$iso = str_replace( ' ', 'T', $gmt ) . 'Z';
		echo '<time class="st-local-time" datetime="' . esc_attr( $iso ) . '">' . esc_html( $gmt . ' UTC' ) . '</time>';
	}

	public static function render(): void {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) ) {
			return;
		}

		$languages = array(
			// SnipTidy Lite: CSS, HTML and plain text only. Rows in a removed type show "Unsupported".
			'css'  => 'CSS',
			'html' => 'HTML',
			'text' => __( 'Plain text', 'sniptidy' ),
		);
		// Read-only filters. No state changes.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$lang   = isset( $_GET['language'] ) && is_string( $_GET['language'] ) ? sanitize_key( wp_unslash( $_GET['language'] ) ) : '';
		$lang   = isset( $languages[ $lang ] ) ? $lang : '';
		$page   = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$limit = 10;
		$sort = array('recent'=>'COALESCE(s.edited_gmt,s.created_gmt) DESC','title'=>'s.title ASC','id'=>'s.id DESC','created'=>'s.created_gmt DESC','language'=>'r.language ASC','status'=>'s.status ASC','revisions'=>'revisions DESC');
		$order = isset( $_GET['st_order'] ) && is_string( $_GET['st_order'] ) ? sanitize_key( wp_unslash( $_GET['st_order'] ) ) : '';
		$order = isset( $sort[ $order ] ) ? $order : 'recent';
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

		$labels = Organize::filters();
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$folder = $labels['st_folder'] ?? 0;
		$tag = $labels['st_tag'] ?? 0;
		$links = $wpdb->prefix . 'sniptidy_links';
		$terms = $wpdb->prefix . 'sniptidy_terms';
		$totals = $wpdb->get_results( $wpdb->prepare(
			"SELECT s.status, COUNT(*) AS tally FROM %i s LEFT JOIN %i r ON r.id = s.draft_id AND r.snippet_id = s.id
			WHERE (%s = '' OR s.title LIKE %s) AND (%s = '' OR r.language = %s)
			AND (%d = 0 OR EXISTS (SELECT 1 FROM %i f JOIN %i ft ON ft.id=f.term_id WHERE f.snippet_id=s.id AND ft.id=%d AND ft.kind='folder'))
			AND (%d = 0 OR EXISTS (SELECT 1 FROM %i t JOIN %i tt ON tt.id=t.term_id WHERE t.snippet_id=s.id AND tt.id=%d AND tt.kind='tag')) GROUP BY s.status",
			$items, $revs, $search, $like, $lang, $lang,
			$folder, $links, $terms, $folder, $tag, $links, $terms, $tag
		) );
		if ( $wpdb->last_error ) {
			echo '<p role="alert">' . esc_html__( 'Could not load the snippet library.', 'sniptidy' ) . '</p>';
			return;
		}
		$counts = array_fill_keys( array_keys( $tabs ), 0 );
		foreach ( $totals as $total ) {
			$counts[ $total->status ] = (int) $total->tally;
		}
		$counts['all'] = $counts['draft'] + $counts['active'] + $counts['inactive'];
		$count = $counts[ $status ];
		$pages = max( 1, (int) ceil( (int) $count / $limit ) );
		$page  = min( $pages, $page );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id, s.title, s.status, s.lock_version, s.draft_id, s.active_id, s.creator_id, s.created_gmt, s.updated_gmt, s.editor_id, s.edited_gmt, r.source, r.language, r.revision_no, r.settings_json, (r.source NOT REGEXP \'[^[:space:]]\') AS blank_source,
				NOT EXISTS (SELECT 1 FROM %i l WHERE l.id=s.active_id AND l.snippet_id=s.id AND l.language=r.language AND CAST(l.source AS BINARY)=CAST(r.source AS BINARY) ) AS has_changes,
				(SELECT live.settings_json FROM %i live WHERE live.id=s.active_id AND live.snippet_id=s.id) AS live_settings,
				(SELECT COUNT(*) FROM %i v WHERE v.snippet_id = s.id) AS revisions'
				. " FROM %i s LEFT JOIN %i r ON r.id = s.draft_id AND r.snippet_id = s.id
			WHERE (%s = '' OR s.title LIKE %s) AND (%s = '' OR r.language = %s)
			AND (%d = 0 OR EXISTS (SELECT 1 FROM %i f JOIN %i ft ON ft.id=f.term_id WHERE f.snippet_id=s.id AND ft.id=%d AND ft.kind='folder'))
			AND (%d = 0 OR EXISTS (SELECT 1 FROM %i t JOIN %i tt ON tt.id=t.term_id WHERE t.snippet_id=s.id AND tt.id=%d AND tt.kind='tag'))
				AND ((%s = 'all' AND s.status IN ('draft','active','inactive')) OR s.status = %s)
				ORDER BY CASE WHEN %s='recent' THEN COALESCE(s.edited_gmt,s.created_gmt) END DESC,
				CASE WHEN %s='title' THEN s.title END ASC,
				CASE WHEN %s='created' THEN s.created_gmt END DESC,
				CASE WHEN %s='language' THEN r.language END ASC,
				CASE WHEN %s='status' THEN s.status END ASC,
				CASE WHEN %s='revisions' THEN revisions END DESC, s.id DESC LIMIT %d OFFSET %d",
				$revs, $revs, $revs, $items, $revs, $search, $like, $lang, $lang,
			$folder, $links, $terms, $folder, $tag, $links, $terms, $tag,
				$status, $status, $order, $order, $order, $order, $order, $order, $limit, ( $page - 1 ) * $limit
			
			)
		);
		if ( $wpdb->last_error ) {
			echo '<p role="alert">' . esc_html__( 'Could not load the snippet library.', 'sniptidy' ) . '</p>';
			return;
		}

		Organize::prepare( $rows ?: array() ); $names = array();
		$ids   = array_unique( array_filter( array_merge( wp_list_pluck( $rows, 'creator_id' ), wp_list_pluck( $rows, 'editor_id' ) ) ) );
		if ( $ids ) {
			foreach ( get_users( array( 'include' => $ids, 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
				$names[ $user->ID ] = $user->display_name;
			}
		}
		$cards = $counts;
		if ( $search || $lang || $labels ) {
			$cards = array_fill_keys(array_keys($tabs),0);
			foreach ( $wpdb->get_results($wpdb->prepare('SELECT status, COUNT(*) AS n FROM %i GROUP BY status',$items)) ?: array() as $total ) { $cards[$total->status]=(int)$total->n; }
			$cards['all']=$cards['draft']+$cards['active']+$cards['inactive'];
		}
		$deleted = __( 'Deleted user', 'sniptidy' );
		$url     = admin_url( 'admin.php?page=sniptidy' );
		$filters = $labels + array( 'st_order'=>$order, 's' => rawurlencode( $search ), 'language' => $lang );
		?>
		<?php if ($search || $lang || $labels) : ?>
			<p class="st-muted"><?php echo esc_html(sprintf(
			/* translators: 1: Filtered count. 2: Total count. */
			__('Matching snippets: %1$d of %2$d', 'sniptidy'),$counts[$status],$cards[$status])); ?></p>
		<?php endif; ?>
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
			<select name="st_order" aria-label="Sort by">
			<?php foreach(array('recent'=>'Last edited first','title'=>'Title A–Z','id'=>'Highest ID','created'=>'Newest first','language'=>'Language','status'=>'Status','revisions'=>'Most revisions') as $key=>$text) : ?>
				<option value="<?php echo esc_attr($key); ?>" <?php selected($key,$order); ?>><?php echo esc_html($text); ?></option>
			<?php endforeach; ?></select>
			<?php Organize::toolbar(); ?><button class="button" type="submit"><?php esc_html_e( 'Filter', 'sniptidy' ); ?></button>
			<?php if ( '' !== $search || $lang || $labels ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'status', $status, $url ) ); ?>"><?php esc_html_e( 'Reset', 'sniptidy' ); ?></a>
			<?php endif; ?>
		</form>
		<?php if ( ! $rows ) : ?>
			<div class="st-empty"><?php echo esc_html( ( $totals || $labels || $search || $lang || 'all' !== $status ) ? __( 'No matching snippets in this view.', 'sniptidy' ) : __( 'Create your first draft to start your library.', 'sniptidy' ) ); ?></div>
			<?php return; ?>
		<?php endif; ?>
		<div class="st-bulk">
			<label><input type="checkbox" data-all-rows> Select Page</label>
			<?php if ( 'trash' === $status ) : ?>
				<button class="button" type="button" data-bulk="restore">Restore</button>
				<button class="button" type="button" data-bulk="delete">Delete permanently</button>
				<button class="button" type="button" data-bulk="empty">Empty Trash</button>
			<?php else : ?>
				<?php if ( in_array($status,array('all','active'),true) ) : ?><button class="button" type="button" data-bulk="pause">Turn Off</button><?php endif; ?>
				<?php if ('archived' === $status) : ?><button class="button" type="button" data-bulk="restore">Unarchive</button><?php endif; ?>
				<?php if ( 'archived' !== $status ) : ?><button class="button" type="button" data-bulk="archive">Archive</button><?php endif; ?>
				<button class="button" type="button" data-bulk="trash">Trash</button>
			<?php endif; ?>
		</div>
		<div class="st-scroll">
			<table class="st-table">
				<thead><tr>
					<?php foreach ( array( __( 'ID', 'sniptidy' ), __( 'Title', 'sniptidy' ), __( 'Language', 'sniptidy' ), __( 'Placement', 'sniptidy' ), __( 'Status', 'sniptidy' ), __( 'Created By', 'sniptidy' ), __( 'Last Edited By', 'sniptidy' ), __( 'Revisions', 'sniptidy' ), __( 'Actions', 'sniptidy' ) ) as $label ) : ?>
						<th scope="col"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $item ) : ?>
					<?php $rules = Placement::parse(json_decode($item->settings_json ?? '{}',true) ?: array(),$item->language); ?>
					<?php if ($item->live_settings) {
						$liveRules = json_decode($item->live_settings,true) ?: array();
						$draftRules = json_decode($item->settings_json,true) ?: array();
						unset($liveRules['_changes'],$draftRules['_changes']);
						$item->has_changes = $item->has_changes || $liveRules != $draftRules;
					}
					$validation = !$item->blank_source && $item->has_changes && !in_array($item->status,array('archived','trash'),true) ? Runtime::validate($item->language,$item->source) : true; ?>
					<tr data-warnings="<?php echo esc_attr($rules ? implode(' ',Placement::warnings($rules)) : ''); ?>" data-draft="<?php echo (int) $item->revision_no; ?>" data-snippet="<?php echo (int) $item->id; ?>" data-state="<?php echo esc_attr( $item->status ); ?>">
						<td class="st-snippet-id"><input type="checkbox" data-pick data-version="<?php echo (int) $item->lock_version; ?>" aria-label="<?php echo esc_attr( $item->title ); ?>"> #<?php echo (int) $item->id; ?></td>
						<th scope="row">
							<?php $locked = in_array( $item->status, array( 'archived', 'trash' ), true ); ?>
							<a class="st-open-snippet" href="<?php echo esc_url( add_query_arg( 'id', $item->id, $url ) ); ?>">
								<span><?php echo esc_html( '' !== $item->title ? $item->title : __( 'Untitled', 'sniptidy' ) ); ?></span>
								<span class="st-edit-label" aria-hidden="true">
									<span class="dashicons <?php echo $locked ? 'dashicons-visibility' : 'dashicons-edit'; ?>" aria-hidden="true"></span>
									<?php echo $locked ? esc_html__( 'View', 'sniptidy' ) : esc_html__( 'Edit', 'sniptidy' ); ?>
								</span>
							</a><?php if ( ! $locked ) { Organize::row( (int) $item->id ); Transfer::buttons( (int) $item->id ); } ?>
						</th>
						<td><span class="st-lang" data-language="<?php echo esc_attr( $item->language ); ?>" title="<?php echo esc_attr( $languages[ $item->language ] ?? '—' ); ?>"><?php echo esc_html( isset( $languages[ $item->language ] ) ? $languages[$item->language] : __( 'Unsupported', 'sniptidy' ) ); ?></span></td>
						<td data-label="Placement"><?php $where = json_decode($item->settings_json ?? '{}',true)['position'] ?? '';
						echo esc_html( ! isset( $languages[ $item->language ] ) ? __( 'Not shown', 'sniptidy' ) : ('head' === $where ? __( 'Site Head', 'sniptidy' ) : ucwords(str_replace('_',' ',$where))) );
						if ( 'shortcode' === $where ) : ?><button type="button" class="button" data-copy-embed="<?php echo (int)$item->id; ?>">Copy Shortcode</button><?php endif; ?>
							<?php if ($rules && isset( $languages[ $item->language ] )) : ?><div class="st-muted"><?php echo esc_html(ucfirst($rules['device']).' screens · '.(array('all'=>'Everyone','logged_in'=>'Logged In','guest'=>'Guests Only')[$rules['audience']] ?? '')); ?></div><?php endif; ?></td>
						<td data-label="Status">
							<span class="st-status st-status-<?php echo esc_attr( $item->status ); ?>"><?php echo esc_html( $tabs[ $item->status ] ); ?></span>
							<?php if ( 'active' === $item->status && Runtime::emergency() ) : // SnipTidy beta.1 (L-4). ?>
								<br><span class="st-status-paused"><?php esc_html_e( 'Paused by Emergency Stop', 'sniptidy' ); ?></span>
							<?php endif; ?>
							<?php if ( 'inactive' === $item->status && ! $item->blank_source ) : ?><small class="st-unpublished">Unpublished draft v<?php echo (int) $item->revision_no; ?></small><?php endif; ?>
							<?php if ('active'===$item->status && !empty($liveRules['start_at']) && $liveRules['start_at']>current_time('Y-m-d\TH:i')) : ?><div class="st-muted">Scheduled · <?php echo esc_html(str_replace('T',' ',$liveRules['start_at']).' '.wp_timezone_string()); ?></div><?php endif; ?>
							<?php if ( 'active' === $item->status && (bool) $item->has_changes ) : ?>
								<div class="st-unpublished"><?php echo esc_html( $item->blank_source ? __( 'Publishing removes live output', 'sniptidy' ) : __( 'Unpublished changes', 'sniptidy' ) ); ?></div>
							<?php endif; ?>
						</td>
						<td data-label="Created by"><?php echo esc_html( $names[ $item->creator_id ] ?? $deleted ); ?><div class="st-muted"><?php self::timestamp( $item->created_gmt ); ?></div></td>
						<td data-label="Last edited by">
							<?php if ( $item->edited_gmt ) : ?>
								<?php echo esc_html( $names[ $item->editor_id ] ?? $deleted ); ?><div class="st-muted"><?php self::timestamp( $item->edited_gmt ); ?></div>
							<?php else : ?>
								<?php echo esc_html( $names[ $item->creator_id ] ?? $deleted ); ?><div class="st-muted"><?php self::timestamp( $item->created_gmt ); ?></div>
							<?php endif; ?>
							<?php if ( 'trash' === $item->status ) : ?>
								<div class="st-muted st-trashed-at"><?php esc_html_e( 'Trashed', 'sniptidy' ); ?> · <?php self::timestamp( $item->updated_gmt ); ?></div>
							<?php endif; ?>
						</td>
						<td data-label="Revisions"><?php echo esc_html( number_format_i18n( (int) $item->revisions ) ); ?></td>
						<td class="st-actions"><div class="st-row-actions"><?php Controls::buttons( (int) $item->id, (int) $item->lock_version, $item->status, $item->language, (bool) $item->has_changes, (bool) $item->blank_source, false, is_wp_error($validation) ? $validation->get_error_message() : "" ); ?></div></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		if ( $pages > 1 ) {
			$base = add_query_arg( $filters + array( 'status' => $status, 'paged' => 'STPAGE' ), $url );
			echo '<nav class="st-pagination" aria-label="' . esc_attr__( 'Library pages', 'sniptidy' ) . '">';
			echo wp_kses_post( paginate_links( array( 'base' => str_replace( 'paged=STPAGE', 'paged=%#%', $base ), 'current' => $page, 'total' => $pages,
				'prev_text' => '<span aria-hidden="true" class="st-arrow"></span><span>' . esc_html__( 'Previous', 'sniptidy' ) . '</span>',
				'next_text' => '<span>' . esc_html__( 'Next', 'sniptidy' ) . '</span><span aria-hidden="true" class="st-arrow"></span>',
			) ) );
			echo '</nav>';
		}
	}
}

