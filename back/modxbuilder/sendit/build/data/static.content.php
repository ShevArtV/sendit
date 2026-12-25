<?php

/**
 * Код статичного элемента — из файла пакета. Копия в БД стенда отстаёт от файла и раньше попадала в архив.
 */
function siStaticContent(string $basePath, string $file, string $stored): string
{
    if ($file === '') {
        return $stored;
    }
    $content = is_file($basePath . $file) ? file_get_contents($basePath . $file) : false;
    if ($content === false) {
        throw new RuntimeException("Сборка остановлена: нет файла элемента $file. Проверьте static_file на стенде или верните файл в пакет.");
    }

    // MODX хранит код сниппетов и плагинов без открывающего тега
    return substr($file, -4) === '.php' ? ltrim((string)preg_replace('~^\s*<\?php~', '', $content)) : $content;
}
