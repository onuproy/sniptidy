<?php
/** Revision-specific front-end output rules. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class Placement {
	public static function parse( array $input, string $language ): ?array {
		if ( ! in_array( $language, Runtime::LANGUAGES, true ) ) {
			// SnipTidy Lite: a row saved by an older build in a removed type (PHP, JavaScript, XML) keeps its
			// placement only so the editor can open it. Runtime never outputs it and it cannot be published.
			$mode = 'head' === ( $input['position'] ?? '' ) ? 'css' : 'text';
			return self::parse( $input, $mode ) ?? self::parse( array(), 'text' );
		}
		$css = 'css' === $language;
		$position = $input['position'] ?? ( $css ? 'head' : 'footer' );
		$device = $input['device'] ?? 'all';
		$target = $input['target'] ?? 'all';
		$page = $input['page_id'] ?? 0;
		if ( ! in_array( $position, $css ? array( 'head', 'footer' ) : array( 'body', 'footer', 'get_footer', 'get_sidebar', 'shortcode', 'before_content', 'after_content', 'after_paragraph' ), true )
			|| ! in_array( $device, array( 'all', 'mobile', 'desktop' ), true )
			|| ! in_array( $target, array( 'all', 'front', 'single' ), true ) ) {
			return null;
		}
		if ( 'single' === $target && ! filter_var( $page, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) {
			return null;
		}
		$conditions = Conditions::parse( $input );
		$paragraph = 'after_paragraph' === $position ? filter_var( $input['paragraph'] ?? 1, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 999 ) ) ) : 1;
		if ( ! $conditions || ! $paragraph ) {
			return null;
		}
		return $conditions + compact( 'position', 'device', 'target', 'paragraph' ) + array( 'page_id' => 'single' === $target ? (int) $page : 0 );
	}

	public static function problem( array $input, string $language ): \WP_Error {
		$bad = static fn( $field, $message ) => new \WP_Error( 'sniptidy_placement', $message, array( 'status' => 400, 'field' => $field ) );
		foreach ( array( 'audience','content_type','exclude_ids','start_at','end_at' ) as $name ) {
			if ( ! Conditions::parse( array_intersect_key( $input, array( $name => true ) ) ) ) {
				return $bad( $name, match ( $name ) {
					'exclude_ids' => is_string($input['exclude_ids']??null) && strlen($input['exclude_ids'])>1024 ? 'Excluded IDs must fit within 1024 bytes.' : 'Enter positive page or post IDs separated by commas.',
					'start_at' => 'Choose a valid start date and time.',
					'end_at' => 'Choose a valid end date and time.',
					'audience' => 'Choose a valid audience.',
					default => 'Choose a valid content type.',
				} );
			}
		}
		if ( ! Conditions::parse( $input ) ) { return $bad( 'end_at', 'End At must be later than Start At.' ); }
		if ( 'after_paragraph' === ( $input['position'] ?? '' ) && ! self::parse( array( 'position'=>'after_paragraph','paragraph'=>$input['paragraph'] ?? 1 ), 'html' ) ) {
			return $bad( 'paragraph', 'Paragraph Number must be between 1 and 999.' );
		}
		if ( ! in_array( $input['device'] ?? 'all', array('all','mobile','desktop'), true ) ) { return $bad( 'device', 'Choose a valid screen width.' ); }
		if ( ! in_array( $input['target'] ?? 'all', array('all','front','single'), true ) ) { return $bad( 'target', 'Choose a valid Show On option.' ); }
		if ( 'single' === ( $input['target'] ?? '' ) && ! self::parse( array( 'target'=>'single', 'page_id'=>$input['page_id'] ?? 0 ), $language ) ) {
			return $bad( 'page_id', 'Enter a positive page or post ID.' );
		}
		return $bad( 'position', 'Choose an insertion position supported by this language.' );
	}

	public static function matches( array $rules ): bool {
		return Conditions::matches( $rules ) && match ( $rules['target'] ) {
			'all' => true,
			'front' => is_front_page(),
			'single' => is_singular() && get_queried_object_id() === $rules['page_id'],
			default => false,
		};
	}

	public static function paragraphs( string $content ): int {
		if ( has_blocks($content) ) {
			$count = 0;
			foreach (parse_blocks($content) as $block) {
				if ( 'core/paragraph' === $block['blockName'] ) { ++$count; }
				elseif ( null === $block['blockName'] && trim($block['innerHTML']) !== '' ) {
					$count += self::classic_count($block['innerHTML']);
				}
			}
			return $count;
		}
		return self::classic_count($content);
	}

	private static function classic_count( string $content ): int {
		$processor = \WP_HTML_Processor::create_fragment(wpautop($content));
		$count = 0;
		while ($processor && $processor->next_tag('P')) {
			if ( array('HTML','BODY','P') === $processor->get_breadcrumbs() ) { ++$count; }
		}
		return $count;
	}

	public static function warnings( array $rules ): array {
		$warnings = array();
		if ( in_array($rules['position'],array('get_footer','get_sidebar'),true) && wp_is_block_theme() ) {
			$warnings[] = 'This block theme may skip this hook. Choose Footer or a content placement instead.';
		}
		$excluded = array_filter( explode( ',', $rules['exclude_ids'] ) );
		if ( 'single' === $rules['target'] ) {
			$id = $rules['page_id'];
			if ( in_array( (string) $id, $excluded, true ) ) { $warnings[] = 'This page is also excluded.'; }
			$page = get_post($id);
			if ( $page && current_user_can('read_post',$id) ) {
				if ( 'private' === $page->post_status && 'guest' === $rules['audience'] ) { $warnings[] = 'Guests cannot view this private page.'; }
				if ( 'after_paragraph' === $rules['position'] ) {
					$count = self::paragraphs( $page->post_content );
					if ( $rules['paragraph'] > $count ) { $warnings[] = sprintf('Paragraph %d may not appear. Found %d paragraphs in saved content before theme rendering.', $rules['paragraph'], $count); }
				}
				if ( 'all' !== $rules['content_type'] && $page->post_type !== $rules['content_type'] ) { $warnings[] = 'Content Type excludes the selected page or post.'; }
			}
		}
		// SnipTidy beta.1 (L-8): show schedule dates in the site's date and time format.
		$when = static function ( string $value ): string {
			$date = date_create_immutable_from_format( '!Y-m-d\TH:i', $value, wp_timezone() );
			return $date ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp() ) : $value;
		};
		if ( !empty($rules['start_at']) && $rules['start_at'] > current_time('Y-m-d\TH:i') ) { $warnings[] = 'Scheduled to start ' . $when( $rules['start_at'] ) . ' (site time).'; }
		if ( '' !== $rules['end_at'] && $rules['end_at'] <= current_time('Y-m-d\TH:i') ) { $warnings[] = 'End At is in the past. This snippet will not appear.'; }
		if ( $excluded ) {
			$found = get_posts( array( 'post__in'=>array_map('intval',$excluded), 'post_type'=>array('post','page'), 'post_status'=>array('publish','draft','private','future','pending'), 'numberposts'=>count($excluded) ) );
			foreach ( $found as $post ) {
				if ( current_user_can('read_post',$post->ID) ) { $excluded = array_diff($excluded,array($post->ID)); }
			}
			if ( $excluded ) { $warnings[] = 'Unknown or inaccessible excluded IDs: ' . implode(', ',$excluded); }
		}
		return $warnings;
	}

	public static function fields( array $item ): void {
		$rules = $item['placement'] ?? self::parse( array(), 'css' );
		$fields = array(
			'position' => array( __( 'Insert At', 'sniptidy' ), array( 'head' => __( 'Site Head (<head>)', 'sniptidy' ), 'body' => __( 'Body Start', 'sniptidy' ), 'footer' => __( 'Footer', 'sniptidy' ),
				'get_footer' => __( 'Before Theme Footer (get_footer)', 'sniptidy' ), 'get_sidebar' => __( 'Before Sidebar (get_sidebar)', 'sniptidy' ),
				'before_content' => __( 'Before Content', 'sniptidy' ), 'after_content' => __( 'After Content', 'sniptidy' ),
				'after_paragraph' => __( 'After Paragraph', 'sniptidy' ), 'shortcode' => __( 'Shortcode', 'sniptidy' ) ) ),
			'target' => array( __( 'Show On', 'sniptidy' ), array( 'all' => __( 'Entire Site', 'sniptidy' ), 'front' => __( 'Front Page', 'sniptidy' ), 'single' => __( 'Specific Page or Post', 'sniptidy' ) ) ),

		);
		?>
		<section class="st-card st-placement" aria-labelledby="st-place-title">
			<h2 id="st-place-title"><span class="dashicons dashicons-location-alt" aria-hidden="true"></span><?php esc_html_e( 'Placement', 'sniptidy' ); ?></h2>
			<?php foreach ( $fields as $name => list( $label, $options ) ) : ?>
				<label><?php echo esc_html( $label ); ?><select name="<?php echo esc_attr( $name ); ?>">
				<?php foreach ( $options as $value => $text ) :
					// SnipTidy beta.1: block themes never call get_footer/get_sidebar. Disable those choices unless a saved draft already uses one.
					$skip = wp_is_block_theme() && in_array( $value, array( 'get_footer', 'get_sidebar' ), true ) && $rules[ $name ] !== $value;
					?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rules[ $name ], $value ); ?><?php disabled( $skip ); ?><?php echo $skip ? ' data-st-theme-off="1"' : ''; ?>><?php echo esc_html( $skip ? $text . ' · ' . __( 'not used by block themes', 'sniptidy' ) : $text ); ?></option>
				<?php endforeach; ?>
				</select></label>
			<?php endforeach; ?>
			<label><?php esc_html_e( 'Page or Post ID', 'sniptidy' ); ?><input type="number" min="1" name="page_id" value="<?php echo esc_attr( $rules['page_id'] ?: '' ); ?>"></label>
			<label hidden><?php esc_html_e( 'Paragraph Number', 'sniptidy' ); ?><input type="number" min="1" max="999" name="paragraph" value="<?php echo (int) $rules['paragraph']; ?>"></label>
			<small id="st-paragraph-note" hidden>Output requires at least this many paragraphs in the main content.</small>
			<label hidden><?php esc_html_e( 'Shortcode', 'sniptidy' ); ?><input type="text" readonly data-embed value="<?php echo !empty($item['id']) ? esc_attr('[sniptidy id="'.(int)$item['id'].'"]') : ''; ?>" placeholder="<?php esc_attr_e( 'Save a draft to get your shortcode', 'sniptidy' ); ?>"></label>
			<fieldset class="st-screens">
				<legend><?php esc_html_e( 'Screen Width', 'sniptidy' ); ?></legend>
				<div>
				<?php foreach ( array( 'all' => array( 'smartphone', __( 'All', 'sniptidy' ) ), 'desktop' => array( 'desktop', __( 'Desktop', 'sniptidy' ) ), 'mobile' => array( 'smartphone', __( 'Mobile', 'sniptidy' ) ) ) as $value => list( $icon, $label ) ) : ?>
					<label><input type="radio" class="screen-reader-text" name="device" value="<?php echo esc_attr( $value ); ?>" <?php checked( $rules['device'], $value ); ?>>
						<span><?php if ( 'all' === $value ) : ?><i class="dashicons dashicons-desktop" aria-hidden="true"></i><?php endif; ?><i class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></i><?php echo esc_html( $label ); ?><?php if ('all'!==$value) echo '<small>'.esc_html(Runtime::media($value)).'</small>'; ?></span>
					</label>
				<?php endforeach; ?>
				</div>
			</fieldset>
			<?php Conditions::fields( $rules ); ?>
		</section>
		<?php
	}
}
