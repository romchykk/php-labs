<?php
/**
 * config.php — налаштування застосунку
 * Практична робота №8, Варіант 11: Система обліку студентів/оцінок (фінальна захищена версія)
 *
 * Крок 6: жодна сторінка не показує користувачу «сирий» текст помилки PHP чи PDOException —
 * деталі пишуться в лог (error_log), користувач бачить загальне повідомлення.
 */

declare(strict_types=1);

// ─── Обробка помилок (крок 6) ───────────────────────────────────────────────
error_reporting(E_ALL);
ini_set('display_errors', '0');   // XAMPP за замовчуванням показує помилки — вимикаємо
ini_set('log_errors', '1');       // деталі — лише в лог (C:\xampp\apache\logs\error.log)

// Попередження/notice перетворюємо на винятки, щоб вони теж ішли в загальний обробник
set_error_handler(function (int $no, string $str, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($str, 0, $no, $file, $line);
});

set_exception_handler(function (Throwable $e): void {
    error_log('[practicum08] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="uk"><head><meta charset="UTF-8"><title>Помилка</title></head><body>'
       . '<h1>Внутрішня помилка сервера</h1><p>Спробуйте пізніше або зверніться до адміністратора.</p>'
       . '<p><a href="index.php">← До списку</a></p></body></html>';
    exit;
});

// ─── База даних ─────────────────────────────────────────────────────────────
const DB_HOST    = 'localhost';
const DB_NAME    = 'students_db';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_CHARSET = 'utf8mb4';

// ─── Бізнес-обмеження (збігаються зі schema.sql) ────────────────────────────
const GRADE_MIN  = 0;
const GRADE_MAX  = 100;
const NAME_MIN   = 2;
const NAME_MAX   = 120;
const GROUP_MAX  = 60;
const PER_PAGE   = 50;

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET),
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // справжні підготовлені запити на боці MySQL
            ]
        );
    }
    return $pdo;
}

// ─── Сесія та захисні HTTP-заголовки (лише для веб-запитів) ──────────────────
if (PHP_SAPI !== 'cli') {
    session_name('P08SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,   // cookie недоступна з JavaScript (document.cookie)
        'samesite' => 'Lax',  // браузер не надсилає cookie у POST із чужого сайту
        'secure'   => false,  // локально без HTTPS; на сервері з HTTPS — true
    ]);
    session_start();

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    // Додатковий рубіж проти XSS: інлайн-скрипти та onclick="..." браузер не виконає
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
}

require_once __DIR__ . '/security.php';
