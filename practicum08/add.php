<?php
/**
 * add.php — додавання студента (лише викладач, CSRF-токен, серверна валідація)
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

require_role('teacher');

$data   = ['name' => '', 'group_name' => '', 'average_grade' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    [$clean, $errors] = validate_student(
        post_string('name'),
        post_string('group_name'),
        post_string('average_grade')
    );

    if (!$errors) {
        $stmt = db()->prepare(
            'INSERT INTO students (name, group_name, average_grade) VALUES (:name, :group_name, :grade)'
        );
        $stmt->execute([
            ':name'       => $clean['name'],
            ':group_name' => $clean['group_name'],
            ':grade'      => $clean['average_grade'],
        ]);
        flash(sprintf('Студента «%s» додано.', $clean['name']));
        redirect('index.php?' . http_build_query(['group' => $clean['group_name']]));
    }

    // Повертаємо введене у форму (екранується при виводі)
    $data = [
        'name'          => post_string('name') ?? '',
        'group_name'    => post_string('group_name') ?? '',
        'average_grade' => post_string('average_grade') ?? '',
    ];
}

render_header('Додати студента');
require __DIR__ . '/student_form.php';
render_footer();
