<?php
/**
 * login.php — вхід (сесія). Ролі: teacher — змінює оцінки; student — лише перегляд.
 * Облікові записи створює setup.php (паролі зберігаються як password_hash).
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$error = null;
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $login    = post_string('login') ?? '';
    $password = $_POST['password'] ?? '';

    $user = false;
    if ($login !== '' && is_string($password) && $password !== '') {
        $stmt = db()->prepare('SELECT id, login, password_hash, role FROM users WHERE login = :login');
        $stmt->execute([':login' => $login]);
        $user = $stmt->fetch();
    }

    if ($user !== false && password_verify($password, $user['password_hash'])) {
        regenerate_session();   // захист від фіксації сесії; старий CSRF-токен більше не діє
        $_SESSION['user'] = ['id' => (int) $user['id'], 'login' => $user['login'], 'role' => $user['role']];
        flash('Вітаємо, ' . $user['login'] . '!');
        redirect('index.php');
    }

    error_log(sprintf('[practicum08][login] невдала спроба входу «%s» з %s', $login, $_SERVER['REMOTE_ADDR'] ?? ''));
    $error = 'Невірний логін або пароль.';   // не уточнюємо, що саме неправильно
}

render_header('Вхід');
?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

<form method="post" class="card">
    <?= csrf_field() ?>
    <label for="login">Логін</label>
    <input type="text" id="login" name="login" maxlength="50" required value="<?= e($login) ?>">

    <label for="password">Пароль</label>
    <input type="password" id="password" name="password" required>

    <button type="submit" class="btn btn-add">Увійти</button>
</form>
<?php render_footer(); ?>
