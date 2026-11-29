# Практична робота №8 — Безпека PHP-застосунків
**Варіант 11: Система обліку студентів/оцінок** (фінальний практикум)

Аудит проведено на всьому застосунку (практикуми №1–7). Знайдені вразливості усунено у фінальній версії
`practicum08` — вебінтерфейсі над тією самою базою `students_db`, що й ПР №5–7. Попередні практикуми
залишено без змін як стан «до»: на них показано, що payload-и справді спрацьовують.

| Ціль варіанта 11 | Де перевірено «до» | Результат «до» | Після (ПР №8) |
|---|---|---|---|
| SQL-ін'єкція: фільтр за `group_name` | ПР4 `index.php?group=`, ПР5 `api_list.php?q=` | не вразливо (уже `prepare()`) | `prepare()` + `ATTR_EMULATE_PREPARES=false` |
| XSS: поле `name` | ПР4 `index.php`, ПР5 `script.js` | **вразливо**: `onclick` кнопки «Видалити» в ПР4 | `e()` усюди, ім'я в `data-name`, CSP без інлайн-JS |
| CSRF: форма зміни `average_grade` | ПР4 `add/edit.php`, ПР5 `api_update.php` | **вразливо**: токена немає ніде | токен у сесії, без нього 403 |
| Масова зміна оцінок без перевірки прав | ПР5 `api_update.php` | **вразливо**: будь-хто змінює бал будь-кому в циклі | вхід, роль `teacher`, POST + токен, журнал змін |
| Видалення через GET | ПР4 `delete.php?id=N` | **вразливо**: тільки `confirm()` | лише POST-форма з токеном, GET → 405 |
| Серверна валідація | ПР4 `add.php` | **вразливо**: `name[]=x` → Fatal error; 150 символів мовчки обрізано | `validate_student()`, помилки у формі |
| Сирі помилки PHP/PDO | ПР4 (XAMPP `display_errors=On`) | **вразливо**: стек виклику і шлях до файлу на сторінці | `display_errors=0`, лог + загальне повідомлення |

Повний вивід перевірок: `lab8_results.txt` (згенеровано `run_lab8.bat` → `lab8_tests.php`).

## Запуск

1. У XAMPP запустіть Apache і MySQL.
2. Один раз створіть користувачів: `C:\xampp\php\php.exe setup.php`
   (`run_lab8.bat` робить це сам).
3. Відкрийте http://localhost/php-labs/practicum08/

| Логін | Пароль | Роль |
|---|---|---|
| `teacher` | `Teacher2026!` | викладач: додає, редагує, видаляє, змінює бали |
| `student` | `Student2026!` | студент: лише перегляд |

Перевірка всіх payload-ів «до» і «після» одним запуском — `run_lab8.bat`. Тестові записи мають групу
`XSS-TEST` і видаляються наприкінці.

## Файли

- `config.php` — БД, вимкнення `display_errors`, глобальний обробник винятків, сесія з `HttpOnly`/`SameSite`, захисні заголовки (CSP, `X-Frame-Options`)
- `security.php` — `e()`, `csrf_field()`/`csrf_verify()`, `require_post()`, `require_role()`, `validate_student()`, `fail()`
- `index.php` — список, фільтр за групою, форма зміни балу, кнопки «Редагувати»/«Видалити»
- `grade.php` — зміна `average_grade` (CSRF-ціль варіанта)
- `add.php`, `edit.php`, `student_form.php`, `delete.php` — CRUD
- `login.php`, `logout.php`, `setup.php` — користувачі й ролі
- `app.js` — `confirm()` перед видаленням без інлайн-JavaScript
- `lab8_tests.php`, `run_lab8.bat`, `lab8_results.txt` — перевірка payload-ами

## Звіт «до / після»

### 1. SQL-ін'єкція — фільтр за `group_name`

**Payload:** `' OR '1'='1` у `practicum04/index.php?group=`, `practicum05/api_list.php?q=`, `practicum08/index.php?group=`.

