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
    'si_code_sender' => '',
    'si_code_sender_path' => '',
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