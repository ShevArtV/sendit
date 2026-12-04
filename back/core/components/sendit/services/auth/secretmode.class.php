<?php

/**
 * Что ввели в общее поле «код или пароль» (настройка si_auth_secret_mode, параметр пресета secretMode).
 */
class siSecretMode
{
    public const AUTO = 'auto';
    public const CODE = 'code';
    public const PASSWORD = 'password';
    public const BOTH = 'both';

    /**
     * @param string $mode auto — код, если ввели только цифры длины кода и для получателя есть активный код,
     *                     иначе пароль; code — только код; password — только пароль;
     *                     both — сначала код (попытка расходуется), при неудаче пароль
     * @param string $secret
     * @param int $codeLength
     * @param bool $codeActive
     * @return string code | password | both
     */
    public static function detect(string $mode, string $secret, int $codeLength, bool $codeActive): string
    {
        switch ($mode) {
            case self::CODE:
                return self::CODE;
            case self::PASSWORD:
                return self::PASSWORD;
            case self::BOTH:
                return $codeActive ? self::BOTH : self::PASSWORD;
            default:
                $secret = trim($secret);
                return $codeActive && strlen($secret) === $codeLength && ctype_digit($secret) ? self::CODE : self::PASSWORD;
        }
    }
}
