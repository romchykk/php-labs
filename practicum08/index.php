<?php
/**
 * index.php — список студентів, фільтр за групою, форма зміни середнього балу
 * ПР №8, Варіант 11
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$pdo   = db();
$group = get_string('group');                       // масив у ?group[]= → порожній рядок
$page  = to_id($_GET['page'] ?? '1') ?? 1;
$offset = ($page - 1) * PER_PAGE;

// Крок 1: фільтр за group_name — лише через підготовлений запит (payload ' OR '1'='1 шукається як текст)
if ($group !== '') {
    $count = $pdo->prepare('SELECT COUNT(*) FROM students WHERE group_name = :group');
    $count->execute([':group' => $group]);
    $stmt = $pdo->prepare(
        'SELECT id, name, group_name, average_grade FROM students
         WHERE group_name = :group ORDER BY name, id LIMIT :limit OFFSET :offset'
    );
    $stmt->bindValue(':group', $group);
} else {
    $count = $pdo->query('SELECT COUNT(*) FROM students');
    $stmt = $pdo->prepare(
        'SELECT id, name, group_name, average_grade FROM students ORDER BY id LIMIT :limit OFFSET :offset'
    );
}
$total = (int) $count->fetchColumn();
$stmt->bindValue(':limit', PER_PAGE, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$students = $stmt->fetchAll();

$top = $pdo->query(
    'SELECT name, group_name, average_grade FROM students ORDER BY average_grade DESC, id ASC LIMIT 1'
)->fetch();

$pages   = max(1, (int) ceil($total / PER_PAGE));
$teacher = is_teacher();

render_header('Система обліку студентів/оцінок');
?>

<?php if ($top): ?>
<div class="top-box">
    Найкращий студент: <strong><?= e($top['name']) ?></strong> (<?= e($top['group_name']) ?>)
    — середній бал <strong><?= e(number_format((float) $top['average_grade'], 2)) ?></strong>
</div>
<?php endif; ?>

<form method="get" class="search">
    <input type="text" name="group" placeholder="Фільтр за групою" maxlength="<?= GROUP_MAX ?>"
           value="<?= e($group) ?>">
    <button type="submit" class="btn">Знайти</button>
    <?php if ($group !== ''): ?>
        <a href="index.php" class="btn btn-light">Скинути</a>
    <?php endif; ?>
</form>

<?php if ($teacher): ?>
    <p><a href="add.php" class="btn btn-add">+ Додати студента</a></p>
<?php elseif (!current_user()): ?>
    <p class="hint">Перегляд доступний усім. Змінювати оцінки може лише викладач — <a href="login.php">увійдіть</a>.</p>
<?php endif; ?>

<p class="hint">Знайдено: <?= $total ?>. Сторінка <?= $page ?> з <?= $pages ?>.</p>

<table>
    <thead>
    <tr>
        <th>ID</th><th>ПІБ</th><th>Група</th><th>Середній бал</th>
        <?php if ($teacher): ?><th>Дії</th><?php endif; ?>
    </tr>
    </thead>
    <tbody>
    <?php if (!$students): ?>
        <tr><td colspan="5" class="empty">Записів не знайдено</td></tr>
    <?php endif; ?>
    <?php foreach ($students as $s): ?>
        <tr>
            <td><?= (int) $s['id'] ?></td>
            <td><?= e($s['name']) ?></td>
            <td><?= e($s['group_name']) ?></td>
            <td>
                <?php if ($teacher): ?>
                    <!-- Крок 3: форма зміни average_grade з CSRF-токеном (CSRF-ціль варіанта 11) -->
                    <form method="post" action="grade.php" class="inline grade-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                        <input type="hidden" name="group" value="<?= e($group) ?>">
                        <input type="hidden" name="page" value="<?= $page ?>">
                        <input type="number" name="average_grade" step="0.01"
                               min="<?= GRADE_MIN ?>" max="<?= GRADE_MAX ?>"
                               value="<?= e($s['average_grade']) ?>" required>
                        <button type="submit" class="btn btn-small">Зберегти</button>
                    </form>
                <?php else: ?>
                    <?= e(number_format((float) $s['average_grade'], 2)) ?>
                <?php endif; ?>
            </td>
            <?php if ($teacher): ?>
            <td class="actions">
                <a href="edit.php?id=<?= (int) $s['id'] ?>" class="btn btn-edit">Редагувати</a>
                <!-- Крок 5: видалення лише POST-формою з токеном; ім'я — у data-атрибуті, а не в onclick -->
                <form method="post" action="delete.php" class="inline js-confirm-delete"
                      data-name="<?= e($s['name']) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                    <button type="submit" class="btn btn-del">Видалити</button>
                </form>
            </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php if ($pages > 1): ?>
<nav class="pager">
    <?php if ($page > 1): ?>
        <a href="?<?= e(http_build_query(['group' => $group, 'page' => $page - 1])) ?>">← Попередня</a>
    <?php endif; ?>
    <?php if ($page < $pages): ?>
        <a href="?<?= e(http_build_query(['group' => $group, 'page' => $page + 1])) ?>">Наступна →</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?php render_footer(); ?>
