<?php
/**
 * №10/11: siClientIp — заголовкам доверяем только от прокси из si_trusted_proxies.
 * Запуск: php tests/clientip.php
 */

class modX
{
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
}

require_once __DIR__ . '/../back/core/components/sendit/services/clientip.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$reset = static function (): void {
    unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
};

// Пустой si_trusted_proxies — заголовкам не доверяем, берём REMOTE_ADDR.
$reset();
$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
check(siClientIp::resolve(new modX([])) === '203.0.113.5', 'Без доверенных прокси берём REMOTE_ADDR, не заголовок.');

// Запрос не от доверенного прокси — заголовок игнорируем.
$reset();
$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
check(siClientIp::resolve(new modX(['si_trusted_proxies' => '10.0.0.0/8'])) === '203.0.113.5', 'Чужой REMOTE_ADDR — заголовку не верим.');

// Запрос от доверенного прокси — берём крайний недоверенный адрес из XFF.
$reset();
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '8.8.8.8, 10.0.0.9';
check(siClientIp::resolve(new modX(['si_trusted_proxies' => '10.0.0.0/8'])) === '8.8.8.8', 'От доверенного прокси берём реальный адрес клиента из XFF.');

// Доверенный одиночный IP прокси.
$reset();
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';
check(siClientIp::resolve(new modX(['si_trusted_proxies' => '192.0.2.1'])) === '198.51.100.7', 'Доверенный прокси по точному IP.');

// Все адреса в XFF доверенные — достоверно не определить, null (лимит по получателю).
$reset();
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.2, 10.0.0.3';
check(siClientIp::resolve(new modX(['si_trusted_proxies' => '10.0.0.0/8'])) === null, 'Только доверенные адреса — достоверно не определить (null).');

// Адрес с портом нормализуется.
$reset();
$_SERVER['REMOTE_ADDR'] = '203.0.113.5:54321';
check(siClientIp::resolve(new modX([])) === '203.0.113.5', 'Порт у IPv4 отбрасывается.');

// Нет REMOTE_ADDR — null.
$reset();
check(siClientIp::resolve(new modX([])) === null, 'Без REMOTE_ADDR адрес не определить.');

// Неверная маска — запись не действует: заголовку не верим. Верная работает, в том числе /0 и граница не по байту.
$masks = [
    ['203.0.113.5', '10.0.0.1/x', false],
    ['203.0.113.5', '10.0.0.1/', false],
    ['203.0.113.5', '/', false],
    ['203.0.113.5', '/8', false],
    ['203.0.113.5', '', false],
    ['10.0.0.1', '10.0.0.0/8abc', false],
    ['10.0.0.1', '10.0.0.0/-1', false],
    ['10.0.0.1', '10.0.0.0/33', false],
    ['10.0.0.1', '10.0.0.0/8/8', false],
    ['2001:db8::1', '2001:db8::/x', false],
    ['2001:db8::1', '2001:db8::/', false],
    ['2001:db8::1', '2001:db8::/129', false],
    ['2001:db8::1', '0.0.0.0/0', false],
    ['10.0.0.1', '10.0.0.0/8', true],
    ['11.0.0.1', '10.0.0.0/8', false],
    ['172.31.0.1', '172.16.0.0/12', true],
    ['172.32.0.1', '172.16.0.0/12', false],
    ['10.0.0.1', '10.0.0.1/32', true],
    ['10.0.0.2', '10.0.0.1/32', false],
    ['203.0.113.5', '0.0.0.0/0', true],
    ['2001:db8::1', '2001:db8::/32', true],
    ['2001:db9::1', '2001:db8::/32', false],
    ['2001:db8::1', '::/0', true],
    ['10.0.0.1', '10.0.0.1/x, 10.0.0.0/8', true], // опечатка не мешает соседней записи
];
foreach ($masks as [$remote, $trusted, $isTrusted]) {
    $reset();
    $_SERVER['REMOTE_ADDR'] = $remote;
    $_SERVER['HTTP_X_FORWARDED_FOR'] = strpos($trusted, '0/0') !== false || $trusted === '::/0' ? '' : '198.51.100.7';
    $expected = $isTrusted ? ($_SERVER['HTTP_X_FORWARDED_FOR'] ?: null) : $remote;
    check(siClientIp::resolve(new modX(['si_trusted_proxies' => $trusted])) === $expected, "Подсеть «{$trusted}», адрес {$remote}.");
}

$reset();
echo "OK clientip\n";
