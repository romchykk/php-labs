<?php
// ПР №7, крок 4: EXPLAIN до індексу -> CREATE INDEX -> EXPLAIN після (те саме, що step4_index.sql)
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/config.php';
$pdo = getPdo();
$sql = "SELECT id, name, group_name, average_grade FROM students
        WHERE group_name = 'ІП-31' ORDER BY average_grade DESC, id ASC LIMIT 1";
$show = function (string $title) use ($pdo, $sql): void {
    $r = $pdo->query('EXPLAIN ' . $sql)->fetch();
    printf("%s: type=%s, possible_keys=%s, key=%s, rows=%s, Extra=%s\n",
        $title, $r['type'], $r['possible_keys'] ?? 'NULL', $r['key'] ?? 'NULL', $r['rows'], $r['Extra'] ?? '');
};
$show('EXPLAIN до індексу');
$pdo->exec('CREATE INDEX idx_students_group_name ON students (group_name)');
echo "CREATE INDEX idx_students_group_name ON students (group_name) — OK\n";
$show('EXPLAIN після індексу');
