<?php
/**
 * №14: SendIt::paginationHandler ограничивает limit потолком и не допускает limit=0 (деление на ноль).
 * Запуск: php tests/pagination-limit.php
 */

class StubParser
{
    public array $lastParams = [];
    public function runSnippet($name, $params) { $this->lastParams = $params; return 'html'; }
    public function getChunk($name, $params = []) { return ''; }
}

class modX
{
    public array $packages = ['sendit' => true];
    public array $placeholders = [];
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function invokeEvent($name, $params = []) {}
    public function getPlaceholder($key) { return 50; }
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

unset($_COOKIE['siSession']); // setSession без куки — no-op, БД не нужна

$run = static function (array $request, array $options, array $params) {
    $_REQUEST = $request;
    $ref = new ReflectionClass('SendIt');
    /** @var SendIt $si */
    $si = $ref->newInstanceWithoutConstructor();
    $si->modx = new modX($options);
    $si->parser = new StubParser();
    $si->params = $params + ['pagination' => ''];
    $si->session = ['hash' => []];
    $si->presetName = 'preset';
    $si->formName = 'form';
    $prop = new ReflectionProperty('SendIt', 'unsetParamsList');
    $prop->setAccessible(true);
    $prop->setValue($si, []);
    return $si->paginationHandler();
};

// limit=0 из запроса: старый код делил total на 0; новый — подставляет дефолт.
$res = $run(['limit' => 0], ['si_pagination_max_limit' => 100], ['limit' => 10]);
check(($res['data']['limit'] ?? null) === 10, 'limit=0 заменяется дефолтом пресета (нет деления на ноль).');

// limit выше потолка — обрезается до si_pagination_max_limit.
$res = $run(['limit' => 99999], ['si_pagination_max_limit' => 100], ['limit' => 10]);
check(($res['data']['limit'] ?? null) === 100, 'Запрошенный limit обрезается потолком si_pagination_max_limit.');

// Отрицательный limit — дефолт.
$res = $run(['limit' => -5], ['si_pagination_max_limit' => 100], ['limit' => 20]);
check(($res['data']['limit'] ?? null) === 20, 'Отрицательный limit заменяется дефолтом.');

// Нормальный limit в пределах потолка — проходит.
$res = $run(['limit' => 25], ['si_pagination_max_limit' => 100], ['limit' => 10]);
check(($res['data']['limit'] ?? null) === 25, 'Допустимый limit проходит без изменений.');

// Пресет сайта с большим limit настройка не урезает.
$res = $run([], ['si_pagination_max_limit' => 100], ['limit' => 500]);
check(($res['data']['limit'] ?? null) === 500, 'limit пресета выше потолка сохраняется.');
$res = $run(['limit' => 9999], ['si_pagination_max_limit' => 100], ['limit' => 500]);
check(($res['data']['limit'] ?? null) === 500, 'Запрос не поднимает limit выше пресета.');

$_REQUEST = [];
echo "OK pagination-limit\n";
