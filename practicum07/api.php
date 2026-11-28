<?php
/**
 * api.php — Єдина точка входу API
 * Практична робота №7 (на основі №6), Варіант 11: Система обліку студентів/оцінок
 *
 * Контракт (детальніше — API.md):
 *   GET  /api.php?resource=students            — список студентів + середній бал групи (group_avg)
 *   GET  /api.php?resource=students&id=N       — один студент або 404
 *   GET  /api.php?resource=students&action=top — студент з найвищим балом серед усіх (кешується)
 *   POST /api.php?resource=students            — створити студента (201)
 *   POST /api.php?resource=students&action=top — студент з найвищим балом у групі
 *
 * ПР №7: кожна відповідь має заголовки X-SQL-Queries, X-Exec-Time-Ms,
 * X-Peak-Memory-MB (+ X-Cache для topStudent). Режим «до/після» — константа OPTIMIZED у config.php.
 *
 * Межі: average_grade 0–100; name ≤ 120 символів, group_name ≤ 60 (див. schema.sql)
 */

declare(strict_types=1);

// Попередження/notice не повинні потрапляти у відповідь як HTML зі шляхами файлів
ini_set('display_errors', '0');

// Глобальний обробник необроблених винятків — гарантує JSON навіть при PDOException
set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    http_response_code(500);
    // Деталі помилки НЕ передаємо клієнту — лише загальне повідомлення
    echo json_encode(
        ['success' => false, 'error' => 'Внутрішня помилка сервера'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
});

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';

// Крок 1: точка відліку для вимірювання часу (до будь-якої роботи з БД)
define('REQUEST_START', microtime(true));

// ─── Читання параметрів запиту ──────────────────────────────────────────────
$method   = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? null;
$id       = $_GET['id']       ?? null;
$action   = $_GET['action']   ?? null;

// Параметри маршрутизації мають бути рядками (захист від ?action[]=x)
foreach ([$resource, $id, $action] as $param) {
    if ($param !== null && !is_string($param)) {
        sendError(400, 'Параметри запиту мають бути рядками');
    }
}

// ─── Маршрутизація ──────────────────────────────────────────────────────────
// getPdo() викликається в кожній гілці окремо: підключення ліниве (див. config.php)
if ($resource === 'students') {

    if ($method === 'GET' && $action === 'top') {
        $top = OPTIMIZED
            ? cacheRemember('top_student', CACHE_TTL, fn() => topStudent(getPdo()))
            : topStudent(getPdo());

        if ($top === null) {
            sendError(404, 'У базі ще немає студентів');
        }
        sendSuccess(200, $top);

    } elseif ($method === 'GET' && $action !== null) {
        sendError(400, "Невідома дія: «{$action}». Для GET підтримується лише action=top");

    } elseif ($method === 'GET' && $id === null) {
        $students = OPTIMIZED
            ? listStudents(getPdo())
            : listStudentsNPlusOne(getPdo());
        sendSuccess(200, $students);

    } elseif ($method === 'GET') {
        $validId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validId === false) {
            sendError(400, 'Параметр id має бути додатним цілим числом');
        }
        getStudent(getPdo(), $validId);

    } elseif ($method === 'POST' && $action === null) {
        createStudent(getPdo());

    } elseif ($method === 'POST' && $action === 'top') {
        topStudentInGroup(getPdo());

    } elseif ($method === 'POST') {
        sendError(400, "Невідома дія: «{$action}». Підтримується лише action=top");

    } else {
        header('Allow: GET, POST');
        sendError(405, "Метод {$method} не підтримується для ресурсу students");
    }

} else {
    sendError(404, 'Невідомий ресурс. Доступні: students');
}

// ════════════════════════════════════════════════════════════════════════════
//  ФУНКЦІЇ-ОБРОБНИКИ
// ════════════════════════════════════════════════════════════════════════════

/**
 * ВЕРСІЯ «ДО» (OPTIMIZED = false) — проблема N+1.
 * 1 запит на список + окремий запит середнього балу групи для КОЖНОГО студента.
 * Залишено в коді для відтворення базової лінії у звіті.
 */
function listStudentsNPlusOne(PDO $pdo): array
{
    $students = $pdo->query(
        'SELECT id, name, group_name, average_grade FROM students ORDER BY id'
    )->fetchAll();

    foreach ($students as &$s) {
        $stmt = $pdo->prepare('SELECT AVG(average_grade) FROM students WHERE group_name = :group_name');
        $stmt->execute([':group_name' => $s['group_name']]);

        $s['id']            = (int)   $s['id'];
        $s['average_grade'] = (float) $s['average_grade'];
        $s['group_avg']     = round((float) $stmt->fetchColumn(), 2);
    }
    unset($s);

    return $students;
}

/**
 * ВЕРСІЯ «ПІСЛЯ» (OPTIMIZED = true) — один SQL-запит.
 * Середні бали всіх груп рахуються одним GROUP BY у підзапиті й приєднуються JOIN-ом.
 * JOIN порівнює group_name за тими самими правилами (collation), що й WHERE у версії «до»,
 * тому результат ідентичний.
 */
function listStudents(PDO $pdo): array
{
    $students = $pdo->query(
        'SELECT s.id, s.name, s.group_name, s.average_grade, g.group_avg
         FROM students s
         JOIN (
             SELECT group_name, AVG(average_grade) AS group_avg
             FROM students
             GROUP BY group_name
         ) g ON g.group_name = s.group_name
         ORDER BY s.id'
    )->fetchAll();

    foreach ($students as &$s) {
        $s['id']            = (int)   $s['id'];
        $s['average_grade'] = (float) $s['average_grade'];
        $s['group_avg']     = round((float) $s['group_avg'], 2);
    }
    unset($s);

    return $students;
}

