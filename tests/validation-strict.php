<?php
/**
 * №5: SendIt::removeUselessField — строгий режим не снимает обязательность/пароль/код пропуском поля.
 * №7: SendIt::prepareValues отбрасывает ключи POST с модификатором `поле:allowTags`.
 * Запуск: php tests/validation-strict.php
 */

class modX
{
    public array $events = [];
    public ?object $event = null;
    public function getOption($key, $options = null, $default = null) { return $default; }
    public function invokeEvent($name, $params = []) { $this->events[] = $name; }
}

require_once __DIR__ . '/../back/core/components/sendit/services/sanitizer.class.php';
require_once __DIR__ . '/../back/core/components/sendit/services/sendit.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$DEFAULTS = ['blank', 'required', 'password_confirm', 'email', 'minLength', 'maxLength', 'checkbox'];

$runRemove = static function (array $validates, array $params, array $hooks) use ($DEFAULTS): array {
    $ref = new ReflectionClass('SendIt');
    /** @var SendIt $si */
    $si = $ref->newInstanceWithoutConstructor();
    $si->modx = new modX();
    $si->validates = $validates;
    $si->params = $params;
    $si->hooks = $hooks;
    $si->defaultValidators = $DEFAULTS;
    $m = new ReflectionMethod('SendIt', 'removeUselessField');
    $m->setAccessible(true);
    $m->invoke($si);
    return [$si->validates, $_POST];
};

/* ── обычная форма (без strict) — отсутствующее поле снимает валидаторы (как было) ── */
$_POST = [];
[$v] = $runRemove(['name' => ['required']], ['hooks' => '', 'method' => ''], []);
check(!isset($v['name']), 'Обычная форма: отсутствующее поле снимает валидаторы (поведение по умолчанию).');

/* ── strictValidation=1 — required остаётся, значение подставляется пустым ── */
$_POST = [];
[$v, $post] = $runRemove(['name' => ['required'], 'email' => ['email', 'required']], ['strictValidation' => 1, 'method' => ''], []);
check(isset($v['name']) && in_array('required', $v['name']), 'strict: required отсутствующего поля не снимается.');
check(($post['name'] ?? null) === '', 'strict: отсутствующему обязательному полю подставляется пустое значение.');

/* ── пресет с хуком аутентификации — строгий режим всегда, даже без параметра ── */
$_POST = ['phone' => '79990001122'];
[$v, $post] = $runRemove(['phone' => ['required'], 'code' => ['required', 'siCheckCode']], ['method' => 'login'], ['siCodeIdentification']);
check(isset($v['code']) && in_array('siCheckCode', $v['code']), 'auth-пресет: проверка кода не снимается пропуском поля.');
check(($post['code'] ?? null) === '', 'auth-пресет: отсутствующему коду подставляется пустое значение.');

/* ── пресет register — подтверждение пароля не обойти пропуском поля ── */
$_POST = ['email' => 'a@b.c', 'password' => 'secret123'];
[$v, $post] = $runRemove(['email' => ['required'], 'password' => ['checkPassLength=^8^'], 'password_confirm' => ['passwordConfirm=^password^']], ['method' => 'register'], ['Identification']);
check(isset($v['password_confirm']), 'register: passwordConfirm не снимается пропуском поля.');
check(($post['password_confirm'] ?? null) === '', 'register: отсутствующему подтверждению подставляется пустое значение.');

/* ── частичная правка профиля — неизменяемые поля не требуются, но пароль-подтверждение остаётся ── */
$_POST = ['phone' => '79990001122'];
[$v] = $runRemove(['email' => ['required', 'email'], 'password_confirm' => ['password_confirm=^password^']], ['method' => 'update'], ['Identification']);
check(!isset($v['email']), 'Частичная правка: неизменяемое обязательное поле не требуется.');
check(isset($v['password_confirm']), 'Частичная правка: валидатор подтверждения пароля сохраняется.');

/* ── чекбокс по-прежнему обрабатывается (пустое значение для required) ── */
$_POST = [];
[, $post] = $runRemove(['politics' => ['checkbox', 'required']], ['hooks' => '', 'method' => ''], []);
check(($post['politics'] ?? null) === '', 'Чекбокс: отсутствующему полю подставляется пустое значение.');

/* ── №7: ключ `поле:allowTags` вне validate пресета отбрасывается (prepareValues) ── */
$ref = new ReflectionClass('SendIt');
/** @var SendIt $si */
$si = $ref->newInstanceWithoutConstructor();
$si->modx = new modX();
$si->sanitizer = new Sanitizer();
$si->validates = ['name' => ['required'], 'email' => ['required']];
$_POST = [
    'name' => 'Ivan',
    'comment:allowTags' => '<script>alert(1)</script>',
    'email:allowSpecialChars' => '"><img>',
];
$m = new ReflectionMethod('SendIt', 'prepareValues');
$m->setAccessible(true);
$m->invoke($si);
check(!array_key_exists('comment:allowTags', $_POST), '№7: необъявленный ключ с модификатором :allowTags отброшен.');
check(!array_key_exists('email:allowSpecialChars', $_POST), '№7: необъявленный ключ с :allowSpecialChars отброшен.');
check(($_POST['name'] ?? null) === 'Ivan', '№7: обычное поле сохранено.');

$_POST = [];
echo "OK validation-strict\n";
