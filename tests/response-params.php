<?php
/**
 * №13: в ответ клиенту не уходят служебные параметры пресета (хуки, правила валидации,
 * конфигурация аутентификации/групп, параметры писем и антиспама). SendIt::getResponse чистит
 * их по unsetParamsList, в который initialize() добавляет SERVICE_PARAMS.
 * Запуск: php tests/response-params.php
 */

class modX
{
    public function invokeEvent($name, $params = []) {}
    public function lexicon($key, $pl = []) { return $key; }
}

require_once __DIR__ . '/../back/core/components/sendit/services/sendit.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

// Механизм: getResponse вычищает параметры из unsetParamsList, оставляя нужное фронту.
$service = [
    'hooks', 'method', 'validate', 'usergroups', 'registerFields', 'updateFields',
    'passwordField', 'usernameField', 'emailTo', 'emailFrom', 'authenticateContexts', 'antispam',
];

$ref = new ReflectionClass('SendIt');
/** @var SendIt $si */
$si = $ref->newInstanceWithoutConstructor();
$si->modx = new modX();
$si->formName = 'form';
$si->presetName = 'preset';
$si->params = [
    'hooks' => 'Identification',
    'method' => 'register',
    'validate' => 'email:required',
    'usergroups' => 'Users',
    'registerFields' => 'email',
    'passwordField' => 'pwd',
    'emailTo' => 'admin@site.ru',
    'authenticateContexts' => 'web',
    'antispam' => 1,
    'redirectUrl' => '/cabinet',
    'successMessage' => 'ok',
];
$prop = new ReflectionProperty('SendIt', 'unsetParamsList');
$prop->setAccessible(true);
$prop->setValue($si, $service);

$out = $si->success('ok');
foreach ($service as $key) {
    check(!array_key_exists($key, $out['data']), "Служебный параметр $key не должен уходить клиенту.");
}
check(($out['data']['redirectUrl'] ?? null) === '/cabinet', 'Нужные фронту параметры остаются (redirectUrl).');
check(($out['data']['successMessage'] ?? null) === 'ok', 'Нужные фронту параметры остаются (successMessage).');

// Контракт: SendIt определяет SERVICE_PARAMS с нужными ключами и добавляет его в unsetParamsList.
$sendItSrc = file_get_contents(__DIR__ . '/../back/core/components/sendit/services/sendit.class.php');
check(strpos($sendItSrc, 'SERVICE_PARAMS') !== false, 'SendIt определяет список служебных параметров.');
check(strpos($sendItSrc, 'self::SERVICE_PARAMS') !== false, 'SERVICE_PARAMS добавляется в unsetParamsList.');
foreach (['hooks', 'method', 'validate', 'usergroups', 'allowedUsergroups', 'registerFields',
          'updateFields', 'passwordField', 'usernameField', 'emailTo', 'emailFrom', 'antispam',
          'authenticateContexts', 'snippet'] as $key) {
    check(strpos($sendItSrc, "'$key'") !== false, "SERVICE_PARAMS должен включать $key.");
}

// Контракт на уровне константы: ключи реально входят в SERVICE_PARAMS.
$const = $ref->getConstant('SERVICE_PARAMS');
check(is_array($const) && in_array('hooks', $const, true) && in_array('usergroups', $const, true)
    && in_array('passwordField', $const, true), 'SERVICE_PARAMS содержит ключевые служебные параметры.');

echo "OK response-params\n";
