<?php
// api_list.php — повертає список студентів у форматі JSON
// Підтримує фільтрацію за групою: ?q=ІП-31

require_once 'db.php';

require_method('GET');

// Масив у ?q[]= не призводить до помилки — просто ігнорується
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

try {
    if ($q !== '') {
        // Екрануємо спецсимволи LIKE, щоб '%' і '_' шукались буквально
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $stmt = $pdo->prepare(
            'SELECT id, name, group_name, average_grade
             FROM students
             WHERE group_name LIKE :q
             ORDER BY id'
        );
        $stmt->execute([':q' => $like]);
    } else {
        $stmt = $pdo->query(
            'SELECT id, name, group_name, average_grade
             FROM students
             ORDER BY id'
        );
    }

    json_response(200, $stmt->fetchAll());

} catch (PDOException $e) {
    // Текст винятку — лише в лог сервера, не клієнту
    error_log('[practicum05] api_list: ' . $e->getMessage());
    json_response(500, ['error' => 'Внутрішня помилка сервера. Зверніться до адміністратора.']);
}
