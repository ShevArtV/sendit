<?php

// 2.13.4: в архив попадает код элемента из файла пакета, а не отставшая копия из БД стенда.
require_once __DIR__ . '/../back/modxbuilder/sendit/build/data/static.content.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}
$dir = sys_get_temp_dir() . '/si-static-' . getmypid() . '/';
mkdir($dir);
file_put_contents($dir . 'a.php', "<?php\n\nreturn '<?php';\n");
file_put_contents($dir . 'a.tpl', "<?php\n<p>1</p>\n");
$php = siStaticContent($dir, 'a.php', 'старое');
$tpl = siStaticContent($dir, 'a.tpl', 'старое');
$error = '';
try {
    siStaticContent($dir, 'none.php', 'старое');
} catch (RuntimeException $e) {
    $error = $e->getMessage();
}
array_map('unlink', glob($dir . '*'));
rmdir($dir);
check($php === "return '<?php';\n", 'Код сниппета — из файла, без открывающего тега.');
check($tpl === "<?php\n<p>1</p>\n", 'Чанк — из файла как есть.');
check(siStaticContent($dir, '', 'из БД') === 'из БД', 'Элемент без файла берётся из БД.');
check(strpos($error, 'нет файла элемента none.php') !== false, 'Нет файла — сборка останавливается с именем файла.');

$data = __DIR__ . '/../back/modxbuilder/sendit/build/data/transport.';
foreach (['chunks', 'snippets', 'plugins'] as $type) {
    check(strpos(file_get_contents($data . $type . '.php'), 'siStaticContent(MODX_BASE_PATH, ') !== false, "Сборщик $type читает файлы.");
}
echo "OK static-content\n";
