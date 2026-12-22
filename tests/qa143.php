<?php
use SnipTidy\{Runtime,Placement,Storage,Lifecycle};
if ( PHP_SAPI !== 'cli' || ! defined('SNIPTIDY_TESTING') || ! SNIPTIDY_TESTING ) exit;
foreach ( array('body{outline:4px solid #f0a}', '.a .b{display:flex}', '/* note */', '.a{}', ':root{--x:red}', '@media(max-width:600px){.a .b > p[data-a="x"]::before{margin:0 auto;gap:var(--x);transform:translateX(-5px);width:clamp(1px,50%,200px);}}') as $s ) {
 $r=Runtime::validate('css',$s); if(true!==$r) throw new Exception($s.$r->get_error_message());
}
foreach ( array('body{display:expression(x)}','@import "x";','p{background:url(foo)}','p{color:red}</style>','p{color:\\3c}') as $s ) if(true===Runtime::validate('css',$s)) throw new Exception($s);
echo "PASS QA CSS\n";
$s='<!-- note --><div id="x" style="color:red" data-key="a" aria-expanded="true">a</div>';
$r=Runtime::validate('html',$s); if(true!==$r)throw new Exception($r->get_error_message());
$out=Runtime::formatted('html',$s);foreach(['id=', 'style=', 'data-key=', 'aria-expanded=', '<!--'] as $key) if(!str_contains($out,$key)) throw new Exception($out);
echo "PASS QA HTML\n";
$a=Storage::save(0,0,'Original','text','one');
$b=Storage::save($a['id'],$a['lock_version'],'Later','text','two',['audience'=>'logged_in']);
$c=Storage::restore($a['id'],$b['lock_version'],$a['draft_id'],true);
if($c['title']!=='Later'||$c['placement']['audience']!=='logged_in'||$c['source']!=='one')throw new Exception('code only');
$d=Storage::save($a['id'],$a['lock_version'],'Conflict','text','three');
if(!is_wp_error($d)||$d->get_error_data()['latest']!==$c['lock_version'])throw new Exception('conflict');
Lifecycle::change($a['id'],$c['lock_version'],'trash');
echo "PASS QA restore and conflict\n";
$sample = Storage::save(0,0,'QA disposable','text','QA');
$id = $sample['id'];
if (SnipTidy\Controls::delete_trashed($id,$sample['lock_version'])) throw new Exception('Deleted draft');
$trashed = Lifecycle::change($id,$sample['lock_version'],'trash');
if (SnipTidy\Controls::delete_trashed($id,$sample['lock_version']) || !SnipTidy\Controls::delete_trashed($id,$trashed['lock_version']) || !is_wp_error(Storage::get($id))) throw new Exception('Trash deletion');
echo "PASS QA permanent removal of disposable trash only\n";
if (SnipTidy\Conditions::parse(['exclude_ids'=>'79,99,'])['exclude_ids']!=='79,99')throw new Exception('Trailing comma');
foreach (['start_at'=>'invalid','exclude_ids'=>'wrong','end_at'=>'oops'] as $field=>$value) if (Placement::problem([$field=>$value],'css')->get_error_data()['field']!==$field) throw new Exception('Bad field');
if (!is_wp_error(SnipTidy\Preview::document(['language'=>'text','source'=>'Hi','position'=>'after_paragraph','paragraph'=>0]))) throw new Exception('Invalid paragraph');
echo "PASS QA conditions, preview and field validation\n";
$broken=Storage::save(0,0,'QA PHP','php','<?php echo ;');
if(!is_wp_error(Lifecycle::change($broken['id'],$broken['lock_version'],'activate')))throw new Exception('Broken PHP accepted');
Lifecycle::change($broken['id'],$broken['lock_version'],'trash');
echo "PASS QA server refusal of broken PHP\n";
