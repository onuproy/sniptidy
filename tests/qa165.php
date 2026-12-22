<?php
use SnipTidy\{Runtime,Placement};
if ( PHP_SAPI !== 'cli' || !defined('SNIPTIDY_TESTING') ) exit;
$check=static function($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";};
foreach (array(
    array('js','document.querySelector("p").innerHTML = "x";','innerHTML'),
    array('css','p { bad-name:red; }','bad-name'),
    array('html','<p title=oops>Hi</p>','title'),
) as [$lang,$sample,$token]) {
    $issues = SnipTidy\Diagnostics::issues($lang,$sample);
    $check(($issues[0]['column']??0)===strpos($sample,$token)+1,'token position '.$lang);
}
$check(count(SnipTidy\Diagnostics::issues('css',"p {\n bad-name:red;\n more-bad:1;\n}"))===2,'two CSS errors');
$errors=SnipTidy\Diagnostics::issues('js',"const q = document.querySelector(\".p\");\nq.innerHTML = \"x\";\nq.textContent = \"safe\";\nq.dataset.x = \"test\";");
$check(array_column($errors,'line')===[2,4],'two JS errors preserve valid bindings');
$row=(object)['language'=>'php','source'=>'echo "one";','id'=>400];
$check(Runtime::output($row)==='one' && Runtime::output($row)==='one','repeated PHP output');
$key=hash('sha256',(string)wp_json_encode(['text-v1',get_current_blog_id(),$row->id,$row->source,get_bloginfo('name'),home_url(),get_locale()])); // beta.1 E3: key now uses wp_json_encode
$check(wp_cache_get($key,'sniptidy_php')==='one','WordPress cache entry created');
$row->source='echo "two";';
$check(Runtime::output($row)==='two','PHP cache separates changed content');
$check(Runtime::formatted('html','<p>Hello</p><!-- <b>hidden</b> -->')==='<p>Hello</p>','hidden HTML comment');
$check(str_contains(Runtime::formatted('html','<a href="https://example.org" target="_blank" rel="sponsored nofollow">Hi</a>'),'sponsored nofollow noopener noreferrer'),'merged rel');
$check(Placement::paragraphs("<p>1</p><div><p>2</p></div><p>3</p>")===2,'paragraph count');
$check(Placement::paragraphs(str_repeat('<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->',3))===3,'block paragraphs');
foreach (['sniptidy','sniptidy-import','sniptidy-settings','sniptidy-recovery'] as $i=>$slug) {
$_GET['page']=$slug;
ob_start();SnipTidy\Admin::render();$html=ob_get_clean();
if(defined('ST_UI_FIXTURE')) file_put_contents('QA146/nav6-'.$i.'.html',$html);
$check(!str_contains($html,'st-stats') && str_contains($html,'st-shortcuts') && str_contains($html,['st-tabs','type="file"','name="pause_only"','Recovery Log'][$i]),$slug);
}
unset($_GET['page']);
foreach(['.a{overflow-wrap:anywhere; -webkit-box-orient:vertical; text-decoration:underline dotted}', '@layer demo{@container (width >= 768px){.a{color:oklch(80% 0.2 180)}}}', '.a::before{content:"→"}','@font-face{font-family:Example;src:url(https://example.org/a.woff2),url(https://example.org/a.woff)}'] as $css) $check(true===Runtime::validate('css',$css),$css);
$check(is_wp_error(Runtime::validate('css','.a,, .b{color:red}')),'reject empty selector');
$check(true===Runtime::validate('js','console.log("https://example.org"); // comment'),'trailing comment');
$check(true===Runtime::validate('html','<details open><summary>Example</summary><img src="/wp-content/a.png" alt="ok"></details>'),'HTML details');
$check(true===Runtime::validate('html','<video controls muted><source src="/wp-content/a.mp4" type="video/mp4"></video>'),'HTML media');
$check(true===Runtime::validate('html','<audio controls src="music.mp3"></audio>'),'audio');
$draft=SnipTidy\Storage::save(0,0,'QA Editor','html','<h3>Hello</h3>',array('position'=>'after_paragraph','paragraph'=>3));
$id=$draft['id'];
try {
$_GET['id']=$id;
ob_start();SnipTidy\Admin::render();$editor=ob_get_clean();
$check(str_contains($editor,'>Versions<') && !str_contains($editor,'data-loading'),'editor renders');
if(defined('ST_UI_FIXTURE'))file_put_contents('QA146/editor5.html',preg_replace('/name="nonce"[^>]*>/','name="nonce" value="test">',$editor));
$check(SnipTidy\Organize::save($id,'Examples','css, layout'),'save labels');
$json=SnipTidy\Transfer::encode($id);
$import=SnipTidy\Transfer::create($json);
$check(is_array($import)&&$import['title']==='QA Editor (imported)'&&SnipTidy\Organize::portable($import['id'])['folder']==='Examples','transfer labels');
} finally {
unset($_GET['id']);
foreach(array_filter([$id,$import['id']??0]) as $itemId){
$r=SnipTidy\Lifecycle::change($itemId,SnipTidy\Storage::get($itemId)['lock_version'],'trash');
if(is_array($r)) SnipTidy\Controls::delete_trashed($itemId,$r['lock_version']);
}
}
