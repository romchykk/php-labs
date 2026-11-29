<?php
/**
 * lab8_tests.php — перевірка вразливостей «до» (ПР №4, №5) і «після» (ПР №8) payload-ами
 *
 * Запуск (Apache і MySQL мають працювати):
 *   C:\xampp\php\php.exe lab8_tests.php > lab8_results.txt
 *
 * Усі тестові записи мають групу XSS-TEST і видаляються наприкінці.
 * Запити надсилаються «як зі стороннього сайту»: без браузера, без cookie, без токена.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const BASE       = 'http://localhost/php-labs';
const TEST_GROUP = 'XSS-TEST';
const PAYLOAD_SCRIPT  = '<script>alert(1)</script>';
const PAYLOAD_ONCLICK = "x'),alert(document.cookie),('";
const PAYLOAD_IMG     = '<img src=x onerror=alert(1)>';
const PAYLOAD_SQLI    = "' OR '1'='1";

final class Client
{
    private array $cookies = [];

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $data): array
    {
        return $this->request('POST', $path, http_build_query($data));
    }

    private function request(string $method, string $path, string $content = ''): array
    {
        $headers = ['Connection: close'];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) {
                $pairs[] = $k . '=' . $v;
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $ctx = stream_context_create(['http' => [
            'method'          => $method,
            'header'          => implode("\r\n", $headers),
            'content'         => $content,
            'ignore_errors'   => true,
            'follow_location' => 0,
            'timeout'         => 30,
        ]]);
        $body = @file_get_contents(BASE . $path, false, $ctx);
        $raw  = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);

        $status = 0;
        $out = [];
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
                $out = [];
                continue;
            }
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $out[strtolower(trim($name))][] = trim($value);
            if (strtolower(trim($name)) === 'set-cookie' && preg_match('/^([^=;]+)=([^;]*)/', trim($value), $c)) {
                $this->cookies[$c[1]] = $c[2];
            }
        }
        return ['status' => $status, 'headers' => $out, 'body' => (string) $body];
    }
}

// ─── Допоміжне ──────────────────────────────────────────────────────────────

$p08Bodies = [];

function title(string $text): void
{
    echo "\n" . str_repeat('=', 78) . "\n" . $text . "\n" . str_repeat('=', 78) . "\n";
}

function check(string $label, bool $vulnerable, string $evidence): void
{
    printf("%-12s %s\n", $vulnerable ? '[ВРАЗЛИВО]' : '[ЗАХИЩЕНО]', $label);
    foreach (explode("\n", trim($evidence)) as $line) {
        echo '             ' . $line . "\n";
    }
}

function info(string $text): void
{
    echo '             ' . $text . "\n";
}

function header_of(array $r, string $name): string
{
    return implode(', ', $r['headers'][strtolower($name)] ?? []);
}

function line_with(string $body, string $needle): string
{
    foreach (preg_split('/\R/', $body) as $line) {
        if (str_contains($line, $needle)) {
            $line = trim($line);
            return mb_strlen($line) > 170 ? mb_substr($line, 0, 170) . '…' : $line;
        }
    }
    return '(рядок не знайдено)';
}

function plain(string $html, int $len = 220): string
{
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($html)));
    return mb_strlen($text) > $len ? mb_substr($text, 0, $len) . '…' : $text;
}

function raw_error(string $body): bool
{
    return (bool) preg_match('/Fatal error|Uncaught|PDOException|Stack trace|Warning:|Notice:|SQLSTATE/i', $body);
}

function token(array $r): string
{
    return preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $r['body'], $m) ? $m[1] : '';
}

function p08(array $r): array
{
    global $p08Bodies;
    $p08Bodies[] = $r['body'];
    return $r;
}

echo 'ПР №8 — перевірка вразливостей, ' . date('d.m.Y H:i:s') . "\n";
echo 'Payload-и: SQLi «' . PAYLOAD_SQLI . '», XSS «' . PAYLOAD_SCRIPT . '», «' . PAYLOAD_ONCLICK . '», «' . PAYLOAD_IMG . "»\n";

// ════════════════════════════════════════════════════════════════════════════
title('ДО: практикум №4 (HTML-форми, PDO) — http://localhost/php-labs/practicum04/');
// ════════════════════════════════════════════════════════════════════════════
$a = new Client(); // «сторонній сайт»: жодних cookie й токенів

$r = $a->get('/practicum04/index.php?group=' . rawurlencode(PAYLOAD_SQLI));
if ($r['status'] !== 200 || raw_error($r['body'])) {
    check('ПР4 не відкривається', true, "HTTP {$r['status']}: " . plain($r['body']));
} else {
    $found = !str_contains($r['body'], 'Записів не знайдено');
    check('1. SQLi у фільтрі за групою: index.php?group=' . PAYLOAD_SQLI, $found,
        $found ? 'Payload повернув записи — фільтр уразливий'
               : "Відповідь: «Записів не знайдено» — findByGroup() використовує prepare(), payload шукається як текст");
}

// XSS + CSRF: додаємо записи POST-запитом без cookie і без токена
$r1 = $a->post('/practicum04/add.php', ['name' => PAYLOAD_SCRIPT, 'group_name' => TEST_GROUP, 'average_grade' => '4']);
$r2 = $a->post('/practicum04/add.php', ['name' => PAYLOAD_ONCLICK, 'group_name' => TEST_GROUP, 'average_grade' => '4']);
check('3. CSRF: POST add.php без cookie і без токена', in_array($r1['status'], [302, 303], true),
    "HTTP {$r1['status']} → Location: " . urldecode(header_of($r1, 'location')) . "\nЗапис створено: сервер не перевіряє, звідки прийшов запит");

$list = $a->get('/practicum04/index.php?group=' . rawurlencode(TEST_GROUP));
check('2a. XSS у <td> (name = ' . PAYLOAD_SCRIPT . ')', str_contains($list['body'], PAYLOAD_SCRIPT),
    'HTML: ' . line_with($list['body'], 'alert(1)'));
$onclick = str_contains($list['body'], "confirm('Видалити студента «x&#039;),alert(document.cookie),(&#039;»?')");
check('2b. XSS в onclick кнопки «Видалити» (name = ' . PAYLOAD_ONCLICK . ')', $onclick,
    'HTML: ' . line_with($list['body'], "confirm('Видалити студента «x&#039;") . "\n"
    . "Браузер декодує &#039; в атрибуті назад у ' → виконується confirm('…x'),alert(document.cookie),('…')");

// Валідація / обробка помилок
$r = $a->post('/practicum04/add.php', ['name' => ['x'], 'group_name' => TEST_GROUP, 'average_grade' => '4']);
check('4a. Валідація: name[]=x (масив замість рядка)', raw_error($r['body']) || $r['status'] >= 500,
    "HTTP {$r['status']}: " . plain($r['body']));
$r = $a->post('/practicum04/add.php', ['name' => str_repeat('Я', 150), 'group_name' => TEST_GROUP, 'average_grade' => '4']);
$saved = in_array($r['status'], [302, 303], true);
check('4b. Валідація: ім\'я зі 150 символів (стовпець VARCHAR(100))', $saved || raw_error($r['body']) || $r['status'] >= 500,
    $saved ? "HTTP {$r['status']}: запис прийнято без перевірки довжини — MySQL мовчки обрізав ім'я до 100 символів"
           : "HTTP {$r['status']}: " . plain($r['body']));
$r = $a->post('/practicum04/add.php', ['name' => 'Тест', 'group_name' => TEST_GROUP, 'average_grade' => '-1']);
preg_match('/<div class="error">(.*?)<\/div>/s', $r['body'], $em);
check('4c. Валідація: average_grade = -1', !str_contains($r['body'], 'від 0 до 5'),
    "HTTP {$r['status']}, повідомлення: " . plain($em[1] ?? $r['body'], 120));

// Видалення GET-посиланням (і прибирання тестових записів)
$list = $a->get('/practicum04/index.php?group=' . rawurlencode(TEST_GROUP));
preg_match_all('/delete\.php\?id=(\d+)/', $list['body'], $m);
$ids = array_unique($m[1]);
$deleted = 0;
foreach ($ids as $id) {
    $r = $a->get('/practicum04/delete.php?id=' . $id);
    if (in_array($r['status'], [302, 303], true)) {
        $deleted++;
    }
}
check('5. Видалення GET-посиланням delete.php?id=N (без підтвердження й токена)', $deleted > 0,
    'Видалено ' . $deleted . ' з ' . count($ids) . ' тестових записів простим GET-запитом; confirm() у браузері тут не діє');

// ════════════════════════════════════════════════════════════════════════════
title('ДО: практикум №5 (AJAX + api_update.php — зміна average_grade)');
// ════════════════════════════════════════════════════════════════════════════
$r = $a->get('/practicum05/api_list.php?q=' . rawurlencode(PAYLOAD_SQLI));
$json = json_decode($r['body'], true);
check('1. SQLi: api_list.php?q=' . PAYLOAD_SQLI, is_array($json) && count($json) > 0,
    "HTTP {$r['status']}, записів: " . (is_array($json) ? count($json) : 'не JSON') . ' — LIKE через prepare(), % і _ екрановано');

$created = [];
foreach ([PAYLOAD_IMG, 'Масова зміна 1', 'Масова зміна 2'] as $name) {
    $r = $a->post('/practicum05/api_add.php', ['name' => $name, 'group_name' => TEST_GROUP, 'average_grade' => '90']);
    $j = json_decode($r['body'], true);
    if (isset($j['id'])) {
        $created[] = (int) $j['id'];
    }
}
$changed = [];
foreach ($created as $id) {
    $r = $a->post('/practicum05/api_update.php', ['id' => (string) $id, 'average_grade' => '0']);
    $changed[] = "id={$id}: HTTP {$r['status']} " . mb_substr(trim($r['body']), 0, 110);
}
check('3. CSRF + масова зміна оцінок: api_update.php у циклі, без входу й токена', count($created) > 0,
    "Створено " . count($created) . " записи через api_add.php (теж без токена), потім кожному бал → 0:\n" . implode("\n", $changed));

$js = (string) @file_get_contents(__DIR__ . '/../practicum05/script.js');
$esc = str_contains($js, 'escHtml(student.name)');
check('2. XSS у таблиці ПР5 (name = ' . PAYLOAD_IMG . ')', !$esc,
    $esc ? 'script.js виводить name через escHtml() → у HTML потрапляє &lt;img…&gt;, скрипт не виконується'
         : 'name вставляється в innerHTML без екранування');

// ════════════════════════════════════════════════════════════════════════════
title('ПІСЛЯ: практикум №8 — http://localhost/php-labs/practicum08/');
// ════════════════════════════════════════════════════════════════════════════
$anon = new Client();

$r = p08($anon->get('/practicum08/index.php?group=' . rawurlencode(PAYLOAD_SQLI)));
check('1. SQLi: index.php?group=' . PAYLOAD_SQLI, !str_contains($r['body'], 'Записів не знайдено'),
    "HTTP {$r['status']}: " . line_with($r['body'], 'Знайдено:') . ' — prepare(), ATTR_EMULATE_PREPARES = false');
info('CSP: ' . header_of($r, 'content-security-policy'));
info('Cookie сесії: ' . header_of($r, 'set-cookie'));

$target = $created[0] ?? 0;
$r = p08($anon->post('/practicum08/grade.php', ['id' => (string) $target, 'average_grade' => '100']));
check('3a. CSRF: POST grade.php з «чужого сайту» (без cookie і токена)', $r['status'] < 400,
    "HTTP {$r['status']}: " . plain($r['body'], 120));
$r = p08($anon->get('/practicum08/delete.php?id=' . $target));
check('5a. Видалення GET-посиланням delete.php?id=' . $target, $r['status'] < 400,
    "HTTP {$r['status']}, Allow: " . header_of($r, 'allow') . ' — ' . plain($r['body'], 120));

// Вхід викладача
$t = new Client();
$loginPage = p08($t->get('/practicum08/login.php'));
$oldToken = token($loginPage);
$r = p08($t->post('/practicum08/login.php', ['csrf_token' => $oldToken, 'login' => 'teacher', 'password' => 'Teacher2026!']));
$logged = in_array($r['status'], [302, 303], true);
info('Вхід teacher: HTTP ' . $r['status'] . ($logged ? ' → index.php' : ' — ' . plain($r['body'], 120)));

$r = p08($t->post('/practicum08/grade.php', ['id' => (string) $target, 'average_grade' => '100']));
check('3b. CSRF: grade.php із сесією викладача, але без токена', $r['status'] < 400,
    "HTTP {$r['status']}: " . plain($r['body'], 120));
$r = p08($t->post('/practicum08/grade.php', ['csrf_token' => $oldToken, 'id' => (string) $target, 'average_grade' => '100']));
check('3c. CSRF: grade.php зі старим токеном (виданим до входу)', $r['status'] < 400,
    "HTTP {$r['status']}: " . plain($r['body'], 120));

$page = p08($t->get('/practicum08/index.php?group=' . rawurlencode(TEST_GROUP)));
$tok = token($page);
$r = p08($t->post('/practicum08/grade.php', ['csrf_token' => $tok, 'id' => (string) $target, 'average_grade' => '77.5', 'group' => TEST_GROUP, 'page' => '1']));
$after = p08($t->get('/practicum08/index.php?group=' . rawurlencode(TEST_GROUP)));
info('3d. Легітимна зміна з дійсним токеном: HTTP ' . $r['status'] . ', у таблиці тепер value="'
    . (preg_match('/name="id" value="' . $target . '">.*?name="average_grade"[^>]*value="([^"]+)"/s', $after['body'], $mm) ? $mm[1] : '?') . '"');

// Студент без прав
$s = new Client();
$sp = $s->get('/practicum08/login.php');
$s->post('/practicum08/login.php', ['csrf_token' => token($sp), 'login' => 'student', 'password' => 'Student2026!']);
$sIndex = p08($s->get('/practicum08/index.php'));
$r = p08($s->post('/practicum08/grade.php', ['csrf_token' => token($sIndex), 'id' => (string) $target, 'average_grade' => '0']));
check('6. Масова зміна оцінок: студент із власним дійсним токеном', $r['status'] < 400,
    "HTTP {$r['status']}: " . plain($r['body'], 120));

// XSS
foreach ([PAYLOAD_SCRIPT, PAYLOAD_ONCLICK] as $name) {
    p08($t->post('/practicum08/add.php', ['csrf_token' => $tok, 'name' => $name, 'group_name' => TEST_GROUP, 'average_grade' => '60']));
}
$list = p08($t->get('/practicum08/index.php?group=' . rawurlencode(TEST_GROUP)));
check('2a. XSS: name = ' . PAYLOAD_SCRIPT, str_contains($list['body'], PAYLOAD_SCRIPT),
    'HTML: ' . line_with($list['body'], '&lt;script&gt;'));
check('2b. XSS: name = ' . PAYLOAD_ONCLICK . ' (кнопка «Видалити»)', str_contains($list['body'], 'onclick='),
    'HTML: ' . line_with($list['body'], 'data-name="x&#039;') . "\nonclick у сторінці немає; ім'я читає app.js як текст із data-атрибута");
check('2c. XSS: name = ' . PAYLOAD_IMG . ' (запис, створений через ПР5)', str_contains($list['body'], PAYLOAD_IMG),
    'HTML: ' . line_with($list['body'], '&lt;img'));

// Валідація
$countBefore = preg_match_all('/js-confirm-delete/', $list['body']);
$cases = [
    'name[]=x (масив)'          => ['name' => ['x'], 'group_name' => TEST_GROUP, 'average_grade' => '50'],
    'без поля name (curl)'      => ['group_name' => TEST_GROUP, 'average_grade' => '50'],
    'name зі 150 символів'      => ['name' => str_repeat('Я', 150), 'group_name' => TEST_GROUP, 'average_grade' => '50'],
    'average_grade = -5'        => ['name' => 'Тест Валідації', 'group_name' => TEST_GROUP, 'average_grade' => '-5'],
    'average_grade = abc'       => ['name' => 'Тест Валідації', 'group_name' => TEST_GROUP, 'average_grade' => 'abc'],
    'group_name = <b>x</b>'     => ['name' => 'Тест Валідації', 'group_name' => '<b>x</b>', 'average_grade' => '50'],
];
foreach ($cases as $label => $data) {
    $r = p08($t->post('/practicum08/add.php', ['csrf_token' => $tok] + $data));
    preg_match('/<div class="error">(.*?)<\/div>/s', $r['body'], $em);
    check('4. Валідація: ' . $label, $r['status'] !== 200 || raw_error($r['body']) || empty($em),
        "HTTP {$r['status']}, повідомлення: " . plain($em[1] ?? $r['body'], 120));
}
$list = p08($t->get('/practicum08/index.php?group=' . rawurlencode(TEST_GROUP)));
info('Записів XSS-TEST до перевірок валідації: ' . $countBefore . ', після: ' . preg_match_all('/js-confirm-delete/', $list['body']) . ' (сміття не записано)');

// Обробка помилок
$r = p08($anon->get('/practicum08/student_form.php'));
check('6a. Помилки: прямий запит до шаблону student_form.php', raw_error($r['body']),
    "HTTP {$r['status']}, тіло: «" . plain($r['body'], 60) . '»');
$r = p08($anon->get('/practicum08/index.php?page[]=1&group[]=x'));
check('6b. Помилки: index.php?page[]=1&group[]=x', raw_error($r['body']) || $r['status'] >= 500,
    "HTTP {$r['status']}: " . line_with($r['body'], 'Знайдено:'));

// Видалення POST-формою з токеном (і прибирання тестових записів)
preg_match_all('/<form method="post" action="delete\.php".*?name="id" value="(\d+)"/s', $list['body'], $m);
$ids = array_unique($m[1]);
$codes = [];
foreach ($ids as $id) {
    $r = p08($t->post('/practicum08/delete.php', ['csrf_token' => $tok, 'id' => $id]));
    $codes[] = $r['status'];
}
info('5b. Видалення POST-формою з токеном: ' . count($ids) . ' тестових записів, коди ' . implode(', ', array_unique($codes)));

$r = p08($t->post('/practicum08/logout.php', ['csrf_token' => $tok]));
info('Вихід (POST + токен): HTTP ' . $r['status']);

$leaks = array_filter($p08Bodies, 'raw_error');
check('6c. Жодна відповідь ПР8 у цьому тесті не містить тексту помилки PHP/PDO', count($leaks) > 0,
    'Перевірено відповідей: ' . count($p08Bodies) . ', із «Fatal error/PDOException/SQLSTATE/Warning»: ' . count($leaks));

echo "\nГОТОВО\n";
