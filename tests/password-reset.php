<?php
/**
 * Восстановление пароля и активация по ссылке: новый пароль, срок и однократность.
 * Запуск: php tests/password-reset.php
 */

class Row
{
    public array $row;
    public ?Row $profile = null;
    public bool $canSave = true;
    public bool $removed = false;
    public function __construct(array $row) { $this->row = $row; }
    public function get($k) { return $this->row[$k] ?? null; }
    public function set($k, $v) { $this->row[$k] = $v; }
    public function save() { return $this->canSave; }
    public function remove() { return $this->removed = true; }
    public function getOne($n) { return $this->profile; }
    public function toArray() { return $this->row; }
}

class modX
{
    public ?Row $user = null;
    public function getOption($key, $options = null, $default = null) { return $default; }
    public function getObject($class, $criteria) { return $this->user; }
    public function invokeEvent($name, $params = []) {}
    public function setPlaceholder($k, $v) {}
}

require_once __DIR__ . '/../back/core/components/sendit/services/identification.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

function user(array $extended, int $active = 1): Row
{
    $user = new Row(['username' => 'demo', 'password' => 'old', 'active' => $active]);
    $user->profile = new Row(['email' => 'demo@example.com', 'extended' => $extended]);
    return $user;
}

$secret = str_repeat('s', 43);
$hash = hash('sha256', $secret);
$modx = new modX();

$fresh = ['reset_token' => $hash, 'reset_before' => time() + 600];
$modx->user = user($fresh);
check(Identification::resetPassword('demo', $modx, '', 'wrong') === [], 'Неверная ссылка ничего не возвращает.');
check($modx->user->get('password') === 'old', 'Неверная ссылка не меняет пароль.');

$modx->user->canSave = false;
check(Identification::resetPassword('demo', $modx, '', $secret) === [], 'Пароль не сохранён — результата нет.');
check(isset($modx->user->profile->get('extended')['reset_token']), 'Пароль не сохранён — ссылка действует дальше.');

$modx->user = user($fresh);
check(Identification::resetPassword('demo', $modx, '', $secret) !== [], 'Верная ссылка срабатывает.');
$password = $modx->user->get('password');
$m = new ReflectionMethod('Identification', 'passwordFromSecret');
$m->setAccessible(true);
check($password === $m->invoke(null, $secret, $modx), 'Установлен тот пароль, что уходит в письме.');
check(strlen($password) >= 12 && ctype_alnum($password), 'Пароль нужной длины, из букв и цифр.');
check(strpos(json_encode($modx->user->profile->row), $password) === false, 'Пароль не хранится в профиле.');
check(Identification::resetPassword('demo', $modx, '', $secret) === [], 'Ссылка одноразовая.');

$modx->user = user(['reset_token' => $hash, 'reset_before' => time() - 1]);
check(Identification::resetPassword('demo', $modx, '', $secret) === [], 'Просроченная ссылка не действует.');
check($modx->user->get('password') === 'old', 'Просроченная ссылка не меняет пароль.');

/* ── активация ── */
$modx->user = user(['activate_token' => $hash, 'activate_before' => time() + 600], 0);
check(Identification::activateUser('demo', $modx, '', 'wrong') === [] && !$modx->user->removed, 'Неверная ссылка не активирует и не удаляет.');
check(Identification::activateUser('demo', $modx, '', $secret) !== [], 'Активация по верной ссылке.');
check($modx->user->get('active') === 1, 'Учётная запись активна.');
$modx->user = user(['activate_token' => $hash, 'activate_before' => time() - 1], 1);
check(Identification::activateUser('demo', $modx, '', $secret) === [], 'Просроченная ссылка активной учётной записи ничего не даёт.');
check(!$modx->user->removed, 'Активная учётная запись не удаляется.');

echo "OK password-reset\n";
