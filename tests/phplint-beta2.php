<?php
// SnipTidy beta.2: PHP lint lists every unsupported line, not only the first.
if ( PHP_SAPI !== 'cli' || !defined('SNIPTIDY_TESTING') ) exit;
$check=static function($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";};
$src="echo \"a\";\neval(\"x\");\nadd_action(\"init\",\"x\");\necho \"b\";\nsystem(\"ls\");";
$issues=SnipTidy\Diagnostics::php_policy($src);
$check(array_column($issues,'line')===[2,3,5],'three PHP errors on lines 2, 3, 5: '.implode(',',array_column($issues,'line')));
$check(SnipTidy\Diagnostics::php_policy("echo \"ok\";")===[],'valid PHP has no issues');
