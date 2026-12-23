<?php
/**
 * №12: SendIt::getSessionId при si_use_custom_session_id — криптослучайный, не md5(IP+UA+time).
 * Плюс SendIt::isValidId принимает случайный id. Запуск: php tests/sessionid.php
 */

class modX
{
    public array $packages = ['sendit' => true];
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
}

require_once __DIR__ . '/../back/core/components/sendit/services/sendit.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'TestAgent/1.0';

$modx = new modX(['si_use_custom_session_id' => true]);
$id1 = SendIt::getSessionId($modx);
$id2 = SendIt::getSessionId($modx);

check((bool)preg_match('/^[a-f0-9]{32}$/', $id1), 'ID — 32 hex-символа.');
check($id1 !== $id2, 'Два вызова дают разные ID (не предсказуемы).');

// Предсказуемая формула прошлого (md5(IP+UA+time)) не должна совпадать с результатом.
$predict = md5(($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? '') . time());
check($id1 !== $predict, 'ID не выводится из IP+UA+времени.');

// Формат проходит валидацию session_id пакета.
check(SendIt::isValidId($id1), 'Случайный ID проходит isValidId.');
check(!SendIt::isValidId('../../etc'), 'Путь с ../ не проходит isValidId.');
check(!SendIt::isValidId('a/b'), 'Слэш не проходит isValidId.');
check(SendIt::isValidId('code_' . md5('x')), 'Внутренний ключ code_<md5> допустим.');

echo "OK sessionid\n";
