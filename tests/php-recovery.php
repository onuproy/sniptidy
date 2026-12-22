<?php
/** Integration checks for automatic PHP draft checkpoints in the disposable lab. */
use SnipTidy\{Admin, Runtime, Storage, Lifecycle, Diagnostics};
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) {
	exit( 1 );
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	echo "PASS $label\n";
};
$check( ! empty( Diagnostics::issues( 'php', 'namespace Example { function a() {} function A() {} }' ) ), 'Duplicate function in namespace' );
$mixed = "<p>Intro</p>\n<?\necho php\n?>";
$check( 2 === Diagnostics::issues( 'html', $mixed )[0]['line'] && 'sniptidy_html_php' === Runtime::validate( 'html', $mixed )->get_error_code(), 'PHP in HTML detected before publication' );
$check( ! empty( Diagnostics::issues( 'html', '<p onclick="sample">Content</p>' ) ) && ! Diagnostics::issues( 'html', '<p>Content</p>' ), 'HTML diagnostics follow publishing rules' );
$css = '.article-title {color: teal;}';
$draft = Storage::save( 0, 0, 'Recovery sample', 'css', $css );
$id = $draft['id'];
try {
	$live = Lifecycle::change( $id, $draft['lock_version'], 'activate' );
	$good = 'function sniptidy_sample_14() { return 42; }';
	$php = Storage::save( $id, $live['lock_version'], 'PHP sample', 'php', $good );
	$check( 'php_checked' === $php['validation_state'] && ! function_exists( 'sniptidy_sample_14' ), 'Static checks never execute PHP' );
	$bad = "<?php\nfunction bad_example() { echo ; }";
	$edit = Storage::save( $id, $php['lock_version'], 'Broken PHP', 'php', $bad );
	$check( 'php_issue' === $edit['validation_state'] && $bad === $edit['source'] && 2 === Diagnostics::issues( 'php', $bad )[0]['line'], 'Saved invalid PHP, line 2' );
	$check( is_wp_error( Lifecycle::change( $id, $edit['lock_version'], 'activate' ) ) && $css === Storage::get( $id )['live']['source'], 'Failed activation leaves live CSS intact' );
	$_GET['id'] = $id;
	ob_start();
	Admin::render();
	$page = ob_get_clean();
	$check( str_contains( $page, 'Restore Checked PHP v2 as Draft' ) && str_contains( $page, 'Copy Live to Draft' ), 'Editor opens with both recovery options' );
	if ( isset( $argv[1] ) && preg_match( '~<div class="st-card" id="st-lifecycle">.*?</div>\s*<div class="st-php-check".*?</div>~s', $page, $match ) ) {
		file_put_contents( $argv[1], '<!doctype html><meta charset="utf-8"><title>SnipTidy PHP checks</title><style>body{background:#eef3f7;font:15px system-ui;margin:40px auto;width:640px;color:#183349}pre{background:#152339;color:#eee;padding:20px;border-radius:10px}.button{padding:8px 12px;border:1px solid #b7cddd;background:white;border-radius:6px}</style><link rel="stylesheet" href="admin.css"><main class="st-app"><small>SNIPTIDY · LOCAL WORDPRESS · ALPHA 14</small><h2>PHP draft recovery</h2><pre>' . esc_html( $bad ) . '</pre>' . $match[0] . '</div></main>' );
	}
	$checkpoint = Storage::php_checkpoint( $id, (int) $edit['revision_no'] );
	$check( (int) $checkpoint['id'] === $php['draft_id'], 'Latest checked revision identified' );
	$check( is_wp_error( Storage::restore( $id, $php['lock_version'], $php['draft_id'] ) ), 'Stale restore blocked' );
	$restored = Storage::restore( $id, $edit['lock_version'], $php['draft_id'] );
	$check( $good === $restored['source'] && $restored['revision_no'] === 4 && $restored['active_id'] === $live['active_id'], 'Recovery creates a new draft only' );
	$copy = Storage::restore( $id, $restored['lock_version'], $live['active_id'] );
	$check( $copy['source'] === $css && $copy['active_id'] === $live['active_id'] && $copy['language'] === 'css', 'Copy live to draft' );
	$old = Storage::restore( $id, $copy['lock_version'], $edit['draft_id'] );
	$check( $old['source'] === $bad && $old['live']['source'] === $css, 'Broken revision retained' );
} finally {
	$last = Storage::get( $id );
	Lifecycle::change( $id, $last['lock_version'], 'trash' );
}