/**
 * topStudent() — студент із найвищим середнім балом серед усіх.
 * В OPTIMIZED-режимі результат кешується на CACHE_TTL секунд (див. маршрутизацію).
 */
function topStudent(PDO $pdo): ?array
{
    $top = $pdo->query(
        'SELECT id, name, group_name, average_grade
         FROM students
         ORDER BY average_grade DESC, id ASC
         LIMIT 1'
    )->fetch();

    if ($top === false) {
        return null;
    }

    $top['id']            = (int)   $top['id'];
    $top['average_grade'] = (float) $top['average_grade'];

    return $top;
}

function getStudent(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare(
        'SELECT id, name, group_name, average_grade FROM students WHERE id = :id'
    );
    $stmt->execute([':id' => $id]);
    $student = $stmt->fetch();

    if ($student === false) {
        sendError(404, "Студента з id={$id} не знайдено");
    }

    $student['id']            = (int)   $student['id'];
    $student['average_grade'] = (float) $student['average_grade'];

    sendSuccess(200, $student);
}

function createStudent(PDO $pdo): void
{
    $input = getInput();

    // Перевірка що поля є рядками, а не масивами
    foreach (['name', 'group_name', 'average_grade'] as $field) {
        if (!isset($input[$field])) {
            sendError(400, "Відсутнє обов'язкове поле: {$field}");
        }
        if (is_array($input[$field])) {
            sendError(400, "Поле {$field} має бути рядком, а не масивом");
        }
    }

    $name      = trim((string) $input['name']);
    $groupName = trim((string) $input['group_name']);

    // Валідація name
    if ($name === '') {
        sendError(400, "Відсутнє обов'язкове поле: name");
    }
    if (mb_strlen($name) < 2) {
        sendError(400, "Поле name надто коротке (мінімум 2 символи)");
    }
    if (mb_strlen($name) > 120) {
        sendError(400, "Поле name надто довге (максимум 120 символів)");
    }

    // Валідація group_name
    if ($groupName === '') {
        sendError(400, "Відсутнє обов'язкове поле: group_name");
    }
    if (mb_strlen($groupName) > 60) {
        sendError(400, "Поле group_name надто довге (максимум 60 символів)");
    }

    // Валідація average_grade
    $averageGrade = filter_var($input['average_grade'], FILTER_VALIDATE_FLOAT);
    if ($averageGrade === false) {
        sendError(400, "Поле average_grade має бути числом");
    }
    if ($averageGrade < 0 || $averageGrade > 100) {
        sendError(400, "Поле average_grade має бути в діапазоні 0–100");
    }
    // Те саме значення, що буде збережене в DECIMAL(5,2)
    $averageGrade = round($averageGrade, 2);

    $stmt = $pdo->prepare(
        'INSERT INTO students (name, group_name, average_grade)
         VALUES (:name, :group_name, :average_grade)'
    );
    $stmt->execute([
        ':name'          => $name,
        ':group_name'    => $groupName,
        ':average_grade' => $averageGrade,
    ]);

    $newId = (int) $pdo->lastInsertId();

    // Крок 6: явна інвалідація — новий студент може мати найвищий бал
    cacheForget('top_student');

    sendSuccess(201, [
        'id'            => $newId,
        'name'          => $name,
        'group_name'    => $groupName,
        'average_grade' => $averageGrade,
    ]);
}

function topStudentInGroup(PDO $pdo): void
{
    $input = getInput();

    if (!isset($input['group_name'])) {
        sendError(400, "Відсутнє обов'язкове поле: group_name");
    }
    if (is_array($input['group_name'])) {
        sendError(400, "Поле group_name має бути рядком, а не масивом");
    }

    $groupName = trim((string) $input['group_name']);

    if ($groupName === '') {
        sendError(400, "Відсутнє обов'язкове поле: group_name");
    }

    // Запит з фільтром за group_name — саме для нього індекс із кроку 4
    $stmt = $pdo->prepare(
        'SELECT id, name, group_name, average_grade
         FROM students
         WHERE group_name = :group_name
         ORDER BY average_grade DESC, id ASC
         LIMIT 1'
    );
    $stmt->execute([':group_name' => $groupName]);
    $top = $stmt->fetch();

    if ($top === false) {
        sendError(404, "Студентів у групі «{$groupName}» не знайдено");
    }

    $top['id']            = (int)   $top['id'];
    $top['average_grade'] = (float) $top['average_grade'];

    sendSuccess(200, $top);
}

// ════════════════════════════════════════════════════════════════════════════
//  ДОПОМІЖНІ ФУНКЦІЇ
// ════════════════════════════════════════════════════════════════════════════

function getInput(): array
{
    if (!empty($_POST)) {
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
}

function sendSuccess(int $code, mixed $data): void
{
    sendJson($code, ['success' => true, 'data' => $data]);
}

function sendError(int $code, string $message): void
{
    sendJson($code, ['success' => false, 'error' => $message]);
}

function sendJson(int $code, array $payload): void
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

    http_response_code($code);
    sendProfileHeaders(); // метрики рахуються вже після json_encode, але до відправки тіла
    echo $json;
    exit;
}
