<?php
// api_add.php — додає нового студента, повертає JSON зі створеним записом (201)

require_once 'db.php';

require_method('POST');

[$errors, $data] = validate_student(read_input());

if ($errors) {
    json_response(422, ['errors' => $errors]);
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO students (name, group_name, average_grade)
         VALUES (:name, :group_name, :average_grade)'
    );
    $stmt->execute([
        ':name'          => $data['name'],
        ':group_name'    => $data['group_name'],
        ':average_grade' => $data['average_grade'],
    ]);

    $student = find_student($pdo, (int)$pdo->lastInsertId());
    json_response(201, $student);

} catch (PDOException $e) {
    error_log('[practicum05] api_add: ' . $e->getMessage());
    json_response(500, ['error' => 'Внутрішня помилка сервера. Зверніться до адміністратора.']);
}
