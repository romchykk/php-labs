<?php
/**
 * grade.php — зміна середнього балу одного студента
 * ПР №8, Варіант 11:
 *   CSRF-ціль    — форма зміни average_grade (токен обов'язковий);
 *   незахищена дія — «масова зміна оцінок без перевірки прав»: тепер лише POST, лише
 *   викладач, лише з дійсним токеном, по одному студенту за запит, кожна зміна — у лог.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

require_post();                       // крок 5: не за посиланням
csrf_verify();                        // крок 3: без токена / зі старим токеном → 403
$user = require_role('teacher');      // права: студент або анонім → 403

$id = to_id(post_string('id'));
$errors = [];
$grade = validate_grade(post_string('average_grade'), $errors);   // крок 4: серверна валідація

if ($id === null) {
    fail(400, 'Невірний ідентифікатор студента.');
}
if ($errors) {
    fail(400, $errors['average_grade']);
}

$pdo  = db();
$stmt = $pdo->prepare('SELECT name, average_grade FROM students WHERE id = :id');
$stmt->execute([':id' => $id]);
$student = $stmt->fetch();
if ($student === false) {
    fail(404, 'Студента не знайдено.');
}

$upd = $pdo->prepare('UPDATE students SET average_grade = :grade WHERE id = :id');
$upd->execute([':grade' => $grade, ':id' => $id]);

// Журнал змін оцінок: хто, кому, з якого балу на який
error_log(sprintf('[practicum08][grade] %s змінив бал студента #%d: %s → %.2f',
    $user['login'], $id, $student['average_grade'], $grade));

flash(sprintf('Бал студента «%s» змінено на %.2f.', $student['name'], $grade));

$group = post_string('group') ?? '';
$page  = to_id(post_string('page')) ?? 1;
redirect('index.php?' . http_build_query(['group' => $group, 'page' => $page]));
