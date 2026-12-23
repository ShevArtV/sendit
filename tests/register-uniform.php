<?php
/**
 * Регистрация с письмом активации отвечает одинаково для новой и для занятой почты.
 * Запуск: php tests/register-uniform.php
 */

require_once __DIR__ . '/../back/core/components/sendit/services/identification.class.php';

class QueryStub
{
    public $stmt;
    public function __construct($owner)
    {
        $this->stmt = new class($owner) {
            private $owner;
            public function __construct($owner) { $this->owner = $owner; }
            public function execute() { return true; }
            public function fetchColumn() { return $this->owner; }
        };
    }
    public function __call($name, $args) { return $this; }
    public function prepare() { return true; }
}

class ErrorStub
{
    private $field;
    public function __construct($field) { $this->field = $field; }
    public function getField() { return $this->field; }
    public function getMessage() { return 'ошибка ' . $this->field; }
}

class UserStub
{
    public $id;
    public function __construct($id) { $this->id = $id; }
    public function get($k) { return $this->id; }
}

class modX
{
    const LOG_LEVEL_ERROR = 1;
    public $user;
    public $owner = '';
    public $options = [];
    public $created = 0;
    public function __construct() { $this->user = new UserStub(0); }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function newQuery($class) { return new QueryStub($this->owner); }
    public function getObject($class, $criteria = null) { return new UserStub($criteria); }
    public function lexicon($key) { return $key; }
    public function getVersionData() { return ['version' => 2]; }
    public function log(...$args) {}
    public function runProcessor($name, $values)
    {
        $errors = [];
        if ($values['email'] === '') {
            $errors[] = new ErrorStub('email');
        }
        if (strlen($values['password']) < 8) {
            $errors[] = new ErrorStub('password');
        }
        $this->created += $errors ? 0 : 1;
        return new class($errors) {
            public $response = ['object' => ['id' => 55]];
            private $errors;
            public function __construct($errors) { $this->errors = $errors; }
            public function getFieldErrors() { return $this->errors; }
        };
    }
}

class HookStub
{
    public $fields;
    public $errors = [];
    public $formit;
    public function __construct($fields, $config) { $this->fields = $fields; $this->formit = (object)['config' => $config]; }
    public function getValues() { return $this->fields; }
    public function setValue($key, $value) { $this->fields[$key] = $value; }
    public function addError($key, $msg) { $this->errors[$key] = $msg; }
}

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

function register(string $owner, string $password, array $config = [], array $options = ['allow_multiple_emails' => false]): array
{
    $config += ['method' => 'register', 'activation' => 1, 'activationResourceId' => 0, 'autoLogin' => 1,
        'fiarTpl' => 'siActivateEmail', 'fiarSubject' => 'Активация', 'validate' => 'email:required',
        'hooks' => 'Identification,FormItSaveForm,FormItAutoResponder'];
    $modx = new modX();
    $modx->owner = $owner;
    $modx->options = $options;
    $hook = new HookStub(['email' => 'User@mail.ru', 'password' => $password], $config);
    return [(new Identification($modx, $hook, $config))->register(), $hook, $modx];
}

[$new, $newHook, $modx] = register('', 'Secret12345');
check($new === true && !$newHook->errors && $modx->created === 1, 'Новая почта: учётка создаётся.');
check($newHook->formit->config['fiarTpl'] === 'siActivateEmail', 'Новая почта: письмо активации.');

[$dup, $hook, $modx] = register('user@mail.ru', 'Secret12345');
check($dup === true && !$hook->errors, 'Занятая почта: ответ такой же.');
check($modx->created === 0 && $modx->user->id === 0, 'Занятая почта: учётка не создана, посетитель остался гостем.');
check($hook->formit->config['fiarTpl'] === 'siAccountExistsEmail', 'Занятая почта: письмо владельцу.');
check($hook->fields['email'] === 'user@mail.ru', 'Письмо уходит на адрес из профиля.');
check(!isset($hook->fields['confirmUrl']), 'Ссылки активации нет.');
check(strpos($hook->formit->config['formFields'], 'password') === false, 'Пароль не сохраняется в форме.');

[$a, $hookA] = register('', 'short');
[$b, $hookB] = register('user@mail.ru', 'short');
check($a === false && $b === false && $hookA->errors === $hookB->errors, 'Ошибки остальных полей одинаковы для обеих почт.');

[$ok, $hook, $modx] = register('user@mail.ru', 'Secret12345', [], ['allow_multiple_emails' => true]);
check($modx->created === 1, 'Сайт разрешает одну почту на несколько учёток: поведение прежнее.');
[$ok, $hook, $modx] = register('user@mail.ru', 'Secret12345', ['validate' => 'email:required:userExists'], ['allow_multiple_emails' => true]);
check($ok === true && $modx->created === 0, 'userExists в validate: занятая почта определяется.');
[$ok, $hook, $modx] = register('user@mail.ru', 'Secret12345', ['authHideUser' => '0']);
check($hook->formit->config['fiarTpl'] === 'siActivateEmail', 'authHideUser=0: единый ответ выключен.');
[$ok, $hook] = register('user@mail.ru', 'Secret12345', ['accountExistsTpl' => 'myTpl', 'accountExistsSubject' => 'Тема']);
check($hook->formit->config['fiarTpl'] === 'myTpl' && $hook->formit->config['fiarSubject'] === 'Тема', 'Чанк и тема задаются пресетом.');

echo "OK register-uniform\n";
