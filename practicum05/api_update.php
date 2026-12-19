<?php
// api_update.php — редагування запису студента (вимога варіанту №11)
// Приймає POST: id, name, group_name, average_grade.
// Повертає JSON з оновленим записом — клієнт оновлює лише цей рядок таблиці.

require_once 'db.php';

require_method('POST');

$input = read_input();

$rawId = str_field($input, 'id');
$id    = ($rawId !== null && ctype_digit($rawId)) ? (int)$rawId : 0;

[$errors, $data] = validate_student($input);

if ($id <= 0) {
    array_unshift($errors, 'Невірний ідентифікатор студента');
}

if ($errors) {
    json_response(422, ['errors' => $errors]);
}

try {
    if (find_student($pdo, $id) === null) {
        json_response(404, ['error' => 'Студента не знайдено']);
    }

    $stmt = $pdo->prepare(
        'UPDATE students
         SET name = :name, group_name = :group_name, average_grade = :average_grade
         WHERE id = :id'
    );
    $stmt->execute([
        ':name'          => $data['name'],
        ':group_name'    => $data['group_name'],
        ':average_grade' => $data['average_grade'],
        ':id'            => $id,
    ]);

    json_response(200, find_student($pdo, $id));

} catch (PDOException $e) {
    error_log('[practicum05] api_update: ' . $e->getMessage());
    json_response(500, ['error' => 'Внутрішня помилка сервера. Зверніться до адміністратора.']);
}
