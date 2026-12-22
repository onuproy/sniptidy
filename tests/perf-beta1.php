<?php
/** SnipTidy beta.1 performance regressions (PERF-01, PERF-02). Run inside the disposable test site with SNIPTIDY_TESTING. */
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) ) { exit( 1 ); }
use SnipTidy\{Storage, Lifecycle, Runtime};
$check = static function ( $ok, $msg ) { if ( ! $ok ) { throw new RuntimeException( $msg ); } echo "PASS $msg\n"; };
global $wpdb;
update_option( Runtime::OPTION, '0' );
$saved = Storage::save( 0, 0, 'Perf beta1 ' . wp_generate_password( 6, false ), 'html', '<p class="perf">Hello</p>', array( 'position' => 'footer' ) );
$check( is_array( $saved ), 'draft saved' );
$live = Lifecycle::change( $saved['id'], $saved['lock_version'], 'activate' );
$check( is_array( $live ) && 'active' === $live['status'], 'published' );
$stamp = $wpdb->get_var( $wpdb->prepare( 'SELECT validator_version FROM %i WHERE id=%d', $wpdb->prefix . 'sniptidy_revisions', $live['active_id'] ) );
$check( SnipTidy\SNIPTIDY_VALIDATOR === $stamp, 'publish stamps validator version' );
$row = (object) array( 'id' => $live['active_id'], 'language' => 'html', 'source' => '<p class="perf">Hello</p>' );
$first = Runtime::output( $row );
$key = 'sniptidy_o_' . md5( wp_json_encode( array( SnipTidy\SNIPTIDY_VALIDATOR, get_current_blog_id(), (int) $row->id, 'html', md5( $row->source ) ) ) );
$check( $first === get_transient( $key ) || $first === wp_cache_get( $key, 'sniptidy' ), 'rendered output cached per revision' );
$check( Runtime::output( $row ) === $first, 'cached output reused' );
$row->source = '<p>Changed</p>';
$check( '<p>Changed</p>' === Runtime::output( $row ), 'different source is not served from cache' );
$paused = Lifecycle::change( $live['id'], $live['lock_version'], 'trash' );
$check( is_array( $paused ), 'cleanup: test snippet trashed' );
