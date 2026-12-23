<?php
/**
 * №15: расширения-ловушки (svg/xml/html/js…) обезвреживаются; доп. список si_blocked_ext_extra;
 * общий лимит объёма загрузок на сессию; каталоги создаются с правами 0755.
 * Запуск: php tests/upload-hardening.php
 */

class modX
{
    public ?object $event;
    private array $options;
    public function __construct(array $options = []) { $this->options = $options; $this->event = (object)['returnedValues' => []]; }
    public function getOption($key, $options = null, $default = null) { return $this->options[$key] ?? $default; }
    public function lexicon($key, $pl = []) { return $key; }
    public function invokeEvent($name, $params = []) {}
}

require_once __DIR__ . '/../back/core/components/sendit/services/sendit.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$ref = new ReflectionClass('SendIt');

$harden = static function (string $name, array $extra = []) use ($ref) {
    /** @var SendIt $si */
    $si = $ref->newInstanceWithoutConstructor();
    $p = new ReflectionProperty('SendIt', 'blockedExtExtra');
    $p->setAccessible(true);
    $p->setValue($si, $extra);
    $m = new ReflectionMethod('SendIt', 'hardenFileName');
    $m->setAccessible(true);
    return $m->invoke($si, $name);
};

$endsWith = static function (string $s, string $suffix): bool {
    return $suffix === '' || substr($s, -strlen($suffix)) === $suffix;
};

/* ── расширения-ловушки обезвреживаются (отдаются браузеру как скрипт/XSS) ── */
foreach (['svg', 'xml', 'xhtml', 'html', 'htm', 'js', 'mjs'] as $ext) {
    $out = $harden('payload.' . $ext);
    check(!$endsWith($out, '.' . $ext) && strpos($out, 'payload-' . $ext) !== false,
        "Расширение .$ext обезврежено: получено «{$out}».");
}

/* ── php* по-прежнему блокируется ── */
check(!$endsWith($harden('shell.php'), '.php'), 'php остаётся в блок-списке.');

/* ── обычный файл не трогается ── */
check($harden('photo.jpg') === 'photo.jpg', 'Разрешённое расширение сохраняется.');

/* ── доп. список si_blocked_ext_extra ── */
check(!$endsWith($harden('archive.zip', ['zip']), '.zip'), 'si_blocked_ext_extra добавляет расширение в блок-список.');
check($harden('archive.zip') === 'archive.zip', 'Без доп. списка zip допустим.');

/* ── общий лимит объёма на сессию (validateFiles) ── */
$si = $ref->newInstanceWithoutConstructor();
$si->modx = new modX();
$si->formName = 'f';
$si->presetName = 'p';
$si->uploaddir = sys_get_temp_dir() . '/si_up/';
$si->session = ['session_id' => 'sess', 'uploadFiles' => ['old.jpg' => ['size' => 8 * 1024 * 1024]]];
$si->params = ['maxCount' => 10, 'allowExt' => 'jpg', 'maxSize' => 100];
foreach (['maxSessionUpload' => 10 * 1024 * 1024, 'blockedExtExtra' => [], 'unsetParamsList' => []] as $prop => $val) {
    $pp = new ReflectionProperty('SendIt', $prop);
    $pp->setAccessible(true);
    $pp->setValue($si, $val);
}
$si->basePath = '/';
$res = $si->validateFiles(['new.jpg' => 5 * 1024 * 1024], 0);
check(!$res['success'] && ($res['data']['errors']['size'] ?? '') === 'si_msg_files_total_err',
    '№15: превышение суммарного объёма сессии отклонено (8+5 МБ > лимит 10 МБ).');

/* ── каталоги создаются с правами 0755 (не 0777) ── */
$src = file_get_contents(__DIR__ . '/../back/core/components/sendit/services/sendit.class.php');
check(strpos($src, 'mkdir($uploaddir, 0777') === false && strpos($src, 'mkdir($dir, 0777') === false,
    '№15: каталоги загрузок не создаются с правами 0777.');
check(strpos($src, 'mkdir($uploaddir, 0755') !== false, '№15: каталог сессии создаётся с 0755.');
check(strpos($src, "'svg'") !== false && strpos($src, "'html'") !== false, 'BLOCKED_EXTENSIONS включает svg/html.');

echo "OK upload-hardening\n";
