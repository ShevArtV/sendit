<?php

// Пункт 1 (2.12.0): хук siCodeIdentification принимает method=auto, auto() — вход для найденного получателя, иначе регистрация.
function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$base = __DIR__ . '/../back/core/components/sendit';

// Хук: каталог с заглушкой класса подставляется как core_path, сам хук — файл пакета.
$stubCore = sys_get_temp_dir() . '/sendit-test-core-' . getmypid() . '/';
@mkdir($stubCore . 'components/sendit/services/auth', 0777, true);
define('MODX_CORE_PATH', $stubCore);
file_put_contents($stubCore . 'components/sendit/services/auth/codeidentification.class.php', '<?php
class siCodeIdentification
{
    public static array $calls = [];
    public function __construct($modx, $hook, array $config = []) {}
    public function login(): bool { self::$calls[] = "login"; return true; }
    public function register(): bool { self::$calls[] = "register"; return true; }
    public function auto(): bool { self::$calls[] = "auto"; return true; }
}');

class modX
{
    public array $options = [];
    public object $lexicon;
    public function __construct() { $this->lexicon = new class { public function load(...$a) {} }; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
}

$runHook = static function (string $method) use ($base, $stubCore) {
    $modx = new modX();
    $modx->options['core_path'] = $stubCore;
    $hook = new stdClass();
    $scriptProperties = ['method' => $method];
    return include $base . '/elements/snippets/hooks/hook.codeidentification.php';
};
check($runHook('auto') === true && siCodeIdentification::$calls === ['auto'], 'Хук пропускает method=auto и вызывает auto().');
check($runHook('login') === true && $runHook('register') === true, 'Хук по-прежнему пропускает login и register.');
check($runHook('delete') === false && $runHook('') === false, 'Неизвестный и пустой method — отказ.');
array_map('unlink', glob($stubCore . 'components/sendit/services/auth/*'));

// auto(): класс пакета с заглушками зависимостей (siAuthCode, siUserFinder, Identification), без БД.
class siUserFinder
{
    public const MATCH_ALL = 'all';
    public const MULTIPLE_FIRST = 'first';
    public static array $users = [];
    private array $fields;
    public function __construct($modx, array $fields, $match = '', $multiple = '') { $this->fields = $fields; }
    public function find(string $value): array { return isset(self::$users[$value]) ? [self::$users[$value]] : []; }
}
class siAuthCode
{
    public function __construct($modx, array $params = []) {}
}
class Identification
{
}
$source = file_get_contents($base . '/services/auth/codeidentification.class.php');
eval('?>' . str_replace('class siCodeIdentification', 'class siCodeIdentificationReal', preg_replace('/^include_once .*;$/m', '', $source)));

class siCodeIdentificationProbe extends \siCodeIdentificationReal
{
    public array $calls = [];
    public function login(): bool { $this->calls[] = 'login'; return true; }
    public function register(): bool { $this->calls[] = 'register'; return true; }
}

$hook = new class {
    public array $values = [];
    public function getValues(): array { return $this->values; }
};
$probe = static function (string $email) use ($hook) {
    $hook->values = ['email' => $email, 'code' => '123456'];
    $obj = new siCodeIdentificationProbe(new modX(), $hook, ['codeField' => 'email']);
    $obj->auto();
    return $obj->calls;
};
siUserFinder::$users = ['known@example.com' => 'known'];
check($probe('known@example.com') === ['login'], 'auto: получатель есть среди пользователей — login().');
check($probe('new@example.com') === ['register'], 'auto: получателя нет — register().');
check($probe('') === ['register'], 'auto: пустой получатель — register() (ошибку даст проверка кода).');

echo "OK codeauto\n";