**До:** не вразливо. ПР4 повертає «Записів не знайдено», ПР5 — `[]`: `findByGroup()` і `api_list.php` уже
використовують підготовлені запити (у ПР5 ще й `%`/`_` екрановано для `LIKE`). Конкатенації `$_GET`/`$_POST`
у SQL не знайдено в жодному файлі ПР №4–7 (зокрема в кешованих запитах ПР №7).

**Після:** «Знайдено: 0». Підготовлені запити збережено, а емуляцію вимкнено, тож параметри передаються в MySQL окремо від тексту запиту:

```php
PDO::ATTR_EMULATE_PREPARES => false,
// ...
$stmt = $pdo->prepare('SELECT id, name, group_name, average_grade FROM students
                       WHERE group_name = :group ORDER BY name, id LIMIT :limit OFFSET :offset');
$stmt->bindValue(':group', $group);
```

### 2. XSS — поле `name`

**Payload-и:** `<script>alert(1)</script>`, `x'),alert(document.cookie),('`, `<img src=x onerror=alert(1)>`.

**До:** у таблиці ПР4 ім'я екрановано (`&lt;script&gt;`), у ПР5 — функцією `escHtml()`. Але кнопка
«Видалити» в ПР4 вразлива:

```php
<a href="delete.php?id=..." onclick="return confirm('Видалити студента «<?= htmlspecialchars($s['name'], ENT_QUOTES) ?>»?')">
```

У HTML потрапляє `confirm('Видалити студента «x&#039;),alert(document.cookie),(&#039;»?')`. Браузер
розкодовує `&#039;` в атрибуті назад у `'` ще до запуску JavaScript, тож виконується
`confirm('…x'),alert(document.cookie),('…')`. `htmlspecialchars()` захищає HTML, але не JavaScript-рядок усередині атрибута.

**Після:** інлайн-JavaScript прибрано. Ім'я лежить у `data-name` і читається як текст:

```php
<form method="post" action="delete.php" class="inline js-confirm-delete" data-name="<?= e($s['name']) ?>">
```
```js
form.addEventListener('submit', function (event) {
    if (!window.confirm('Видалити студента «' + form.dataset.name + '»?')) event.preventDefault();
});
```

