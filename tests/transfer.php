<?php
use SnipTidy\{Transfer,Storage,Lifecycle,Controls};
if ( PHP_SAPI !== 'cli' || ! defined( 'SNIPTIDY_TESTING' ) || ! SNIPTIDY_TESTING ) { exit(1); }
$check = static function( $ok, $name ) {
	if ( ! $ok ) { throw new RuntimeException( $name ); }
	echo "PASS transfer $name\n";
};
$ids = array();
$actor = get_current_user_id();
try {
	$source = '<h3>বাংলা</h3>';
	$item = Storage::save(0,0,'QA transfer','html',$source,array('position'=>'shortcode'));
	$ids[] = $item['id'];
	$json = Transfer::encode($item['id']);
	$data = json_decode($json,true);
	$check(count($data)===5 && !isset($data['id']), 'portable fields only');
	foreach (array(true,false) as $copy) {
		$row = Transfer::create($json,$copy);
		$check(!is_wp_error($row) && !in_array($row['id'],$ids,true), $copy?'duplicate':'import');
		$ids[] = $row['id'];
		$check('draft'===$row['status'] && !$row['active_id'] && $row['source']===$source && $row['placement']===$item['placement'],'inactive and preserved');
	}
	foreach (array('{',wp_json_encode($data+array('active_id'=>1)),wp_json_encode(array_replace($data,array('language'=>'bad'))),wp_json_encode(array_replace($data,array('source'=>str_repeat('x',262145)))),wp_json_encode(array_replace($data,array('placement'=>array())))) as $bad) {
		$check(is_wp_error(Transfer::create($bad)),'bad payload rejected');
	}
	wp_set_current_user(0);
	$check(is_wp_error(Transfer::encode($item['id'])) && is_wp_error(Transfer::create($json)),'anonymous access denied');
} finally {
	wp_set_current_user($actor);
	foreach ($ids as $id) {
		$trash = Lifecycle::change($id,Storage::get($id)['lock_version'],'trash');
		if (!is_wp_error($trash)) { Controls::delete_trashed($id,$trash['lock_version']); }
	}
}
