<?php
/**
 * student_form.php — спільна форма для add.php / edit.php
 * Очікує змінні $data (поточні значення) і $errors (помилки валідації).
 * Атрибути required/maxlength/min/max — лише підказка браузеру; перевіряє сервер (validate_student).
 */

if (!defined('DB_NAME')) {   // прямий запит до шаблону → 404 без помилок PHP
    http_response_code(404);
    exit;
}
?>
<?php if ($errors): ?>
    <div class="error">
        <?php foreach ($errors as $message): ?>
            <p><?= e($message) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" class="card">
    <?= csrf_field() ?>
    <?php if (isset($data['id'])): ?>
        <input type="hidden" name="id" value="<?= (int) $data['id'] ?>">
    <?php endif; ?>

    <label for="name">ПІБ студента</label>
    <input type="text" id="name" name="name" maxlength="<?= NAME_MAX ?>" required
           value="<?= e($data['name']) ?>">

    <label for="group_name">Група</label>
    <input type="text" id="group_name" name="group_name" maxlength="<?= GROUP_MAX ?>" required
           value="<?= e($data['group_name']) ?>">

    <label for="average_grade">Середній бал (<?= GRADE_MIN ?>–<?= GRADE_MAX ?>)</label>
    <input type="number" id="average_grade" name="average_grade" step="0.01"
           min="<?= GRADE_MIN ?>" max="<?= GRADE_MAX ?>" required
           value="<?= e($data['average_grade']) ?>">

    <button type="submit" class="btn btn-add">Зберегти</button>
    <a href="index.php" class="btn btn-light">Скасувати</a>
</form>
