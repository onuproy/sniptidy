<?php
/** SnipTidy recovery preferences and incident history. */
declare(strict_types=1);
namespace SnipTidy;

// SnipTidy beta.1: block direct file access (WordPress.org guideline).
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- SnipTidy stores snippets in its own transactional custom tables; WordPress has no API or cache for them. All values go through $wpdb->prepare().
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen filters (page, id, status, sort, folder, tag). Every value is allow-listed or cast to int; nothing is saved.
final class Preferences {
	public static function register(): void {
		add_action( 'admin_post_sniptidy_preferences', static function () {
			if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) ) { wp_die( 'Permission denied.', '', 403 ); }
			check_admin_referer( 'sniptidy_preferences' );
			$width = absint( $_POST['width'] ?? 0 );
			if ( $width < 320 || $width > 1600 ) { wp_die( 'Use a breakpoint between 320 and 1600.', '', 400 ); }
			update_option( 'sniptidy_breakpoint', $width );
			update_option( 'sniptidy_pause_only', isset( $_POST['pause_only'] ) ? '1' : '0' );
			wp_safe_redirect( admin_url( 'admin.php?page=sniptidy-settings&preferences=saved' ) );
			exit;
		} );
	}
	public static function panel(bool $settings=false): void {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_plugins' ) ) { return; }
		$events = $wpdb->get_results( $wpdb->prepare(
			"SELECT e.created_gmt,e.snippet_id,e.event_type,e.result_code,s.title,r.revision_no FROM %i e JOIN %i s ON s.id=e.snippet_id JOIN %i r ON r.id=e.revision_id AND r.snippet_id=s.id WHERE e.event_type IN ('rollback','auto_pause') ORDER BY e.id DESC LIMIT 20",
			$wpdb->prefix.'sniptidy_events', $wpdb->prefix.'sniptidy_snippets', $wpdb->prefix.'sniptidy_revisions'
		) );
		?>
		<section class="st-transfer"><?php if ($settings) : ?><h2>Settings</h2><?php if ('saved' === ( isset( $_GET['preferences'] ) ? sanitize_key( wp_unslash( $_GET['preferences'] ) ) : '' )) echo '<p role="status">Settings saved.</p>'; ?>
		
		<p>Server output errors restore the previous compatible publication or pause the snippet. Your draft stays editable. Browser errors are not monitored.</p>
		<?php // SnipTidy beta.1 (L-13): grouped fields, each with its help text right below it. ?>
		<form class="st-settings-form" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>" method="post">
		<?php wp_nonce_field( 'sniptidy_preferences' ); ?>
		<input type="hidden" name="action" value="sniptidy_preferences">
		<fieldset><legend><?php esc_html_e( 'Error Recovery', 'sniptidy' ); ?></legend>
		<label><input type="checkbox" name="pause_only" <?php checked( get_option('sniptidy_pause_only'), '1' ); ?>> <?php esc_html_e( 'Always pause instead of restoring', 'sniptidy' ); ?></label>
		<p class="description"><?php esc_html_e( 'Always pause disables the affected snippet instead of reverting to its last working revision.', 'sniptidy' ); ?></p></fieldset>
		<fieldset><legend><?php esc_html_e( 'Screen Width', 'sniptidy' ); ?></legend>
		<label><?php esc_html_e( 'Desktop Starts At (px)', 'sniptidy' ); ?> <input type="number" name="width" min="320" max="1600" required value="<?php echo (int) get_option('sniptidy_breakpoint',768); ?>"></label>
		<p class="description"><?php esc_html_e( 'Used by the Mobile Only and Desktop Only choices.', 'sniptidy' ); ?></p></fieldset>
		<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Save Settings', 'sniptidy' ); ?></button></p></form>
		<?php else : ?><h2>Recovery Log</h2>
		<?php // SnipTidy beta.1 (L-14): the "Latest 20 incidents" heading only shows when there is something to list. ?>
		<?php if ( $events ) { echo '<h3>' . esc_html__( 'Latest 20 incidents', 'sniptidy' ) . '</h3>'; } else { echo '<p>' . esc_html__( 'No automatic recoveries recorded.', 'sniptidy' ) . '</p>'; } ?>
		<?php foreach ( $events ?: array() as $e ) : ?>
		<p><a href="<?php echo esc_url( admin_url('admin.php?page=sniptidy&id='.(int)$e->snippet_id) ); ?>"><?php echo esc_html( $e->title ); ?></a>
		v<?php echo (int)$e->revision_no; ?> · <?php echo esc_html( get_date_from_gmt($e->created_gmt) . ' · ' . ('rollback'===$e->event_type?'Restored prior version':'Paused') . ' · ' . str_replace('_',' ',$e->result_code) ); ?></p>
		<?php endforeach; endif; ?></section>
		<?php
	}
}
