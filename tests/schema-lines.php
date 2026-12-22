<?php
// Run standalone with an optional path to the packaged Schema.php.
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' ); // beta.1: src files now refuse direct access.
require $argv[1] ?? dirname( __DIR__ ) . '/src/Schema.php';

$wpdb = new class {
	public $last_error = '';
	public $index_column = 'id';
	public function prepare( $sql, ...$args ) { return $sql; }
	public function esc_like( $name ) { return $name; }
	public function get_row( $sql ) { return (object) array( 'Engine' => 'InnoDB' ); }
	public function get_col( $sql ) { return array( 'id', 'uuid' ); }
	public function get_results( $sql ) {
		return array(
			(object) array( 'Key_name' => 'PRIMARY', 'Seq_in_index' => 1, 'Column_name' => $this->index_column ),
			(object) array( 'Key_name' => 'uuid', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'uuid' ),
		);
	}
};
$verify = new ReflectionMethod( SnipTidy\Schema::class, 'verify' );
foreach ( array( "\n", "\r\n" ) as $eol ) {
	$sql = implode( $eol, array( 'id bigint,', 'uuid char(36),', 'PRIMARY KEY  (id),', 'UNIQUE KEY uuid (uuid)' ) );
	foreach ( array( 'id' => true, 'uuid' => false ) as $column => $expected ) {
		$wpdb->index_column = $column;
		if ( $expected !== $verify->invoke( null, 'example', $sql ) ) {
			throw new RuntimeException( 'Unexpected index check for newline ' . bin2hex( $eol ) . ' and column ' . $column );
		}
	}
}
echo "PASS LF and CRLF, valid and invalid indexes\n";