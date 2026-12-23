<?php
/**
 * Критичный блок 2.13.2 (зеркало 3.2.3):
 *  №2 — регистрация пишет только разрешённые поля; группы/статус/служебные поля из формы не принимаются;
 *       группы из доверенного конфига пресета либо из allowedUsergroups (роль/ранг — из пресета).
 *  №3 — одноразовый секрет восстановления/активации: hash_equals, пустой/неверный не проходит.
 *  №1 — removeDir не выходит за каталог загрузок (session_id вида ../).
 *  замечание 3 — порядок хуков: сохранение формы и письма после аутентификации.
 * Запуск: php tests/security-hardening.php
 */

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

class Obj
{
    public array $data;
    public ?Obj $profile = null;
    public function __construct(array $data = []) { $this->data = $data; }
    public function get($k) { return $this->data[$k] ?? null; }
    public function set($k, $v) { $this->data[$k] = $v; }
    public function toArray(): array { return $this->data; }
    public function fromArray(array $d) { $this->data = array_merge($this->data, $d); }
    public function save(): bool { return true; }
    public function remove(): bool { $this->removed = true; return true; }
    public bool $removed = false;
    public function getOne($alias) { return $this->profile; }
}

class RespStub
{
    public array $response;
    public function __construct(array $id) { $this->response = ['object' => $id]; }
    public function getFieldErrors() { return []; }
}

class modX
{
    public $user;
    public array $captured = [];
    public array $created = [];
    public function getVersionData(): array { return ['version' => 2]; }
    public function getOption($key, $options = null, $default = null) { return $default; }
    public function getObject($class, $id)
    {
        if (is_array($id)) { return $this->created[$id['username'] ?? ''] ?? null; }
        return $this->user;
    }
    public function runProcessor($name, $values)
    {
        $this->captured = $values;
        return new RespStub(['id' => 2]);
    }
    public function makeUrl($id, $ctx, $args, $scheme) { return 'url?' . http_build_query((array)$args); }
    public function lexicon($key, $pl = []) { return $key; }
    public function invokeEvent($name, $params) {}
    public function setPlaceholder($k, $v) {}
}

class Hook
{
    public array $fields;
    public array $errors = [];
    public function __construct(array $values) { $this->fields = $values; }
    public function getValues(): array { return $this->fields; }
    public function setValue($key, $value): void { $this->fields[$key] = $value; }
    public function addError($key, $message): void { $this->errors[$key] = $message; }
}

require_once __DIR__ . '/../back/core/components/sendit/services/sendit.class.php';
require_once __DIR__ . '/../back/core/components/sendit/services/identification.class.php';

/* ── №2: register — служебные поля и группы из формы в процессор не уходят ── */
$mkReg = static function (array $config, array $values): array {
    $modx = new modX();
    $modx->user = new Obj(['id' => 1, 'username' => 'evil']);
    $modx->user->profile = new Obj(['email' => 'a@b.c', 'extended' => []]);
    $modx->created['evil'] = (function () { $u = new Obj(['id' => 2, 'username' => 'evil']); $u->profile = new Obj(['extended' => []]); return $u; })();
    $hook = new Hook($values);
    $id = new Identification($modx, $hook, $config);
    $id->register();
    return [$modx->captured, $hook];
};

$attack = [
    'username' => 'evil', 'email' => 'evil@example.com', 'password' => 'Secret123',
    'groups' => [['usergroup' => 'Administrator', 'role' => 1, 'rank' => 0]],
    'sudo' => 1, 'active' => 1, 'blocked' => 0, 'primary_group' => 1, 'fullname' => 'Ok',
];
[$captured] = $mkReg(['usergroups' => 'Users', 'activation' => true], $attack);
check(($captured['groups'][0]['usergroup'] ?? null) === 'Users', 'Группа из конфига пресета, не из формы (Administrator отвергнут).');
check(!isset($captured['sudo']) && !isset($captured['primary_group']), 'sudo/primary_group из формы не уходят в процессор.');
check(!array_key_exists('active', $captured), 'active не выставлен при activation=1 (учётка не активна без подтверждения).');
check(($captured['fullname'] ?? null) === 'Ok', 'Обычное поле профиля проходит.');

/* ── №2: пароль убран из набора полей формы (FormItSaveForm/письма его не увидят) ── */
[$captured, $hook] = $mkReg(['usergroups' => 'Users'], $attack);
check(!isset($hook->fields['password']), 'Пароль вычищен из полей формы (hook->fields).');
check(($captured['password'] ?? null) === 'Secret123', 'Пароль уходит только в процессор создания.');

