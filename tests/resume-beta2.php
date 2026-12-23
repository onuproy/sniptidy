<?php
// SnipTidy beta.2: turning an Off snippet back on brings back the last live version, not the newer draft.
use SnipTidy\{Storage,Lifecycle};
if ( PHP_SAPI !== 'cli' || !defined('SNIPTIDY_TESTING') ) exit;
$check=static function($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";};
$rules=array('position'=>'footer','target'=>'all','device'=>'all','page_id'=>0,'paragraph'=>1,'audience'=>'all','content_type'=>'all','exclude_ids'=>'','start_at'=>'','end_at'=>'');
$s=Storage::save(0,0,'Resume test','text','live one',$rules); $check(!is_wp_error($s),'saved v1');
$a=Lifecycle::change($s['id'],$s['lock_version'],'activate'); $check(!is_wp_error($a)&&'active'===$a['status'],'published v1');
$live=$a['active_id'];
$d=Storage::save($s['id'],$a['lock_version'],'Resume test','text','draft two',$rules); $check(!is_wp_error($d)&&$d['draft_id']!==$live,'saved draft v2');
$p=Lifecycle::change($s['id'],$d['lock_version'],'pause'); $check(!is_wp_error($p)&&'inactive'===$p['status'],'turned off');
$prev=Lifecycle::paused_revision($s['id']); $check($prev && (int)$prev['id']===(int)$live,'paused revision is v1');
$r=Lifecycle::change($s['id'],$p['lock_version'],'resume'); $check(!is_wp_error($r)&&'active'===$r['status']&&$r['active_id']===$live,'resume brings back v1');
$check($r['draft_id']!==$live,'draft v2 still a draft');
