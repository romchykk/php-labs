<?php
/**
 * seed.php — наповнення таблиці students тестовими даними (ПР №7)
 *
 * На 10–20 записах різниця «до/після» майже не видна, тому для замірів
 * потрібно кілька тисяч рядків.
 *
 * Запуск з консолі в папці проєкту:
 *   php seed.php            — додати 2000 студентів
 *   php seed.php 5000       — додати 5000 студентів
 *   php seed.php 2000 --fresh — СПОЧАТКУ ВИДАЛИТИ всі записи, потім додати 2000
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Запускайте з консолі: php seed.php [кількість] [--fresh]');
}

require_once __DIR__ . '/config.php';

$count = 2000;
$fresh = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--fresh') {
        $fresh = true;
    } elseif (ctype_digit($arg) && (int) $arg > 0) {
        $count = (int) $arg;
    }
}

$firstNames = ['Олександр', 'Марія', 'Андрій', 'Анна', 'Дмитро', 'Олена', 'Максим', 'Софія',
               'Іван', 'Юлія', 'Богдан', 'Катерина', 'Назар', 'Дарина', 'Тарас', 'Вікторія',
               'Артем', 'Ірина', 'Владислав', 'Анастасія'];
$lastNames  = ['Шевченко', 'Коваленко', 'Бондаренко', 'Ткаченко', 'Кравченко', 'Олійник',
               'Мельник', 'Шевчук', 'Поліщук', 'Бойко', 'Ковальчук', 'Савченко', 'Руденко',
               'Мороз', 'Лисенко', 'Петренко', 'Клименко', 'Марченко', 'Гончаренко', 'Левченко'];

// 40 груп: ІП-31…ІП-35, ІК-31…, ІС-31… тощо
$groups = [];
foreach (['ІП', 'ІК', 'ІС', 'ІА', 'ІТ', 'ІО', 'ІВ', 'ІМ'] as $prefix) {
    for ($n = 31; $n <= 35; $n++) {
        $groups[] = "{$prefix}-{$n}";
    }
}

$pdo = getPdo();

if ($fresh) {
    $pdo->exec('DELETE FROM students');
    $pdo->exec('ALTER TABLE students AUTO_INCREMENT = 1');
    echo "Таблицю students очищено.\n";
}

$stmt = $pdo->prepare(
    'INSERT INTO students (name, group_name, average_grade) VALUES (:name, :group_name, :average_grade)'
);

$pdo->beginTransaction();
for ($i = 0; $i < $count; $i++) {
    $stmt->execute([
        ':name'          => $lastNames[array_rand($lastNames)] . ' ' . $firstNames[array_rand($firstNames)],
        ':group_name'    => $groups[array_rand($groups)],
        ':average_grade' => mt_rand(6000, 10000) / 100, // 60.00–100.00
    ]);
}
$pdo->commit();

cacheForget('top_student');

$total = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
echo "Додано {$count} студентів у " . count($groups) . " групах. Усього в таблиці: {$total}.\n";
