# Практична робота №7 — Оптимізація серверних скриптів
**Варіант 11: Система обліку студентів/оцінок** (на основі API з ПР №6)

| Що за варіантом | Реалізація |
|---|---|
| Навантаження | `GET api.php?resource=students` |
| Індекс | `students.group_name` → `idx_students_group_name` |
| N+1 | середній бал групи для кожного студента (`listStudentsNPlusOne()`) → один запит із `GROUP BY group_name` + `JOIN` (`listStudents()`) |
| Кеш | `topStudent()` — студент із найвищим балом, `GET api.php?resource=students&action=top`, файловий кеш, TTL 60 с, інвалідація при створенні студента |

## Файли

- `api.php` — API з ПР №6 + обидві версії списку, `topStudent()`, метрики в заголовках відповіді
- `config.php` — підключення до БД; константа `OPTIMIZED` перемикає «до» / «після»
- `profiler.php` — лічильник SQL-запитів (обгортка над PDO) і вимірювання часу/пам'яті
- `cache.php` — файловий кеш із TTL
- `seed.php` — наповнення таблиці тестовими даними
- `step4_index.sql` — `EXPLAIN` до/після і `CREATE INDEX`
- `run_lab7.bat` — автоматично виконує всі заміри (кроки 1–7) і пише вивід у `lab7_results.txt`; допоміжні `lab7_prepare.php`, `lab7_index.php`, `lab7_mode.php`

Кожна відповідь API містить заголовки:
`X-SQL-Queries` (кількість SQL-запитів), `X-Exec-Time-Ms` (час виконання),
`X-Peak-Memory-MB` (`memory_get_peak_usage(true)`), `X-Peak-Memory-Used-MB` (`memory_get_peak_usage()`),
а для `action=top` ще `X-Cache: HIT/MISS`. Те саме пишеться в лог помилок PHP рядком `[profile] ...`.

## Порядок виконання

Команди наведено для XAMPP (Windows, PowerShell), проєкт у `C:\xampp\htdocs\php-labs\practicum07`.
У PowerShell пишіть саме `curl.exe`, бо `curl` там є псевдонімом іншої команди.

**0. Підготовка.**
```powershell
cd C:\xampp\htdocs\php-labs\practicum07
C:\xampp\php\php.exe seed.php 2000          # додати 2000 тестових студентів
```
У phpMyAdmin виконайте `SHOW INDEX FROM students;`. Якщо на `group_name` вже є індекс, видаліть його (`DROP INDEX ... ON students;`), інакше базова лінія буде нечесною.

**1–3. Базова лінія «до».** У `config.php` встановіть `define('OPTIMIZED', false);`.
```powershell
# час, пам'ять, кількість SQL-запитів (кроки 1 і 3)
curl.exe -s -D - -o NUL "http://localhost/php-labs/practicum07/api.php?resource=students"
# навантажувальний тест (крок 2); -s 120 — бо версія «до» може відповідати довше за стандартні 30 с
C:\xampp\apache\bin\ab.exe -s 120 -n 200 -c 20 "http://localhost/php-labs/practicum07/api.php?resource=students"
```
З виводу `ab` запишіть `Requests per second`, `Time per request` (mean) і `Failed requests`. Якщо з'явився рядок `Non-2xx responses`, сервер повертав помилки, і такі заміри не годяться.

**4. Індекс.** Виконайте `step4_index.sql` у phpMyAdmin і запишіть `type`/`rows` до і після.

**5–7. Версія «після».** У `config.php` встановіть `define('OPTIMIZED', true);` і повторіть ті самі `curl.exe` та `ab`.

Перевірка кешу (крок 6):
```powershell
curl.exe -s -D - -o NUL "http://localhost/php-labs/practicum07/api.php?resource=students&action=top"   # X-Cache: MISS, X-SQL-Queries: 1
curl.exe -s -D - -o NUL "http://localhost/php-labs/practicum07/api.php?resource=students&action=top"   # X-Cache: HIT,  X-SQL-Queries: 0
curl.exe -s -X POST -d "name=Test Student&group_name=TEST-1&average_grade=100" "http://localhost/php-labs/practicum07/api.php?resource=students"
curl.exe -s -D - -o NUL "http://localhost/php-labs/practicum07/api.php?resource=students&action=top"   # знову MISS: кеш скинуто
```

## Звіт «до / після»

Заміри 28.11.2026, XAMPP (Apache 2.4.58, PHP 8.2.12, MariaDB), Windows.
Тестові дані: 2010 студентів (~40 груп). Навантаження: `ab -n 200 -c 20`, `GET api.php?resource=students`.
Повний вивід усіх команд — у `lab7_results.txt` (згенеровано `run_lab7.bat`).

| Показник | До | Після |
|---|---|---|
| SQL-запитів на один HTTP-запит | 2011 | 1 |
| Час виконання (профайлер), мс | ~1170 (1180.21 / 1160.24) | ~12–31 (11.77 / 31.20) |
| Пікова пам'ять, МБ (`true` / `false`) | 4.00 / 1.721 | 4.00 / 1.776 |
| Requests per second | 3.47 | 34.59 |
| Time per request (mean), мс | 5764.76 | 578.13 |
| Time per request (across all concurrent), мс | 288.24 | 28.91 |
| Failed requests | 0 | 0 |
| Загальний час тесту, с | 57.65 | 5.78 |

`EXPLAIN` запиту з `WHERE group_name = 'ІП-31'`: до індексу `type = ALL, key = NULL, rows = 2009`
(повне сканування таблиці); після `CREATE INDEX idx_students_group_name` — `type = ref,
key = idx_students_group_name, rows = 48` (переглядаються лише рядки однієї групи).

Кеш `topStudent()` (`action=top`): 1-й запит — `X-Cache: MISS`, 1 SQL-запит, 27.53 мс;
2-й — `X-Cache: HIT`, 0 SQL-запитів, 0.39 мс; після POST нового студента — знову `MISS`
(кеш скинуто явно через `cacheForget()`), інакше він природно застаріває за TTL 60 с.

Пам'ять майже не змінилася: в обох версіях у пам'ять завантажується той самий масив із 2010 студентів,
а `true`-значення округлюється PHP до блоків по 2 МБ.

**Пояснення:** версія «до» виконувала окремий SQL-запит середнього балу групи для кожного студента
(N+1 — 2011 запитів на один HTTP-запит), і кожен такий запит без індексу сканував усю таблицю;
після заміни на один запит із `GROUP BY` + `JOIN` залишився 1 запит, тому час обробки впав
приблизно в 50–100 разів, а пропускна здатність під навантаженням зросла в ~10 разів
(далі її обмежує вже передавання ~220 КБ JSON на кожну відповідь).
