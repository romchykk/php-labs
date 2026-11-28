<?php
// Підготовка до замірів ПР №7: тестові дані + прибрати індекс group_name для чесної базової лінії
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/config.php';
$pdo = getPdo();
$total = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
echo "Студентів у таблиці: {$total}\n";
foreach ($pdo->query("SHOW INDEX FROM students WHERE Column_name = 'group_name'")->fetchAll() as $idx) {
    $pdo->exec('DROP INDEX `' . $idx['Key_name'] . '` ON students');
    echo "Видалено індекс {$idx['Key_name']} (для базової лінії «до»)\n";
}
cacheForget('top_student');
exit($total >= 2000 ? 0 : 1); // 1 — потрібно запустити seed.php