/* ── №2: allowedValues всегда вычищает служебные поля, даже если названы ── */
$av = Identification::allowedValues(['fullname' => 'X', 'primary_group' => 5, 'active' => 1, 'uid' => 2], 'fullname,primary_group,active');
check($av === ['fullname' => 'X'], 'allowedValues: служебные поля не проходят даже будучи названными: ' . json_encode($av));

/* ── №2: resolveRegisterGroups — белый список, роль/ранг из пресета, откат к доверенным ── */
$ref = new ReflectionMethod(Identification::class, 'resolveRegisterGroups');
$ref->setAccessible(true);
$mk = static function (array $config, array $values): Identification {
    $modx = new modX();
    return new Identification($modx, new Hook($values), $config);
};
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'usergroups' => 'Users'], ['ug' => 'Administrator']));
check(array_column($g, 'usergroup') === ['Users'], 'usergroupsField без allowedUsergroups — откат к доверенным: ' . json_encode(array_column($g, 'usergroup')));
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'allowedUsergroups' => 'Customers'], ['ug' => 'Administrator,Customers']));
check(array_column($g, 'usergroup') === ['Customers'], 'allowedUsergroups отфильтровал Administrator: ' . json_encode(array_column($g, 'usergroup')));
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'allowedUsergroups' => 'Customers:2:7'], ['ug' => 'Customers:99:99']));
check($g === [['usergroup' => 'Customers', 'role' => '2', 'rank' => '7']], 'роль/ранг из пресета, не из формы: ' . json_encode($g));
$g = $ref->invoke($mk(['usergroupsField' => 'ug', 'allowedUsergroups' => 'Customers', 'usergroups' => 'Users'], ['ug' => 'Administrator']));
check(array_column($g, 'usergroup') === ['Users'], 'нет совпадений — откат к доверенным.');

/* ── №8: extended из формы не задаёт служебные ключи ── */
$stripped = Identification::stripServiceExtended(['foo' => 1, 'autologin' => ['x'], 'activate_before' => 9, 'reset_token' => 'z']);
check($stripped === ['foo' => 1], 'stripServiceExtended убирает служебные ключи: ' . json_encode($stripped));

/* ── №3: одноразовый секрет — hash_equals, пустой/неверный не проходит ── */
$secret = Identification::secret();
$hash = Identification::hashSecret($secret);
check($hash === hash('sha256', $secret) && strlen($secret) >= 20, 'secret URL-safe, хранится хешем.');
check(Identification::secretValid($secret, $hash), 'Верный секрет проходит.');
check(!Identification::secretValid('', $hash), 'Пустой секрет не проходит.');
check(!Identification::secretValid($secret, ''), 'Пустой хеш не проходит.');
check(!Identification::secretValid('wrong', $hash), 'Неверный секрет не проходит.');
$s2 = Identification::secret();
check($s2 !== $secret, 'Секреты не повторяются.');

/* ── замечание 3: порядок хуков — сохранение формы и письма после аутентификации ── */
$ord = SendIt::orderHooks('FormItSaveForm,Identification,email');
check($ord === ['Identification', 'FormItSaveForm', 'email'], 'orderHooks вынес сохранение/письмо после auth: ' . json_encode($ord));
$ord = SendIt::orderHooks('SetUserFields,Identification,FormItSaveForm');
check(array_search('Identification', $ord) < array_search('FormItSaveForm', $ord), 'Identification раньше FormItSaveForm.');

/* ── №1: removeDir не выходит за каталог загрузок при session_id вида ../ ── */
$base = sys_get_temp_dir() . '/si_test_' . bin2hex(random_bytes(4)) . '/';
$uploaddir = $base . 'uploaded_files/';
mkdir($uploaddir . 'sess1', 0755, true);
file_put_contents($uploaddir . 'sess1/f.txt', 'x');
$victim = $base . 'victim/';
mkdir($victim, 0755, true);
file_put_contents($victim . 'keep.txt', 'important');

$fsModx = new modX(); // getOption возвращает default: si_allow_dirs → 'uploaded_files'
// легитимный session_id — каталог удаляется
SendIt::removeDir($uploaddir . 'sess1', $fsModx, $uploaddir);
check(!is_dir($uploaddir . 'sess1'), 'Легитимный каталог сессии удалён.');
// session_id вида ../victim — сегмент uploaded_files есть в пути, но канонизация не выпускает наружу
SendIt::removeDir($uploaddir . '../victim', $fsModx, $uploaddir);
check(is_dir($victim) && file_exists($victim . 'keep.txt'), '№1: каталог вне uploaded_files НЕ удалён через ../ в session_id.');

// уборка
@unlink($victim . 'keep.txt');
@rmdir($victim);
@rmdir($uploaddir);
@rmdir($base);

echo "OK security-hardening\n";
