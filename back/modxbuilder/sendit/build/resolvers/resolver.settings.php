<?php
/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
if ($transport->xpdo) {
    $modx =& $transport->xpdo;
    $packageName = 'sendit';
    $modelPath = $modx->getOption($packageName.'.core_path',null,$modx->getOption('core_path').'components/'.$packageName.'/').'model/';
    $modx->addPackage($packageName,$modelPath);
    $manager = $modx->getManager();

    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_UPGRADE:
            // Выключенность плагина и приоритеты его событий остаются как на сайте: меняется только источник кода
            if ($plugin = $modx->getObject('modPlugin', ['name' => 'sendit'])) {
                $plugin->set('source', 1);
                $plugin->set('static', true);
                $plugin->set('static_file', 'core/components/sendit/elements/plugins/plugin.sendit.php');
                $plugin->save();
            }
            if ($setting = $modx->getObject('modSystemSetting', ['key' => 'si_frontend_js'])) {
                if($setting->value === '[[+assetsUrl]]components/sendit/js/web/sendit.js'){
                    $setting->set('value', '[[+assetsUrl]]components/sendit/js/web/index.js');
                    $setting->save();
                }
            }
            if ($setting = $modx->getObject('modSystemSetting', ['key' => 'si_js_config_path'])) {
                if($setting->value === './sendit.inc.js'){
                    $setting->set('value', '../configs/modules.inc.js');
                    $setting->save();
                }
            }
            break;
        case xPDOTransport::ACTION_UNINSTALL:
            // После обновления MODX возвращает элементы прежней версии, а файлов уже нет: плагин ломал бы сайт
            foreach (['modPlugin', 'modSnippet'] as $class) {
                $where = ['static' => 1, 'static_file:LIKE' => 'core/components/sendit/elements/%'];
                foreach ($modx->getCollection($class, $where) as $element) {
                    $element->remove();
                }
            }
            break;
    }
}

return true;
