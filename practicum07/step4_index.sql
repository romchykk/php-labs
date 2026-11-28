-- ПР №7, крок 4: індекс на стовпець group_name (варіант 11)
-- Виконувати в phpMyAdmin (вкладка SQL) або в консольному клієнті mysql.

USE students_db;

-- 0. Перевірити наявні індекси. Якщо на group_name індекс УЖЕ є (наприклад,
--    зі schema.sql у ЛР6) — для чесної базової лінії видаліть його перед замірами «до»:
--    DROP INDEX <назва_індексу> ON students;
SHOW INDEX FROM students;

-- 1. План ДО індексу. Це запит із topStudentInGroup() (POST action=top).
--    Очікувано: type = ALL, rows ≈ кількість рядків у таблиці, Extra: Using where; Using filesort
EXPLAIN
SELECT id, name, group_name, average_grade
FROM students
WHERE group_name = 'ІП-31'
ORDER BY average_grade DESC, id ASC
LIMIT 1;

-- 2. Створити індекс
CREATE INDEX idx_students_group_name ON students (group_name);

-- 3. План ПІСЛЯ індексу.
--    Очікувано: type = ref, key = idx_students_group_name, rows ≈ кількість студентів у групі
EXPLAIN
SELECT id, name, group_name, average_grade
FROM students
WHERE group_name = 'ІП-31'
ORDER BY average_grade DESC, id ASC
LIMIT 1;
