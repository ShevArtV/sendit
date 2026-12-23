<?php
/**
 * №16: валидаторы userexists/usernotexists не раскрывают существование учётки в режиме
 * si_auth_hide_user (перечисление пользователей через forgot/регистрацию).
 * Запуск: php tests/enum-validators.php
 */

class StmtStub
{
    private array $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function execute() { return true; }
    public function fetchAll($mode = 0) { return $this->rows; }
}

class QueryStub
{
    public $stmt;
    public function __construct(array $rows) { $this->stmt = new StmtStub($rows); }
    public function leftJoin(...$a) { return $this; }
    public function select(...$a) { return $this; }
    public function where(...$a) { return $this; }
    public function prepare() { return true; }
}

class UserStub
{
    public function get($k) { return 7; }
}

class modX
{
    public UserStub $user;
    private array $rows;
    private array $options;
    public function __construct(array $rows, array $options) { $this->rows = $rows; $this->options = $options; $this->user = new UserStub(); }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function newQuery($class) { return new QueryStub($this->rows); }
    public function getSelectColumns(...$a) { return []; }
}

class ValidatorStub
{
    public array $errors = [];
    public function addError($key, $message) { $this->errors[$key] = $message; }
}

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$base = __DIR__ . '/../back/core/components/sendit/elements/snippets/validators/';

$run = static function (string $file, array $rows, array $options, array $scriptProperties) use ($base): array {
    $modx = new modX($rows, $options);
    $validator = new ValidatorStub();
    $key = 'email';
    $value = 'a@b.c';
    $param = 'email';
    include $base . $file;
    return $validator->errors;
};

/* ── userExists: дубликат всегда блокируется, но сообщение нейтрально в режиме hide ── */
$err = $run('validator.userexists.php', [5], ['si_auth_hide_user' => true], []);
check(isset($err['email']) && strpos($err['email'], 'уже существует') === false, 'userExists: дубликат блокируется нейтральным сообщением в режиме hide.');

$err = $run('validator.userexists.php', [5], ['si_auth_hide_user' => false], []);
check(isset($err['email']) && strpos($err['email'], 'уже существует') !== false, 'userExists: без hide сообщение прямое.');

$err = $run('validator.userexists.php', [], ['si_auth_hide_user' => true], []);
check(empty($err), 'userExists: нет дубликата — нет ошибки.');

/* ── userNotExists: отсутствие учётки НЕ раскрывается в режиме hide ── */
$err = $run('validator.usernotexists.php', [], ['si_auth_hide_user' => true], []);
check(empty($err), '№16: userNotExists в режиме hide не сообщает об отсутствии (нет перечисления).');

$err = $run('validator.usernotexists.php', [], ['si_auth_hide_user' => false], []);
check(isset($err['email']), 'userNotExists: без hide отсутствие сообщается.');

$err = $run('validator.usernotexists.php', [5], ['si_auth_hide_user' => true], []);
check(empty($err), 'userNotExists: пользователь найден — ошибки нет.');

/* ── параметр пресета authHideUser важнее настройки ── */
$err = $run('validator.usernotexists.php', [], ['si_auth_hide_user' => false], ['authHideUser' => '1']);
check(empty($err), 'authHideUser=1 в пресете включает режим hide поверх настройки.');

echo "OK enum-validators\n";
