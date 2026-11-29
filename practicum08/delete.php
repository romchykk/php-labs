<?php
/**
 * delete.php — видалення студента
 * ПР №8, крок 5: лише POST (GET → 405), лише з CSRF-токеном, лише викладач.
 * У ПР №4 видалення виконувалося GET-посиланням delete.php?id=N із confirm() на JavaScript.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

require_post();
csrf_verify();
$user = require_role('teacher');

$id = to_id(post_string('id'));
if ($id === null) {
    fail(400, 'Невірний ідентифікатор студента.');
}

$pdo  = db();
$stmt = $pdo->prepare('SELECT name FROM students WHERE id = :id');
$stmt->execute([':id' => $id]);
$name = $stmt->fetchColumn();

if ($name === false) {
    flash('Студента не знайдено або вже видалено.');
    redirect('index.php');
}

$del = $pdo->prepare('DELETE FROM students WHERE id = :id');
$del->execute([':id' => $id]);

error_log(sprintf('[practicum08][delete] %s видалив студента #%d', $user['login'], $id));
flash(sprintf('Студента «%s» видалено.', $name));
redirect('index.php');
