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

$reset();
echo "OK clientip\n";
