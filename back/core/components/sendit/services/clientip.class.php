<?php

/**
 * Надёжный адрес клиента для лимитов.
 *
 * REMOTE_ADDR — единственный доверенный источник по умолчанию. Заголовкам (X-Forwarded-For)
 * доверяем ТОЛЬКО если запрос пришёл с адреса из si_trusted_proxies: сайты за прокси/WAF имеют
 * общий REMOTE_ADDR, реальный адрес лежит в заголовке. Пустой
 * si_trusted_proxies — заголовки не читаем вовсе. Если адрес надёжно не определить — возвращаем
 * null, и лимит считается по получателю/учётке, а не по общему адресу.
 */
class siClientIp
{
    /**
     * @param \modX $modx
     * @return string|null
     */
    public static function resolve(\modX $modx): ?string
    {
        $remote = self::normalize((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        $trusted = self::parseList((string)$modx->getOption('si_trusted_proxies', null, ''));

        // заголовкам не доверяем / запрос не от доверенного прокси — только REMOTE_ADDR
        if (!$trusted || $remote === '' || !self::inList($remote, $trusted)) {
            return $remote !== '' ? $remote : null;
        }

        // запрос от доверенного прокси: крайний справа адрес XFF, не входящий в список доверенных
        $forwarded = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $parts = array_values(array_filter(array_map('trim', explode(',', $forwarded)), 'strlen'));
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $ip = self::normalize($parts[$i]);
            if ($ip === '') {
                continue;
            }
            if (!self::inList($ip, $trusted)) {
                return $ip;
            }
        }

        return null; // достоверный адрес не выделить
    }

    /**
     * Множитель лимитов по адресу. Если сайт стоит за прокси, не указанным в si_trusted_proxies,
     * адрес общий для всех посетителей — лимит по нему повышается, чтобы не остановить формы сайта.
     * @param \modX $modx
     * @return int
     */
    public static function limitFactor(\modX $modx): int
    {
        $remote = self::normalize((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote === '' || self::inList($remote, self::parseList((string)$modx->getOption('si_trusted_proxies', null, '')))) {
            return 1;
        }
        $public = filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        $forwarded = false;
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_VIA', 'HTTP_CF_CONNECTING_IP'] as $header) {
            $forwarded = $forwarded || !empty($_SERVER[$header]);
        }
        return $public && !$forwarded ? 1 : 10;
    }

    /**
     * @param string $value
     * @return string нормализованный IP или ''
     */
    private static function normalize(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        // [2001:db8::1]:443 → 2001:db8::1
        if ($value[0] === '[') {
            $end = strpos($value, ']');
            if ($end !== false) {
                $value = substr($value, 1, $end - 1);
            }
        } elseif (substr_count($value, ':') === 1) {
            // 1.2.3.4:5678 → 1.2.3.4 (единственное двоеточие — порт у IPv4)
            $value = substr($value, 0, strpos($value, ':'));
        }
        return filter_var($value, FILTER_VALIDATE_IP) !== false ? $value : '';
    }

    /**
     * @param string $list
     * @return string[]
     */
    private static function parseList(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list)), 'strlen'));
    }

    /**
     * @param string $ip
     * @param string[] $list IP или CIDR
     * @return bool
     */
    private static function inList(string $ip, array $list): bool
    {
        foreach ($list as $entry) {
            if (self::matches($ip, $entry)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $ip
     * @param string $entry
     * @return bool
     */
    private static function matches(string $ip, string $entry): bool
    {
        if (strpos($entry, '/') === false) {
            return $ip === $entry;
        }
        list($subnet, $bits) = explode('/', $entry, 2);
        // «10.0.0.1/» и «10.0.0.1/abc» — опечатка, а не подсеть /0
        if (!ctype_digit($bits)) {
            return false;
        }
        $bits = (int)$bits;
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        if ($bits > $maxBits) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && strncmp($ipBin, $subnetBin, $bytes) !== 0) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = chr((0xff << (8 - $rem)) & 0xff);
        return (ord($ipBin[$bytes]) & ord($mask)) === (ord($subnetBin[$bytes]) & ord($mask));
    }
}
