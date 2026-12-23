<?php

// 2.13.0: Identification::update() пишет только поля updateFields, uid принимает только от менеджера, без входа — ошибка.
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
    public function __construct(array $data) { $this->data = $data; }
    public function get($k) { return $this->data[$k] ?? null; }
    public function toArray(): array { return $this->data; }
    public function fromArray(array $d): void { $this->data = $d; }
    public function save(): bool { return true; }
    public function getOne($alias) { return $this->profile; }
}
class User extends Obj
{
    public bool $auth = true;
    public bool $mgr = false;
    public function isAuthenticated($ctx): bool { return $this->auth; }
    public function hasSessionContext($ctx): bool { return $this->mgr; }
}
class Ctx
{
    public $key = 'web';
    public bool $saveUser = true;
    public function get($k) { return 'web'; }
    public function checkPolicy($permission): bool { return $permission === 'save_user' && $this->saveUser; }
}
class modX
{
    public $user;
    public $context;
    public array $users = [];
    public Ctx $mgr;
    public array $eventData = [];
    public function __construct() { $this->context = new Ctx(); $this->mgr = new Ctx(); }
    public function getContext($key) { return $this->mgr; }
    public function getVersionData(): array { return ['version' => 2]; }
    public function getOption($key, $options = null, $default = null) { return $default; }
    public function getObject($class, $id) { return $this->users[$id] ?? null; }
    public function lexicon($key) { return $key; }
    public function invokeEvent($name, $params) { $this->eventData = $params['data']; }
}
class Hook
{
    public array $values;
    public array $errors = [];
    public function __construct(array $values) { $this->values = $values; }
    public function getValues(): array { return $this->values; }
    public function setValue($key, $value): void {}
    public function addError($key, $message): void { $this->errors[$key] = $message; }
}

require_once __DIR__ . '/../back/core/components/sendit/services/identification.class.php';

$make = static function (int $id): User {
    $u = new User(['id' => $id, 'username' => "u$id", 'sudo' => 0, 'active' => 1]);
    $u->profile = new Obj(['internalKey' => $id, 'email' => "u$id@example.com", 'fullname' => 'Old', 'phone' => '', 'dob' => 0, 'extended' => ['a' => 1]]);
    return $u;
};
$run = static function (array $config, array $values, ?callable $setup = null) use ($make) {
    $modx = new modX();
    $modx->user = $make(1);
    $modx->users[2] = $make(2);
    if ($setup) {
        $setup($modx);
    }
    $hook = new Hook($values);
    $ok = (new Identification($modx, $hook, $config + ['errorFieldName' => 'errors']))->update();
    return [$ok, $modx, $hook];
};

$attack = ['fullname' => 'New', 'phone' => '+79991234567', 'email' => 'evil@example.com', 'username' => 'evil', 'sudo' => 1, 'active' => 0];
[$ok, $modx] = $run(['updateFields' => 'fullname,phone'], $attack);
check($ok, 'Сохранение проходит.');
check($modx->user->profile->get('fullname') === 'New' && $modx->user->profile->get('phone') === '+79991234567', 'Поля из updateFields записаны.');
check($modx->user->profile->get('email') === 'u1@example.com', 'email вне updateFields не меняется.');
check($modx->user->get('username') === 'u1' && $modx->user->get('sudo') === 0 && $modx->user->get('active') === 1, 'username/sudo/active вне updateFields не меняются.');
check($modx->user->profile->get('extended') === ['a' => 1], 'extended вне updateFields не трогается.');

[$ok, $modx, $hook] = $run(['updateFields' => 'fullname'], ['fullname' => 'Other', 'uid' => 2]);
check(!$ok && ($hook->errors['errors'] ?? '') === 'si_msg_uid_denied', 'Чужой uid без прав менеджера — ошибка.');
check($modx->users[2]->profile->get('fullname') === 'Old', 'Чужой профиль не тронут без прав менеджера.');
check($modx->user->profile->get('fullname') === 'Old', 'Данные чужой формы не попали в свой профиль.');

[$ok, $modx] = $run([], ['fullname' => 'Self', 'uid' => 1]);
check($ok && $modx->user->profile->get('fullname') === 'Self', 'Свой uid допустим.');
check(!array_key_exists('uid', $modx->user->data) && $modx->eventData === ['fullname' => 'Self'], 'uid не пишется и не уходит в siOnUserUpdate.');

[$ok, $modx] = $run([], ['password' => 'Hacked123', 'uid' => 2], static function ($m) { $m->user->mgr = true; $m->mgr->saveUser = false; });
check(!$ok && $modx->users[2]->get('password') === null, 'Сессии mgr без права save_user мало.');

[$ok, $modx] = $run(['updateFields' => 'fullname'], ['fullname' => 'ByManager', 'uid' => 2], static function ($m) { $m->user->mgr = true; });
check($ok && $modx->users[2]->profile->get('fullname') === 'ByManager', 'Менеджер правит пользователя по uid.');

[$ok, , $hook] = $run(['updateFields' => 'fullname'], ['fullname' => 'X', 'uid' => 99], static function ($m) { $m->user->mgr = true; });
check(!$ok && isset($hook->errors['errors']), 'Несуществующий uid — ошибка.');

[$ok, $modx, $hook] = $run(['updateFields' => 'fullname'], ['fullname' => 'Anon'], static function ($m) { $m->user->auth = false; });
check(!$ok && ($hook->errors['errors'] ?? '') === 'si_msg_not_authenticated', 'Без входа — ошибка, а не молчаливый успех.');
check($modx->user->profile->get('fullname') === 'Old', 'Без входа ничего не записано.');

[$ok, $modx] = $run([], ['fullname' => 'All', 'email' => 'new@example.com']);
check($ok && $modx->user->profile->get('email') === 'new@example.com', 'Без updateFields — прежнее поведение (все поля формы).');

$system = ['id' => 2, 'internalKey' => 2, 'sudo' => 1, 'primary_group' => 1, 'class_key' => 'x', 'hash_class' => 'x', 'salt' => 'x',
    'cachepwd' => 'x', 'remote_key' => 'x', 'remote_data' => 'x', 'session_stale' => 'x', 'sessionid' => 'x', 'createdon' => 1];
[$ok, $modx] = $run([], $system + ['fullname' => 'All']);
check($ok && $modx->user->get('sudo') === 0 && $modx->user->get('id') === 1 && $modx->eventData === ['fullname' => 'All'], 'Без updateFields служебные поля не пишутся.');
// 2.13.2: служебные поля НЕ открываются через updateFields — даже будучи явно названными
[$ok, $modx] = $run(['updateFields' => 'primary_group,fullname'], ['primary_group' => 5, 'fullname' => 'Named']);
check($ok && $modx->user->get('primary_group') !== 5 && $modx->user->profile->get('fullname') === 'Named',
    'Служебное поле не пишется даже если названо в updateFields; обычное пишется.');

[$ok, $modx] = $run(['updateFields' => 'password'], ['password' => 'NewPass123'], static function ($m) {
    $m->user->profile->data['extended'] = ['a' => 1, 'activate_pass_before' => 9, 'temp_password' => 'x'];
});
check($ok && $modx->user->profile->get('extended') === ['a' => 1], 'Смена пароля гасит ссылку восстановления и при updateFields=password.');

[$ok, $modx] = $run(['updateFields' => 'fullname,dob'], ['fullname' => 'D', 'dob' => '1990-05-01']);
check($modx->user->profile->get('dob') === strtotime('1990-05-01'), 'dob из updateFields переводится в timestamp.');

echo "OK updatefields\n";
