<?php
/**
 * @var modxBuilder $this
 * @var string $categoryName
 * @var string $namespace
 */

$settings = array();

$realSettings = $this->modx->getCollection('modSystemSetting',array(
    'namespace' => $namespace
));

if(!$realSettings) return $settings;

// Значения, которые на стенде заняты под его страницы и отправщик: в пакет уходит умолчание, а не стенд.
$packageDefaults = array(
    'si_cabinet_page_id' => '0',
    'si_cabinet_checkout_id' => '0',
    'si_cabinet_address_fields' => '',
    'si_code_sender' => '',
    'si_code_sender_path' => '',
    'si_trusted_proxies' => '',
    'si_code_ip_hourly_limit' => '20',
    'si_code_ip_attempts' => '30',
    'si_pagination_max_limit' => '100',
    'si_blocked_ext_extra' => '',
    'si_max_session_upload_mb' => '100',
    'si_check_file_content' => '1',
    'si_error_on_failed_hook' => '0',
);

/** @var modSystemSetting[] $realSettings */
foreach($realSettings as $realSetting){
    /** @var modSystemSetting $setting */
    $setting = $this->modx->newObject('modSystemSetting');
    $settingData = $realSetting->toArray();
    $settingData['value'] = $packageDefaults[$settingData['key']] ?? $settingData['value'];
    $setting->fromArray($settingData,'',true);
    $settings[] = $setting;
}

unset($realSettings,$settingData);

return $settings;