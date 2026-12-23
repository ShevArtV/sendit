<?php

// Пункт 2 (2.12.0): siAuthCode::verify() сравнивает код без пробелов и дефисов; неверный ввод тратит ровно одну попытку.
function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

class modX
{
    public string $site_id = 'test-site';
    public object $lexicon;
    public array $packages = ['sendit' => true];
    public function lexicon($key, $params = []) { return $key; }
    public function __construct() { $this->lexicon = new class { public function load(...$a) {} }; }
    public function getOption($key, $options = null, $default = null) { return $default; }
}
// Хранилище сессий SendIt в памяти вместо таблицы si_sessions.
class SendIt
{
    public static array $store = [];
    public static function getSession($modx, string $key, string $class): array { return self::$store[$class . $key] ?? []; }
    public static function setSession($modx, array $data, string $key, string $class): void { self::$store[$class . $key] = $data; }
}
interface siCodeSender
{
}

// authcode зависит от siClientIp (лимиты по адресу клиента); тест вырезает include'ы, поэтому
// подключаем утилиту напрямую. REMOTE_ADDR в тесте не задан → resolve() вернёт null (лимит по IP
// не применяется), на сравнение кода это не влияет.
require_once __DIR__ . '/../back/core/components/sendit/services/clientip.class.php';

$source = file_get_contents(__DIR__ . '/../back/core/components/sendit/services/auth/authcode.class.php');
eval('?>' . preg_replace('/^include_once .*;$/m', '', $source));

$recipient = 'user@example.com';
$issue = static function (siAuthCode $codes, string $code) use ($recipient) {
    $store = new ReflectionMethod(siAuthCode::class, 'store');
    $store->setAccessible(true);
    $store->invoke($codes, siAuthCode::normalize($recipient), $code, time(), []);
};
$attempts = static function () {
    $row = array_values(SendIt::$store)[0] ?? [];
    return (int)($row['attempts'] ?? -1);
};
$codes = new siAuthCode(new modX(), ['codeAttempts' => 5]);

foreach (['123456', '123-456', '123 456', ' 12-34 56 '] as $input) {
    SendIt::$store = [];
    $issue($codes, '123456');
    check($codes->verify($recipient, $input), "Код «{$input}» совпадает с выданным 123456.");
    check($attempts() === 0, "Код «{$input}» не тратит попытку.");
}

SendIt::$store = [];
$issue($codes, '123456');
check(!$codes->verify($recipient, '123-457'), 'Неверный код с маской не проходит.');
check($attempts() === 1, 'Неверный ввод тратит ровно одну попытку.');
check($codes->verify($recipient, '123-456', true), 'После неверного — верный код с маской проходит.');
check(!$codes->verify($recipient, '123456'), 'Погашенный код повторно не проходит.');

SendIt::$store = [];
$issue($codes, 'AB12');
check($codes->verify($recipient, 'AB-12'), 'Буквенный код из siOnBeforeSendCode: дефис снимается, буквы остаются.');
check(!$codes->verify($recipient, '12'), 'Буквы не выбрасываются: «12» не равно «AB12».');

SendIt::$store = [];
$issue($codes, '123456');
for ($i = 1; $i <= 5; $i++) {
    $codes->verify($recipient, '000-000');
}
check(!$codes->verify($recipient, '123-456'), 'Пятый неверный ввод гасит код.');

echo "OK codemask\n";
