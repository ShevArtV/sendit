<?php

// 2.13.4: обновление не трогает выключенность плагина и приоритеты событий; код — всегда из файла пакета.
class xPDOTransport { const PACKAGE_ACTION = 'a'; const ACTION_INSTALL = 0; const ACTION_UPGRADE = 1; const ACTION_UNINSTALL = 2; }
class Obj
{
    public array $d; public int $saved = 0; public bool $removed = false; public $value = '';
    public function __construct(array $d) { $this->d = $d; }
    public function set($k, $v): void { $this->d[$k] = $v; }
    public function remove(): bool { return $this->removed = true; }
    public function save(): bool { $this->saved++; return true; }
}
function upgrade(int $action, ?Obj $plugin): bool
{
    $modx = new class($plugin) {
        private $plugin;
        public function __construct($p) { $this->plugin = $p; }
        public function getOption($k, $o = null, $d = null) { return $d; }
        public function addPackage() { return true; }
        public function getManager() { return null; }
        public function getObject($class, $where) { return $class === 'modPlugin' && $where === ['name' => 'sendit'] ? $this->plugin : null; }
        public function getCollection($class, $where)
        {
            check($where === ['static' => 1, 'static_file:LIKE' => 'core/components/sendit/elements/%'], 'Удаляются только элементы пакета.');
            return $GLOBALS['elements'][$class];
        }
    };
    $transport = (object)['xpdo' => $modx];
    $options = [xPDOTransport::PACKAGE_ACTION => $action];
    return require __DIR__ . '/../back/modxbuilder/sendit/build/resolvers/resolver.settings.php';
}
function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}
$file = 'core/components/sendit/elements/plugins/plugin.sendit.php';
$p = new Obj(['disabled' => 1, 'static' => 0, 'static_file' => 'old.php', 'source' => 5]);
check(upgrade(xPDOTransport::ACTION_UPGRADE, $p), 'Резолвер завершается успешно.');
check($p->d === ['disabled' => 1, 'static' => true, 'static_file' => $file, 'source' => 1] && $p->saved === 1, 'Меняется только источник кода.');
check(is_file(__DIR__ . '/../back/' . $file), 'Файл плагина есть в пакете.');
$p = new Obj([]);
check(upgrade(xPDOTransport::ACTION_INSTALL, $p) && $p->saved === 0, 'Новая установка плагин не правит.');
check(upgrade(xPDOTransport::ACTION_UPGRADE, null), 'Плагина нет — резолвер не падает.');

$elements = ['modPlugin' => [new Obj([])], 'modSnippet' => [new Obj([]), new Obj([])]];
upgrade(xPDOTransport::ACTION_UPGRADE, null);
check(!$elements['modPlugin'][0]->removed, 'Обновление элементы не удаляет.');
$p = new Obj([]);
check(upgrade(xPDOTransport::ACTION_UNINSTALL, $p) && $p->saved === 0, 'Удаление пакета завершается успешно.');
check($elements['modPlugin'][0]->removed && $elements['modSnippet'][0]->removed && $elements['modSnippet'][1]->removed, 'Удаление пакета убирает плагин и сниппеты.');

$build = file_get_contents(__DIR__ . '/../back/modxbuilder/sendit/build/build.package.php');
check(strpos($build, 'parent::addPluginsToCategory($category, $plugins, $attr, false)') !== false, 'Сборщик не перезаписывает плагин и события.');
echo "OK plugin-update\n";
