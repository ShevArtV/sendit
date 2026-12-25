<?php

// 2.13.4: хук вернул не true и не назвал ошибку — запись в журнал и, по настройке, ошибка посетителю.
class modX
{
    const LOG_LEVEL_ERROR = 1;
    public array $placeholders = [];
    public array $log = [];
    public array $options = [];
    public function getOption($k, $o = null, $d = null) { return $this->options[$k] ?? $d; }
    public function log($level, $msg): void { $this->log[] = [$level, $msg]; }
}
require_once __DIR__ . '/../back/core/components/sendit/services/sendit.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

/** @return array{0: array, 1: modX} */
function run(array $placeholders, array $options = [], array $params = []): array
{
    $class = new ReflectionClass(SendIt::class);
    $si = $class->newInstanceWithoutConstructor();
    $modx = new modX();
    $modx->placeholders = $placeholders;
    $modx->options = $options;
    $set = ['modx' => $modx, 'hooks' => ['crmHook', 'FormItSaveForm', 'email'], 'formName' => 'Заявка', 'presetName' => 'lead',
        'params' => $params + ['successMessage' => 'Готово', 'validationErrorMessage' => 'Проверьте поля']];
    foreach ($set as $k => $v) {
        $p = $class->getProperty($k);
        $p->setAccessible(true);
        $p->setValue($si, $v);
    }
    $m = $class->getMethod('handleFormIt');
    $m->setAccessible(true);
    return [$m->invoke($si), $modx];
}

$empty = ['fi.error.crmHook' => '<span class="error"> </span>'];

[$r, $modx] = run($empty);
check($r['success'] === true && $r['message'] === 'Готово', 'Ответ посетителю по умолчанию прежний.');
check(count($modx->log) === 1 && $modx->log[0][0] === modX::LOG_LEVEL_ERROR, 'В журнале одна запись об ошибке.');
foreach (['«Заявка»', '«lead»', 'хук crmHook не вернул', 'после него: FormItSaveForm, email.', 'return true', 'addError'] as $part) {
    check(strpos($modx->log[0][1], $part) !== false, "В записи журнала есть: $part");
}

[$r, $modx] = run($empty, ['si_error_on_failed_hook' => '1']);
check($r['success'] === false && $r['message'] === 'si_msg_hook_failed_err', 'С настройкой посетитель видит ошибку.');
check(!isset($r['data']['redirectUrl']) && count($modx->log) === 1, 'С настройкой нет перехода, запись в журнале остаётся.');

[$r, $modx] = run(['fi.error.crmHook' => ' ', 'fi.error.phone' => 'Неверный телефон'], ['si_error_on_failed_hook' => '1']);
check($r['success'] === false && $r['message'] === 'Проверьте поля' && $r['data']['errors'] === ['phone' => 'Неверный телефон'], 'Названная хуком ошибка уходит как раньше.');
check($modx->log === [], 'Названная ошибка в журнал не пишется.');

[$r, $modx] = run(['fi.error.phone' => '', 'other' => ''], ['si_error_on_failed_hook' => '1']);
check($r['success'] === true && $modx->log === [], 'Пустая ошибка поля — не остановка хука.');

[$r, $modx] = run(['my.error.email' => ''], ['si_error_on_failed_hook' => '1'], ['placeholderPrefix' => 'my.']);
check($r['success'] === false, 'Префикс плейсхолдеров берётся из пресета.');
check(strpos($modx->log[0][1], 'Не выполнены') === false, 'Последний хук: невыполненных нет.');

echo "OK hookstop\n";