Увесь вивід іде через `e()` = `htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. Додатково
заголовок `Content-Security-Policy: script-src 'self'` забороняє браузеру виконувати будь-які інлайн-скрипти,
а cookie сесії має `HttpOnly`, тож `document.cookie` її не бачить.

### 3. CSRF — форма зміни `average_grade`

**Payload:** POST-запит «зі стороннього сайту» без cookie і без токена; із сесією, але без токена; зі старим токеном.

**До:** `practicum04/add.php` → HTTP 302, запис створено; `practicum05/api_update.php` → HTTP 200, бал змінено.

**Після:** усі три варіанти → **403 «Недійсний CSRF-токен»**; з дійсним токеном → 303, бал змінено.

```php
function csrf_verify(): void
{
    $sent     = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || $sent === '' || !is_string($expected) || $expected === ''
        || !hash_equals($expected, $sent)) {
        fail(403, 'Недійсний CSRF-токен. Оновіть сторінку й спробуйте ще раз.');
    }
}
```

Перевірки на порожній рядок обов'язкові: `hash_equals('', '')` повертає `true`. Без них запит без токена
проходив одразу після входу, поки токен ще не видано (це виявила перша прогонка тестів). Після входу й
виходу викликається `session_regenerate_id(true)` і токен видається заново, тому старий токен недійсний.

### 4. Незахищена дія варіанта: масова зміна оцінок без перевірки прав

**До:** `api_update.php` не знає, хто надсилає запит. Тест створив 3 записи й у циклі виставив кожному
бал 0 — усі відповіді HTTP 200.

**Після:** зміна балу дозволена лише викладачу, лише POST, лише з дійсним токеном, по одному студенту
за запит; кожна зміна пишеться в лог. Студент зі своїм дійсним токеном отримує
**403 «Недостатньо прав»**.

```php
require_post();                     // не за посиланням
csrf_verify();                      // не з чужого сайту
$user = require_role('teacher');    // не студент і не анонім
// ...
error_log(sprintf('[practicum08][grade] %s змінив бал студента #%d: %s → %.2f', $user['login'], $id, $old, $grade));
```

### 5. Видалення через GET

**До:** `GET practicum04/delete.php?id=N` → 302, запис видалено (3 з 3). `confirm()` працює лише в браузері
після кліку, тож краулер, `<img src="…/delete.php?id=5">` на чужій сторінці або curl його обходять.

**Після:** `GET delete.php?id=N` → **405, Allow: POST**. Видалення лише POST-формою з токеном від викладача.
`confirm()` залишено як зручність для користувача: це не захист, справжній захист — POST + CSRF-токен + права на сервері.

### 6. Валідація форм і обробка помилок

| Запит до `add.php` | ПР №4 (до) | ПР №8 (після) |
|---|---|---|
| `name[]=x` | `Fatal error: Uncaught TypeError: trim()… in C:\xampp\htdocs\…\add.php:10 Stack trace…` | «ПІБ є обов'язковим.» |
| без поля `name` (curl) | — | «ПІБ є обов'язковим.» |
| ім'я зі 150 символів | 302: збережено, MySQL обрізав до 100 | «ПІБ має містити від 2 до 120 символів.» |
| `average_grade = -1 / -5` | «від 0 до 5» (перевірка була) | «від 0 до 100» |
| `average_grade = abc` | — | «від 0 до 100» |
| `group_name = <b>x</b>` | — | «лише літери, цифри, дефіс і пробіл» |

Після всіх некоректних запитів кількість тестових записів не змінилася (5 → 5).

Помилки: `display_errors = 0`, `set_exception_handler()` пише деталі в `error_log()` і показує
«Внутрішня помилка сервера». Серед 30 відповідей ПР №8 у тесті жодна не містить `Fatal error`,
`PDOException`, `SQLSTATE` чи `Warning`. Прямий запит до шаблону `student_form.php` → 404 з порожнім тілом.
API ПР №5–7 уже повертали лише загальне повідомлення про помилку.

## Крок 8. Застосунок цілком

| Практикум | Що реалізовано | Зв'язок із ПР №8 |
|---|---|---|
| №1–3 | синтаксис PHP, форми й валідація, ООП-класи (`Student`, `Gradebook`) | статичні дані, введення користувача не зберігається |
| №4 | CRUD через PDO (`index/add/edit/delete.php`) | інтерфейс перенесено в ПР №8 і захищено |
| №5 | AJAX-список, пошук за групою, зміна балу (`api_update.php`) | зміну балу перенесено в `grade.php` з правами й токеном |
| №6 | REST-подібний `api.php` з JSON-помилками | та сама БД `students_db` |
| №7 | профілювання, індекс `group_name`, N+1 → `GROUP BY`, кеш `topStudent()` | той самий індекс прискорює фільтр ПР №8 |
| №8 | аудит SQLi/XSS/CSRF, ролі, POST-only дії, обробка помилок | — |

ПР №4 працює з окремою базою `practicum4` і шкалою балів 0–5, а ПР №5–8 — з `students_db` і шкалою 0–100.
У ПР №8 інтерфейс ПР №4 переведено на спільну базу.

Тези виступу (3–5 хв): домен і структура БД → CRUD на PDO (ПР4) → AJAX і API (ПР5–6) → оптимізація: N+1, індекс,
кеш, RPS 3.47 → 34.59 (ПР7) → безпека: SQLi не знайдено, знайдено й усунено XSS в `onclick`, відсутність CSRF,
масову зміну оцінок без прав, видалення через GET і витік сирих помилок (ПР8).
