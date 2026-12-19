<?php
/** Revision-specific front-end output rules. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

final class Placement {
	public static function parse( array $input, string $language ): ?array {
		$css = 'css' === $language;
		$position = $input['position'] ?? ( $css ? 'head' : 'footer' );
		$device = $input['device'] ?? 'all';
		$target = $input['target'] ?? 'all';
		$page = $input['page_id'] ?? 0;
		if ( ! in_array( $position, $css ? array( 'head', 'footer' ) : array( 'body', 'footer' ), true )
			|| ! in_array( $device, array( 'all', 'mobile', 'desktop' ), true )
			|| ! in_array( $target, array( 'all', 'front', 'single' ), true ) ) {
			return null;
		}
		if ( 'single' === $target && ! filter_var( $page, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) {
			return null;
		}
		return compact( 'position', 'device', 'target' ) + array( 'page_id' => 'single' === $target ? (int) $page : 0 );
	}

	public static function matches( array $rules ): bool {
		return match ( $rules['target'] ) {
			'all' => true,
			'front' => is_front_page(),
			'single' => is_singular() && get_queried_object_id() === $rules['page_id'],
			default => false,
		};
	}

	public static function fields( array $item ): void {
		$rules = $item['placement'] ?? self::parse( array(), 'css' );
		$fields = array(
			'position' => array( __( 'Insert At', 'sniptidy' ), array( 'head' => __( 'Header · CSS', 'sniptidy' ), 'body' => __( 'Body Start', 'sniptidy' ), 'footer' => __( 'Footer', 'sniptidy' ) ) ),
			'target' => array( __( 'Show On', 'sniptidy' ), array( 'all' => __( 'Entire Site', 'sniptidy' ), 'front' => __( 'Front Page', 'sniptidy' ), 'single' => __( 'Specific Page or Post', 'sniptidy' ) ) ),

		);
		?>
		<section class="st-card st-placement" aria-labelledby="st-place-title">
			<h2 id="st-place-title"><span class="dashicons dashicons-location-alt" aria-hidden="true"></span><?php esc_html_e( 'Placement', 'sniptidy' ); ?></h2>
			<?php foreach ( $fields as $name => list( $label, $options ) ) : ?>
				<label><?php echo esc_html( $label ); ?><select name="<?php echo esc_attr( $name ); ?>">
				<?php foreach ( $options as $value => $text ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rules[ $name ], $value ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
				</select></label>
			<?php endforeach; ?>
			<label><?php esc_html_e( 'Page or Post ID', 'sniptidy' ); ?><input type="number" min="1" name="page_id" value="<?php echo esc_attr( $rules['page_id'] ?: '' ); ?>"></label>
		<fieldset class="st-screens">
				<legend><?php esc_html_e( 'Screen Width', 'sniptidy' ); ?></legend>
				<div>
				<?php foreach ( array( 'all' => array( 'smartphone', __( 'All', 'sniptidy' ) ), 'desktop' => array( 'desktop', __( 'Desktop', 'sniptidy' ) ), 'mobile' => array( 'smartphone', __( 'Mobile', 'sniptidy' ) ) ) as $value => list( $icon, $label ) ) : ?>
					<label><input type="radio" class="screen-reader-text" name="device" value="<?php echo esc_attr( $value ); ?>" <?php checked( $rules['device'], $value ); ?>>
						<span><?php if ( 'all' === $value ) : ?><i class="dashicons dashicons-desktop" aria-hidden="true"></i><?php endif; ?><i class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></i><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
				</div>
			</fieldset>
		</section>
		<?php
	}
}
