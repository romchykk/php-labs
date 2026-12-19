<?php
/**
 * run_tests.php — автоматична перевірка API практичної роботи №6 (варіант 11)
 *
 * Запуск (XAMPP, Apache і MySQL увімкнені, schema.sql виконано):
 *   C:\xampp\php\php.exe run_tests.php
 *   C:\xampp\php\php.exe run_tests.php http://localhost/php-labs/practicum06/api.php
 *
 * Для кожного сценарію перевіряє: HTTP-код, Content-Type: application/json,
 * валідний JSON з полем success. Увага: сценарії 201 додають записи в таблицю.
 */

declare(strict_types=1);

$base = $argv[1] ?? 'http://localhost/php-labs/practicum06/api.php';
$u    = $base . '?resource=students';

/** Виконує HTTP-запит без розширення curl (через stream context). */
function request(string $method, string $url, ?string $body = null, string $type = 'application/x-www-form-urlencoded'): array
{
    $opts = ['method' => $method, 'ignore_errors' => true, 'timeout' => 10];
    if ($body !== null) {
        $opts['header']  = "Content-Type: {$type}\r\n";
        $opts['content'] = $body;
    }
    $resp = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $headers = $http_response_header ?? [];
    preg_match('#HTTP/\S+\s+(\d{3})#', $headers[0] ?? '', $m);
    $ctype = '';
    foreach ($headers as $h) {
        if (stripos($h, 'Content-Type:') === 0) {
            $ctype = trim(substr($h, 13));
        }
    }
    return [(int) ($m[1] ?? 0), $ctype, $resp === false ? '' : $resp];
}

$long = str_repeat('А', 121);
$json = 'application/json';

$tests = [
    // [очікуваний код, назва, метод, URL, тіло, тип тіла]
    [200, 'GET список студентів',                    'GET',  $u, null],
    [200, 'GET студент id=1',                        'GET',  "$u&id=1", null],
    [404, 'GET неіснуючий id=999999999',             'GET',  "$u&id=999999999", null],
    [400, 'GET некоректний id=abc',                  'GET',  "$u&id=abc", null],
    [201, 'POST створення (форма)',                  'POST', $u, 'name=' . urlencode('Іван Петренко') . '&group_name=' . urlencode('ІО-44') . '&average_grade=87.5'],
    [201, 'POST створення (JSON)',                   'POST', $u, '{"name":"Ольга Ткач","group_name":"ІО-44","average_grade":91}', $json],
    [400, 'POST без поля name',                      'POST', $u, 'group_name=' . urlencode('ІО-44') . '&average_grade=80'],
    [201, 'POST average_grade=100 (межа)',           'POST', $u, 'name=' . urlencode('Відмінник') . '&group_name=' . urlencode('ІО-44') . '&average_grade=100'],
    [400, 'POST average_grade=100.01',               'POST', $u, 'name=Test&group_name=G&average_grade=100.01'],
    [400, 'POST average_grade=abc',                  'POST', $u, 'name=Test&group_name=G&average_grade=abc'],
    [400, 'POST name довжиною 121 символ',           'POST', $u, 'name=' . urlencode($long) . '&group_name=G&average_grade=90'],
    [400, 'POST name[] і group_name[] (масиви)',     'POST', $u, 'name[]=a&group_name[]=b&average_grade=90'],
    [400, 'POST name-масив у JSON',                  'POST', $u, '{"name":["a"],"group_name":"G","average_grade":90}', $json],
    [400, 'POST name=true у JSON',                   'POST', $u, '{"name":true,"group_name":"G","average_grade":90}', $json],
    [400, 'POST невалідний UTF-8 у name',            'POST', $u, "name=\xFF\xFEab&group_name=G&average_grade=5"],
    [400, 'POST некоректний JSON',                   'POST', $u, '{name:', $json],
    [200, 'POST action=top (ІП-31)',                 'POST', "$u&action=top", 'group_name=' . urlencode('ІП-31')],
    [404, 'POST action=top (неіснуюча група)',       'POST', "$u&action=top", 'group_name=' . urlencode('ХХ-99')],
    [400, 'POST action=top без group_name',          'POST', "$u&action=top", ''],
    [400, 'POST action=top group_name[]',            'POST', "$u&action=top", 'group_name[]=x'],
    [400, 'POST невідома дія action=foo',            'POST', "$u&action=foo", ''],
    [400, 'POST action=%FF (невалідний UTF-8)',      'POST', "$u&action=%FF", ''],
    [405, 'PUT на ресурс students',                  'PUT',  $u, null],
    [404, 'GET невідомий ресурс',                    'GET',  "$base?resource=teachers", null],
];

$passed = 0;
foreach ($tests as $i => $t) {
    [$expected, $title, $method, $url, $body] = $t;
    [$code, $ctype, $resp] = request($method, $url, $body, $t[5] ?? 'application/x-www-form-urlencoded');

    $decoded = json_decode($resp, true);
    $ok = $code === $expected
        && str_starts_with($ctype, 'application/json')
        && is_array($decoded) && array_key_exists('success', $decoded);
    $passed += $ok ? 1 : 0;

    printf("%2d. %-42s очікується %d, отримано %d  %s\n    %s\n",
        $i + 1, $title, $expected, $code, $ok ? 'PASS' : 'FAIL', mb_substr($resp, 0, 160));
}

printf("\nПройдено %d з %d\n", $passed, count($tests));
exit($passed === count($tests) ? 0 : 1);
