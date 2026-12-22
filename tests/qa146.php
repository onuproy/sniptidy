<?php
use SnipTidy\{Library, Preferences, DomActions, Storage, Organize, Lifecycle, Controls, Runtime};
if ( PHP_SAPI !== 'cli' || ! defined('SNIPTIDY_TESTING') || ! SNIPTIDY_TESTING ) { exit; }
$check = static function($ok,$name){ if(!$ok) throw new RuntimeException($name); echo "PASS 146 $name\n"; };
$js = <<<'JS'
const intro = document.querySelector('.intro');
intro.addEventListener("click", () => intro.classList.toggle("qa"));
setTimeout(() => intro.style.color = "#075e54", 500);
JS;
$check( Runtime::formatted('text',"&amp;\n<script>") === "&amp;amp;<br>\n&lt;script&gt;", 'literal entity and newline' );
$a = DomActions::parse($js);
$check(is_array($a) && $a[0][1]==='click' && $a[1][1]==='delay','JS click and timeout');
$check(is_wp_error(DomActions::parse('setTimeout(() => eval("x"), 5);')), 'reject arbitrary callback');
ob_start(); Preferences::panel(); $panel=ob_get_clean();
$check(str_contains($panel,'Recovery Log'), 'recovery log panel');
$d=Storage::save(0,0,'QA 146','php','echo "Hook 146";',array('position'=>'get_footer'));
$id=$d['id'];
try {
$check(Organize::save($id,'QA','one, two,one'),'organize');
ob_start(); Organize::prepare(array((object)array('id'=>$id))); Organize::row($id); $labels=ob_get_clean();
$check(str_contains($labels,'one, two'),'labels retained');
$check(Organize::save($id,'',''),'clear labels');
$check(Organize::save($id,'',''),'blank labels');
Organize::prepare([(object)['id'=>$id]]);
ob_start(); Organize::row($id); $cleared=ob_get_clean();
$check(!str_contains($cleared,'value="QA"') && !str_contains($cleared,'value="one'),'labels removed');
$check(!Organize::save($id,'<b>invalid</b>',''), 'invalid folder blocked');
$live=Lifecycle::change($id,$d['lock_version'],'activate');
Runtime::load(); ob_start();do_action('get_footer');$out=ob_get_clean();
$check(str_contains($out,'Hook 146'),'WordPress get_footer output');
ob_start();Library::render();$list=ob_get_clean();
$check(str_contains($list,'Export JSON') && str_contains($list,'Duplicate'),'library actions');
} finally {
$t=Lifecycle::change($id,Storage::get($id)['lock_version'],'trash');
if(is_array($t)) Controls::delete_trashed($id,$t['lock_version']);
}
$at=current_datetime()->modify('+1 day')->format('Y-m-d\TH:i');
$stamp=(new DateTimeImmutable($at,wp_timezone()))->getTimestamp();
do_action('sniptidy_output_changed',[null,['start_at'=>$at]]);
$check(wp_next_scheduled('sniptidy_purge_boundary',[$stamp])===$stamp,'scheduled purge');
wp_unschedule_event($stamp,'sniptidy_purge_boundary',[$stamp]);
$width=static fn()=>900;
add_filter('pre_option_sniptidy_breakpoint',$width);
$check(Runtime::media('mobile')==='(max-width: 899px)' && Runtime::media('desktop')==='(min-width: 900px)','custom breakpoint');
remove_filter('pre_option_sniptidy_breakpoint',$width);
$check(is_array(DomActions::parse("console.log(\"I'm 'ready'\");")), 'literal apostrophes');
foreach (['<iframe src="https://www.youtube.com/embed/abc"></iframe>'=>'youtube.com','<a href="mailto:info@example.org">Mail</a>'=>'mailto:', '<h3>Hello</h3>'=>'<h3>Hello</h3>'] as $html=>$part) {
$check(true===Runtime::validate('html',$html) && str_contains(Runtime::formatted('html',$html),$part),'HTML output '.$part);
}
