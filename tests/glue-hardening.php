<?php
/**
 * №17: куки SendIt/siSession получают SameSite и условный Secure; loginWithoutPass регенерирует
 * PHP-сессию. №18: action.php проверяет токен до создания SendIt (до тяжёлой обработки).
 * Запуск: php tests/glue-hardening.php
 */

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

/* ── №18: порядок в action.php ── */
$action = file_get_contents(__DIR__ . '/../back/assets/components/sendit/action.php');
$posToken = strpos($action, "\$action === 'token'");
$posValid = strpos($action, 'SiTokenTtl::isValid');
$posNew = strpos($action, 'new SendIt(');
check($posToken !== false && $posValid !== false && $posNew !== false, 'action.php содержит проверку токена и создание SendIt.');
check($posValid < $posNew, '№18: токен проверяется ДО создания SendIt (тяжёлой обработки).');
check($posToken < $posValid, '№18: экшен token обрабатывается до проверки токена (доступен без него).');

/* ── №17: флаги кук в плагине ── */
$plugin = file_get_contents(__DIR__ . '/../back/core/components/sendit/elements/plugins/plugin.sendit.php');
check(strpos($plugin, "'samesite' => 'Lax'") !== false, '№17: куки получают SameSite=Lax.');
check(strpos($plugin, 'server_protocol') !== false, '№17: Secure зависит от протокола (https).');
check(strpos($plugin, "setcookie('SendIt', json_encode(\$data), 0, '/')") === false, '№17: кука SendIt больше не ставится без флагов.');
check(strpos($plugin, "'httponly' => false") !== false, '№17: кука SendIt остаётся доступной JS (не HttpOnly).');
check(strpos($plugin, "'httponly' => true") !== false, '№17: кука siSession остаётся HttpOnly.');
check(strpos($plugin, "'sendingLimits' => []") === false, '№9: лимиты отправки не обнуляются на загрузке страницы.');

/* ── №17: куки refresh-токена тоже с флагами ── */
$ttl = file_get_contents(__DIR__ . '/../back/core/components/sendit/services/sitokenttl.class.php');
check(strpos($ttl, "'samesite' => 'Lax'") !== false, '№17: refresh-кука SendIt получает SameSite.');

/* ── №17: loginWithoutPass регенерирует PHP-сессию ── */
require_once __DIR__ . '/../back/core/components/sendit/services/identification.class.php';

class ProfileStub
{
    private array $ext = ['autologin' => ['x']];
    public function get($k) { return $k === 'extended' ? $this->ext : null; }
    public function set($k, $v) { if ($k === 'extended') { $this->ext = $v; } }
    public function save() { return true; }
}

class LoginUserStub
{
    public array $contexts = [];
    public function addSessionContext($ctx) { $this->contexts[] = $ctx; }
    public function getOne($alias) { return new ProfileStub(); }
    public function get($k) { return $k === 'username' ? 'ivan' : null; }
}

class QueryStub
{
    public function leftJoin(...$a) { return $this; }
    public function select(...$a) { return $this; }
    public function where(...$a) { return $this; }
}

class ContextStub
{
    public $key = 'web';
    public function get($k) { return 'web'; }
}

class modX
{
    public $user;
    public ContextStub $context;
    public array $invoked = [];
    public function __construct() { $this->context = new ContextStub(); }
    public function getOption($k, $o = null, $d = null) { return $d; }
    public function newQuery($class) { return new QueryStub(); }
    public function getSelectColumns(...$a) { return []; }
    public function getObject($class, $criteria) { return new LoginUserStub(); }
    public function invokeEvent($name, $params) { $this->invoked[] = $name; }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$before = session_id();
$modx = new modX();
$ok = Identification::loginWithoutPass('ivan', $modx, ['authenticateContexts' => 'web', 'rememberme' => 0]);
$after = session_id();

check($ok === true, 'loginWithoutPass завершается успехом для активного пользователя.');
check($before !== '' && $after !== '' && $before !== $after, '№17: PHP-сессия регенерируется при входе без пароля.');
check(in_array('OnWebLogin', $modx->invoked, true), 'loginWithoutPass вызывает OnWebLogin.');

echo "OK glue-hardening\n";
