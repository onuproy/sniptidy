<?php
/** Revision-specific display conditions. @license GPL-2.0-or-later */
declare(strict_types=1);

namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

final class Conditions {
	private const DEFAULTS = array(
		'audience'     => 'all',
		'content_type' => 'all',
		'exclude_ids'  => '',
		'start_at'     => '',
		'end_at'       => '',
	);

	public static function parse( array $input ): ?array {
		$rules = array_intersect_key( $input, self::DEFAULTS ) + self::DEFAULTS;
		foreach ( $rules as $value ) {
			if ( ! is_string( $value ) ) {
				return null;
			}
		}
		if ( ! in_array( $rules['audience'], array( 'all', 'guest', 'logged_in' ), true )
			|| ! in_array( $rules['content_type'], array( 'all', 'page', 'post' ), true )
			|| strlen( $rules['exclude_ids'] ) > 1024 ) {
			return null;
		}
		$ids = array();
		$rules['exclude_ids'] = preg_replace( '/,\s*$/D', '', $rules['exclude_ids'] );
		if ( '' !== trim( $rules['exclude_ids'] ) ) {
			foreach ( explode( ',', $rules['exclude_ids'] ) as $raw ) {
				$id = trim( $raw );
				if ( ! preg_match( '/^[1-9][0-9]*$/D', $id ) || (string) (int) $id !== $id ) {
					return null;
				}
				$ids[ $id ] = true;
			}
		}
		$rules['exclude_ids'] = implode( ',', array_keys( $ids ) );
		foreach ( array( 'start_at', 'end_at' ) as $key ) {
			$value = $rules[ $key ];
			if ( '' !== $value ) {
				if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $value ) || str_starts_with( $value, '0000' ) ) {
					return null;
				}
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
				if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $value ) {
					return null;
				}
			}
		}
		if ( '' !== $rules['start_at'] && '' !== $rules['end_at'] && $rules['start_at'] >= $rules['end_at'] ) {
			return null;
		}
		return $rules;
	}

	public static function matches( array $rules ): bool {
		$rules = self::parse( $rules );
		if ( ! $rules || ( 'all' !== $rules['audience'] && is_user_logged_in() !== ( 'logged_in' === $rules['audience'] ) )
			|| ( 'all' !== $rules['content_type'] && ! is_singular( $rules['content_type'] ) )
			|| ( '' !== $rules['exclude_ids'] && is_singular() && in_array( (string) get_queried_object_id(), explode( ',', $rules['exclude_ids'] ), true ) ) ) {
			return false;
		}
		if ( '' === $rules['start_at'] && '' === $rules['end_at'] ) {
			return true;
		}
		$now = current_datetime()->format( 'Y-m-d\TH:i' );
		return $rules['start_at'] <= $now && ( '' === $rules['end_at'] || $now < $rules['end_at'] );
	}

	public static function fields( array $rules ): void {
		$rules = self::parse( $rules ) ?? self::DEFAULTS;
		$fields = array(
			'audience' => array( __( 'Audience', 'sniptidy' ), array( 'all' => __( 'Everyone', 'sniptidy' ), 'logged_in' => __( 'Logged In', 'sniptidy' ), 'guest' => __( 'Guests Only', 'sniptidy' ) ) ),
			'content_type' => array( __( 'Content Type', 'sniptidy' ), array( 'all' => __( 'Any Content', 'sniptidy' ), 'page' => __( 'Pages Only', 'sniptidy' ), 'post' => __( 'Posts Only', 'sniptidy' ) ) ),
		);
		?>
		<details class="st-conditions" <?php if ( $rules != self::DEFAULTS ) { echo 'open'; } ?>>
			<summary><?php esc_html_e( 'Conditional Logic', 'sniptidy' ); ?></summary>
			<p><?php esc_html_e( 'All conditions must match. These rules control display only. Check page caching before using audience or time filters.', 'sniptidy' ); ?></p>
			<?php foreach ( $fields as $name => list( $label, $options ) ) : ?>
				<label><?php echo esc_html( $label ); ?><select name="<?php echo esc_attr( $name ); ?>">
					<?php foreach ( $options as $value => $text ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rules[ $name ], $value ); ?>><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select></label>
			<?php endforeach; ?>
			<label><?php esc_html_e( 'Exclude Page or Post IDs', 'sniptidy' ); ?><input type="text" name="exclude_ids" maxlength="1024" placeholder="12, 34" value="<?php echo esc_attr( $rules['exclude_ids'] ); ?>"></label>
			<h3><?php esc_html_e( 'Schedule', 'sniptidy' ); ?></h3>
			<p><?php esc_html_e( 'Site time zone', 'sniptidy' ); ?> &middot; <?php echo esc_html( wp_timezone_string() ); ?></p>
			<label><?php esc_html_e( 'Start At', 'sniptidy' ); ?><input type="datetime-local" max="9999-12-31T23:59" name="start_at" value="<?php echo esc_attr( $rules['start_at'] ); ?>"></label>
			<label><?php esc_html_e( 'End At', 'sniptidy' ); ?><input type="datetime-local" max="9999-12-31T23:59" name="end_at" value="<?php echo esc_attr( $rules['end_at'] ); ?>"></label>
		</details>
		<?php
	}
}
