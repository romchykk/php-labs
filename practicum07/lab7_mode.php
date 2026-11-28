<?php
// Перемикач режиму: php lab7_mode.php false|true  — змінює OPTIMIZED у config.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$v = ($argv[1] ?? '') === 'true' ? 'true' : 'false';
$f = __DIR__ . '/config.php';
$c = preg_replace("/define\('OPTIMIZED',\s*(true|false)\);/", "define('OPTIMIZED', {$v});", file_get_contents($f), 1);
file_put_contents($f, $c);
echo "OPTIMIZED = {$v}\n";
