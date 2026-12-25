#!/usr/bin/env php
<?php
$mtime = microtime();
$mtime = explode(" ", $mtime);
$mtime = $mtime[1] + $mtime[0];
$tstart = $mtime;
set_time_limit(0);

$buildConfig = include dirname(__FILE__) . '/config/config.inc.php';
require_once $buildConfig['tools_root'] . "modxbuilder.class.php";


// Инициализируем MODx
include_once $buildConfig['modx_root'] . 'core/config/config.inc.php';
include_once $buildConfig['modx_root'] . 'core/model/modx/modx.class.php';

$modx= new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget(XPDO_CLI_MODE ? 'ECHO' : 'HTML');

// Плагин, который уже стоит на сайте, обновление не включает и приоритеты его событий не меняет;
// код плагина обновляет resolver.settings.php
$modxBuilder = new class($modx, $buildConfig) extends modxBuilder {
    public function addPluginsToCategory(&$category, $plugins, &$attr, $updateObject = true)
    {
        return parent::addPluginsToCategory($category, $plugins, $attr, false);
    }
};

//Сборка компонента
$modxBuilder->buildComponent();