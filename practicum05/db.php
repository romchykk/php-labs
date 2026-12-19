<?php
// db.php — підключення до БД через PDO + спільні функції для JSON-ендпоінтів

define('DB_HOST', 'localhost');
define('DB_NAME', 'students_db');   // назва вашої БД
define('DB_USER', 'root');          // ваш MySQL-користувач
define('DB_PASS', '');              // ваш пароль

// Обмеження, що відповідають схемі таблиці students
const NAME_MAX_LEN  = 120;   // VARCHAR(120)
const GROUP_MAX_LEN = 60;    // VARCHAR(60)
const GRADE_MIN     = 0;
const GRADE_MAX     = 100;   // DECIMAL(5,2) вміщує 100.00

/* ── Захист від витоку технічних деталей ─────────────────────────
   Клієнт ніколи не бачить текст винятків, стек викликів чи шляхи
   до файлів: усе логується на сервері, а клієнту йде загальний JSON. */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Будь-яке попередження/notice перетворюємо на виняток
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Будь-який неперехоплений виняток — лише загальне повідомлення клієнту
set_exception_handler(function (Throwable $e): void {
    error_log('[practicum05] ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_response(500, ['error' => 'Внутрішня помилка сервера. Зверніться до адміністратора.']);
});

/** Надсилає JSON-відповідь із заданим HTTP-кодом і завершує скрипт. */
function json_response(int $code, $data): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Дозволяє лише вказаний HTTP-метод, інакше 405. */
function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        json_response(405, ['error' => "Дозволено лише {$method}-запити"]);
    }
}

/**
 * Зчитує тіло запиту: application/json або звичайна форма.
 * Некоректний JSON — 400.
 */
function read_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            json_response(400, ['error' => 'Тіло запиту не є коректним JSON-об\'єктом']);
        }
        return $body;
    }
    return $_POST;
}

/** Повертає рядок або null, якщо прийшло не рядкове значення (масив, об'єкт тощо). */
function str_field(array $src, string $key): ?string
{
    $v = $src[$key] ?? null;
    if (is_int($v) || is_float($v)) {
        $v = (string)$v;          // у JSON число теж допустиме
    }
    return is_string($v) ? trim($v) : null;
}

/**
 * Валідація полів студента (спільна для додавання та редагування).
 * Повертає [масив_помилок, очищені_дані].
 */
function validate_student(array $src): array
{
    $errors = [];

    $name  = str_field($src, 'name');
    $group = str_field($src, 'group_name');
    $grade = str_field($src, 'average_grade');

    if ($name === null || $name === '') {
        $errors[] = 'Поле "ПІБ студента" є обов\'язковим і має бути рядком';
    } elseif (mb_strlen($name) > NAME_MAX_LEN) {
        $errors[] = 'ПІБ студента не може бути довшим за ' . NAME_MAX_LEN . ' символів';
    }

    if ($group === null || $group === '') {
        $errors[] = 'Поле "Група" є обов\'язковим і має бути рядком';
    } elseif (mb_strlen($group) > GROUP_MAX_LEN) {
        $errors[] = 'Назва групи не може бути довшою за ' . GROUP_MAX_LEN . ' символів';
    }

    $gradeValue = null;
    if ($grade === null && isset($src['average_grade'])) {
        $errors[] = 'Середній бал має бути числом';
    } elseif ($grade === null || $grade === '') {
        $errors[] = 'Поле "Середній бал" є обов\'язковим';
    } elseif (!is_numeric($grade)) {
        $errors[] = 'Середній бал має бути числом';
    } else {
        $gradeValue = round((float)$grade, 2);
        if ($gradeValue < GRADE_MIN || $gradeValue > GRADE_MAX) {
            $errors[] = 'Середній бал має бути числом від ' . GRADE_MIN . ' до ' . GRADE_MAX;
        }
    }

    return [$errors, [
        'name'          => $name,
        'group_name'    => $group,
        'average_grade' => $gradeValue,
    ]];
}

/** Повертає одного студента за id або null. */
function find_student(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, name, group_name, average_grade FROM students WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* ── Підключення ─────────────────────────────────────────────── */
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    error_log('[practicum05] DB connection failed: ' . $e->getMessage());
    json_response(503, ['error' => 'База даних тимчасово недоступна. Спробуйте пізніше.']);
}
