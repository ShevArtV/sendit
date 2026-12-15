<?php

/**
 * Какие антибот-проверки (PoW, подпись поведения) включены у пресета и как сообщить об этом браузеру.
 */
class siProtection
{
    /**
     * @param array $params итоговые параметры пресета (файл + extends + параметры renderForm)
     * @return array{pow: bool, sign: bool, powDifficulty: int}
     */
    public static function fromParams(array $params): array
    {
        return [
            'pow' => !empty($params['usePoW']),
            'sign' => !empty($params['useBehaviorSign']),
            'powDifficulty' => (int)($params['powDifficulty'] ?? 18),
        ];
    }

    /**
     * Регистрирует защиту пресета в window.siProtection: браузер берёт её раньше window.siConfig.protectionMap,
     * которая строится до вызова renderForm и параметров сниппета не видит.
     *
     * @param modX $modx
     * @param string $presetName
     * @param array $protection
     * @return void
     */
    public static function register(modX $modx, string $presetName, array $protection): void
    {
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $name = json_encode($presetName, $flags);
        $data = json_encode($protection, $flags);
        $modx->regClientScript("<script>(window.siProtection = window.siProtection || {})[$name] = $data;</script>", true);
    }
}
