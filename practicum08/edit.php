<?php
/**
 * edit.php — редагування студента (лише викладач, CSRF-токен, серверна валідація)
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$user = require_role('teacher');

$id = to_id($_SERVER['REQUEST_METHOD'] === 'POST' ? post_string('id') : ($_GET['id'] ?? null));
if ($id === null) {
    fail(400, 'Невірний ідентифікатор студента.');
}

$pdo  = db();
$stmt = $pdo->prepare('SELECT id, name, group_name, average_grade FROM students WHERE id = :id');
$stmt->execute([':id' => $id]);
$data = $stmt->fetch();
if ($data === false) {
    fail(404, 'Студента не знайдено.');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    [$clean, $errors] = validate_student(
        post_string('name'),
        post_string('group_name'),
        post_string('average_grade')
    );

    if (!$errors) {
        $upd = $pdo->prepare(
            'UPDATE students SET name = :name, group_name = :group_name, average_grade = :grade WHERE id = :id'
        );
        $upd->execute([
            ':name'       => $clean['name'],
            ':group_name' => $clean['group_name'],
            ':grade'      => $clean['average_grade'],
            ':id'         => $id,
        ]);
        error_log(sprintf('[practicum08][edit] %s змінив студента #%d (бал %s → %.2f)',
            $user['login'], $id, $data['average_grade'], $clean['average_grade']));
        flash(sprintf('Дані студента «%s» оновлено.', $clean['name']));
        redirect('index.php?' . http_build_query(['group' => $clean['group_name']]));
    }

    $data = [
        'id'            => $id,
        'name'          => post_string('name') ?? '',
        'group_name'    => post_string('group_name') ?? '',
        'average_grade' => post_string('average_grade') ?? '',
    ];
}

render_header('Редагувати студента #' . $id);
require __DIR__ . '/student_form.php';
render_footer();
