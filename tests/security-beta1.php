<?php
/** SnipTidy beta.1 security regressions (SEC-01, SEC-02, SEC-05). Run inside the disposable test site with SNIPTIDY_TESTING. */
if ( 'cli' !== PHP_SAPI || ! defined( 'SNIPTIDY_TESTING' ) ) { exit( 1 ); }
use SnipTidy\Runtime;
$c=function($ok,$m){ if ( ! $ok ) { throw new RuntimeException( $m ); } echo 'PASS '.$m."\n"; };
$c(is_wp_error(Runtime::validate('html','<div style="background:u&#114;l(https://e.example/a.png)">x</div>')),'SEC-01 entity url blocked');
$c(is_wp_error(Runtime::validate('html','<div style="background:url(https://e.example/a.png)">x</div>')),'plain url blocked');
$c(true===Runtime::validate('html','<div style="color:red">x</div>'),'normal inline style ok');
$c(is_wp_error(Runtime::validate('css','input[value^="a"] { background: url(https://e.example/a.png); }')),'SEC-02 attr+url blocked');
$c(true===Runtime::validate('css','a[target="_blank"] { color: red; }'),'attr selector without url ok');
$c(true===Runtime::validate('css','.hero { background: url(https://e.example/a.png); }'),'class + url ok');
$c(is_wp_error(Runtime::validate('html','<div data-wp-on--click="x">x</div>')),'SEC-05 data-wp blocked');
$c(true===Runtime::validate('html','<div data-id="5">x</div>'),'data-id ok');
