-- schema.sql — база та таблиця для практичної роботи №6 (варіант 11)
-- Виконати один раз у phpMyAdmin (вкладка SQL) або: mysql -u root < schema.sql
-- Межі полів узгоджені з валідацією в api.php:
--   name ≤ 120 символів, group_name ≤ 60, average_grade 0.00–100.00

CREATE DATABASE IF NOT EXISTS students_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE students_db;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS students (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120)  NOT NULL,
    group_name    VARCHAR(60)   NOT NULL,
    average_grade DECIMAL(5, 2) NOT NULL DEFAULT 0.00,
    created_at    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Якщо таблиця вже існувала з вужчими типами (DECIMAL(4,2) не вміщує 100.00,
-- VARCHAR(100)/VARCHAR(50) не вміщують дозволені API довжини) — розширюємо:
ALTER TABLE students
    MODIFY name          VARCHAR(120)  NOT NULL,
    MODIFY group_name    VARCHAR(60)   NOT NULL,
    MODIFY average_grade DECIMAL(5, 2) NOT NULL DEFAULT 0.00;

-- Тестові дані (лише в порожню таблицю — повторний запуск безпечний)
INSERT INTO students (name, group_name, average_grade)
SELECT * FROM (
    SELECT 'Олена Мельник'     AS name, 'ІП-31' AS group_name, 94.50 AS average_grade UNION ALL
    SELECT 'Дмитро Коваль',    'ІП-31', 78.00 UNION ALL
    SELECT 'Аліна Шевченко',   'КН-32', 88.75 UNION ALL
    SELECT 'Богдан Лисенко',   'КН-32', 65.20 UNION ALL
    SELECT 'Марія Бондаренко', 'ІБ-33', 91.00 UNION ALL
    SELECT 'Тарас Гриценко',   'ІБ-33', 55.80
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM students);
