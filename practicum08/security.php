<?php
/**
 * security.php — спільні захисні функції (ПР №8)
 *
 *  e()             — екранування виводу в HTML (крок 2, XSS)
 *  csrf_*()        — CSRF-токен у сесії (крок 3)
 *  require_post()  — дії, що змінюють дані, лише через POST (крок 5)
 *  require_role()  — перевірка прав (незахищена дія варіанта 11)
 *  post_string()   — читання полів форми лише як рядків (крок 4)
 *  fail()          — загальне повідомлення про помилку без деталей (крок 6)
 */

declare(strict_types=1);

// ─── XSS ────────────────────────────────────────────────────────────────────

/** Екранує значення для виводу в HTML-текст і в атрибути (лапки теж). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── CSRF ───────────────────────────────────────────────────────────────────

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Запит без токена, зі старим або чужим токеном → 403, дія не виконується. */
function csrf_verify(): void
{
    $sent     = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    // Порожній токен у сесії (ще не видавався) або в запиті — завжди відмова:
    // hash_equals('', '') повертає true, тому без цієї перевірки запит без токена пройшов би
    if (!is_string($sent) || $sent === '' || !is_string($expected) || $expected === ''
        || !hash_equals($expected, $sent)) {
        error_log(sprintf('[practicum08][csrf] відхилено %s %s з %s',
            $_SERVER['REQUEST_METHOD'] ?? '', $_SERVER['REQUEST_URI'] ?? '', $_SERVER['REMOTE_ADDR'] ?? ''));
        fail(403, 'Недійсний CSRF-токен. Оновіть сторінку й спробуйте ще раз.');
    }
}

/** Після входу/виходу — новий ідентифікатор сесії й новий токен (старий стає недійсним). */
function regenerate_session(): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
}

// ─── Метод запиту ───────────────────────────────────────────────────────────

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        fail(405, 'Ця дія виконується лише через форму (POST), а не за посиланням.');
    }
}

// ─── Автентифікація та права ────────────────────────────────────────────────

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

/** Дія дозволена лише користувачу з указаною роллю (оцінки змінює лише викладач). */
function require_role(string $role): array
{
    $user = current_user();
    if ($user === null) {
        fail(403, 'Увійдіть до системи, щоб виконати цю дію.');
    }
    if ($user['role'] !== $role) {
        error_log(sprintf('[practicum08][access] користувач %s (%s) без прав на %s',
            $user['login'], $user['role'], $_SERVER['REQUEST_URI'] ?? ''));
        fail(403, 'Недостатньо прав: змінювати дані студентів може лише викладач.');
    }
    return $user;
}

function is_teacher(): bool
{
    return (current_user()['role'] ?? null) === 'teacher';
}

// ─── Введення ───────────────────────────────────────────────────────────────

/** Поле форми як рядок; масив (name[]=x) або відсутнє поле → null, без фатальної помилки. */
function post_string(string $key): ?string
{
    $value = $_POST[$key] ?? null;
    return is_string($value) ? trim($value) : null;
}

function get_string(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Додатне ціле з рядка або null. */
function to_id(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

/**
 * Серверна валідація студента (крок 4). Повертає [дані, помилки].
 * HTML-атрибути required/min/max — лише зручність, сервер перевіряє все сам.
 */
function validate_student(?string $name, ?string $group, ?string $grade): array
{
    $errors = [];

    if ($name === null || $name === '') {
        $errors['name'] = "ПІБ є обов'язковим.";
    } elseif (mb_strlen($name) < NAME_MIN || mb_strlen($name) > NAME_MAX) {
        $errors['name'] = sprintf('ПІБ має містити від %d до %d символів.', NAME_MIN, NAME_MAX);
    }

    if ($group === null || $group === '') {
        $errors['group_name'] = "Група є обов'язковою.";
    } elseif (mb_strlen($group) > GROUP_MAX) {
        $errors['group_name'] = sprintf('Назва групи — не більше %d символів.', GROUP_MAX);
    } elseif (!preg_match('/^[\p{L}\p{N}\- ]+$/u', $group)) {
        $errors['group_name'] = 'Група може містити лише літери, цифри, дефіс і пробіл.';
    }

    $gradeValue = validate_grade($grade, $errors);

    return [['name' => $name, 'group_name' => $group, 'average_grade' => $gradeValue], $errors];
}

function validate_grade(?string $grade, array &$errors): ?float
{
    if ($grade === null || $grade === '') {
        $errors['average_grade'] = "Середній бал є обов'язковим.";
        return null;
    }
    $value = filter_var(str_replace(',', '.', $grade), FILTER_VALIDATE_FLOAT);
    if ($value === false || $value < GRADE_MIN || $value > GRADE_MAX) {
        $errors['average_grade'] = sprintf('Середній бал має бути числом від %d до %d.', GRADE_MIN, GRADE_MAX);
        return null;
    }
    return round($value, 2);
}

// ─── Повідомлення та вивід ──────────────────────────────────────────────────

function flash(?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $stored = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_string($stored) ? $stored : null;
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

/** Загальне повідомлення про помилку з потрібним HTTP-кодом. */
function fail(int $code, string $message): never
{
    http_response_code($code);
    render_header('Помилка');
    echo '<p class="error">' . e($message) . '</p><p><a href="index.php">← До списку</a></p>';
    render_footer();
    exit;
}

function render_header(string $title): void
{
    header('Content-Type: text/html; charset=utf-8');
    $user = current_user();
    ?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <title><?= e($title) ?> — Облік студентів</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="top">
    <a href="index.php" class="brand">Облік студентів/оцінок</a>
    <?php if ($user): ?>
        <span class="who"><?= e($user['login']) ?> (<?= $user['role'] === 'teacher' ? 'викладач' : 'студент' ?>)</span>
        <form method="post" action="logout.php" class="inline">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-light">Вийти</button>
        </form>
    <?php else: ?>
        <a href="login.php" class="btn btn-light">Увійти</a>
    <?php endif; ?>
</header>
<main>
<h1><?= e($title) ?></h1>
<?php
    $msg = flash();
    if ($msg !== null) {
        echo '<p class="msg-ok">' . e($msg) . '</p>';
    }
}

function render_footer(): void
{
    echo "</main>\n<script src=\"app.js\"></script>\n</body>\n</html>\n";
}
