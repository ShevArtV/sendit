<?php
/**
 * Идемпотентное создание системных настроек SendIt в БД стенда
 * (сборка тянет настройки из БД по namespace=sendit). Запускать на стенде из корня:
 *   php _mk_setting.php
 */
@include dirname(__FILE__) . '/config.core.php';
if (!defined('MODX_CORE_PATH')) {
    die("config.core.php не найден — положите скрипт в корень стенда\n");
}
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('mgr');
$modx->getService('error', 'error.modError');

$defs = array(
    'si_debug' => array(
        'value'     => '1',
        'xtype'     => 'combo-boolean',
        'namespace' => 'sendit',
        'area'      => '',
    ),
    'si_log_level' => array(
        'value'     => 'error',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => '',
    ),
    'si_trusted_proxies' => array(
        'value'     => '',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'security',
    ),
    'si_code_ip_hourly_limit' => array(
        'value'     => '20',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'security',
    ),
    'si_code_ip_attempts' => array(
        'value'     => '30',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'security',
    ),
    'si_pagination_max_limit' => array(
        'value'     => '100',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'security',
    ),
    'si_blocked_ext_extra' => array(
        'value'     => '',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'uploads',
    ),
    'si_max_session_upload_mb' => array(
        'value'     => '100',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'uploads',
    ),
    'si_check_file_content' => array(
        'value'     => '1',
        'xtype'     => 'combo-boolean',
        'namespace' => 'sendit',
        'area'      => 'uploads',
    ),
    'si_error_on_failed_hook' => array(
        'value'     => '0',
        'xtype'     => 'combo-boolean',
        'namespace' => 'sendit',
        'area'      => '',
    ),
    'si_cabinet_address_fields' => array(
        'value'     => '',
        'xtype'     => 'textfield',
        'namespace' => 'sendit',
        'area'      => 'si_cabinet',
    ),
);

foreach ($defs as $key => $data) {
    /** @var modSystemSetting $setting */
    $setting = $modx->getObject('modSystemSetting', array('key' => $key));
    if ($setting) {
        $setting->fromArray($data);
        $setting->save();
        echo "UPDATED {$key} = {$data['value']}\n";
    } else {
        $setting = $modx->newObject('modSystemSetting');
        $setting->set('key', $key);
        $setting->fromArray($data);
        $setting->save();
        echo "CREATED {$key} = {$data['value']}\n";
    }
}

$modx->cacheManager->refresh();
echo "cache refreshed\n";
