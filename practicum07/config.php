<?php
/**
 * config.php — налаштування підключення до БД
 * Практична робота №7 (на основі №6), Варіант 11
 */

declare(strict_types=1);

define('DB_HOST',    'localhost');
define('DB_NAME',    'students_db');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

/**
 * false — версія «до»: N+1 у списку, без кешу (базова лінія, кроки 1–3)
 * true  — версія «після»: один SQL-запит для списку + кеш topStudent() (кроки 5–7)
 */
define('OPTIMIZED', true);

/** Час життя кешу topStudent(), секунд */
define('CACHE_TTL', 60);

require_once __DIR__ . '/cache.php';
require_once __DIR__ . '/profiler.php';

/**
 * Ліниве підключення: з'єднання з БД відкривається лише при першому виклику.
 * Завдяки цьому влучання в кеш узагалі не звертається до MySQL.
 */
function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST, DB_NAME, DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        // CountingPDO — звичайний PDO + лічильник SQL-запитів (див. profiler.php)
        return $pdo = new CountingPDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        error_log('DB connection failed: ' . $e->getMessage());
        // Деталі винятку клієнту НЕ передаємо
        echo json_encode(
            ['success' => false, 'error' => 'Не вдалося підключитися до бази даних'],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }
}
