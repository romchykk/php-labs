<?php
/**
 * setup.php — створює таблицю users і два облікові записи (запуск лише з консолі)
 *
 *   C:\xampp\php\php.exe setup.php
 *
 * teacher / Teacher2026!  — викладач: додає, редагує, видаляє, змінює оцінки
 * student / Student2026!  — студент: лише перегляд (для перевірки 403)
 * Існуючі записи не перезаписуються.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config.php';

$pdo = db();
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS users (
        id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        login         VARCHAR(50)  NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role          ENUM('teacher', 'student') NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

$accounts = [
    ['teacher', 'Teacher2026!', 'teacher'],
    ['student', 'Student2026!', 'student'],
];

$insert = $pdo->prepare(
    'INSERT IGNORE INTO users (login, password_hash, role) VALUES (:login, :hash, :role)'
);
foreach ($accounts as [$login, $password, $role]) {
    $insert->execute([':login' => $login, ':hash' => password_hash($password, PASSWORD_DEFAULT), ':role' => $role]);
    echo $insert->rowCount() ? "Створено користувача {$login} ({$role})\n" : "Користувач {$login} вже існує\n";
}
