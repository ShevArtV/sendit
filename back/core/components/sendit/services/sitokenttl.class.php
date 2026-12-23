<?php

/**
 * Срок жизни токена SendIt (sitoken).
 *
 * Токен переиспользуется, пока моложе si_token_ttl; старше — выдаётся новый, а предыдущий ещё
 * si_token_grace секунд принимается action.php (гонка фонового запроса с загрузкой другой страницы).
 * Хранится в данных si_sessions: sitoken, sitoken_at, sitoken_prev, sitoken_prev_till.
 * Токен «на всю сессию» намеренно не делается: это антиспам.
 */
class SiTokenTtl
{
    const DEFAULT_TTL = 900;
    const DEFAULT_GRACE = 60;
    /** Экшен token выдаёт новый токен, если действующему осталось жить меньше этого, секунд. */
    const REFRESH_MIN_LEFT = 120;

    /**
     * Токен для страницы: действующий переиспользуется, пока ему осталось жить больше $minLeft секунд,
     * иначе заменяется новым, прежний запоминается на GRACE секунд.
     */
    public static function issue(modX $modx, array $session, int $minLeft = 0): array
    {
        $now = time();
        if (!empty($session['sitoken']) && $now - (int)($session['sitoken_at'] ?? 0) < self::ttl($modx) - $minLeft) {
            return [
                'sitoken' => $session['sitoken'],
                'sitoken_at' => (int)$session['sitoken_at'],
                'sitoken_prev' => $session['sitoken_prev'] ?? '',
                'sitoken_prev_till' => (int)($session['sitoken_prev_till'] ?? 0),
            ];
        }
        return [
            'sitoken' => bin2hex(random_bytes(16)),
            'sitoken_at' => $now,
            'sitoken_prev' => $session['sitoken'] ?? '',
            'sitoken_prev_till' => $now + self::grace($modx),
        ];
    }

    /**
     * Поля токена в куке SendIt: JS по sitokenexp обновляет токен до истечения, sitime — часы сервера
     * на момент выдачи, по ним JS поправляет расхождение со своими часами.
     */
    public static function cookieData(modX $modx, array $token): array
    {
        return [
            'sitoken' => $token['sitoken'],
            'sitokenexp' => (int)$token['sitoken_at'] + self::ttl($modx),
            'sitime' => time(),
        ];
    }

    /**
     * Экшен token: свежий токен без загрузки страницы. Требует того же, что выдача на странице, —
     * сессию SendIt (кука siSession), и вдобавок запрос с этого же сайта.
     * Пишет токен в сессию и в куку SendIt, возвращает поля куки или null при отказе.
     */
    public static function refresh(modX $modx): ?array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_COOKIE['siSession']) || !self::isSameOrigin()) {
            return null;
        }
        $token = self::issue($modx, SendIt::getSession($modx), self::REFRESH_MIN_LEFT);
        SendIt::setSession($modx, $token);

        $data = self::cookieData($modx, $token);
        $cookie = !empty($_COOKIE['SendIt']) ? json_decode($_COOKIE['SendIt'], true) : [];
        $secure = ($modx->getOption('server_protocol') === 'https')
            || (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off');
        setcookie('SendIt', json_encode(array_merge(is_array($cookie) ? $cookie : [], $data)), [
            'expires' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        return $data;
    }

    private static function isSameOrigin(): bool
    {
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if ($site !== '') {
            return $site === 'same-origin';
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        return $origin !== '' && parse_url($origin, PHP_URL_HOST) === parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    }

    public static function isValid(modX $modx, array $session, string $token): bool
    {
        if ($token === '') {
            return false;
        }
        $now = time();
        if (!empty($session['sitoken']) && hash_equals((string)$session['sitoken'], $token)) {
            return $now - (int)($session['sitoken_at'] ?? 0) < self::ttl($modx);
        }
        return !empty($session['sitoken_prev'])
            && hash_equals((string)$session['sitoken_prev'], $token)
            && $now <= (int)($session['sitoken_prev_till'] ?? 0);
    }

    private static function ttl(modX $modx): int
    {
        $ttl = (int)$modx->getOption('si_token_ttl', null, self::DEFAULT_TTL);
        return $ttl > 0 ? $ttl : self::DEFAULT_TTL;
    }

    private static function grace(modX $modx): int
    {
        $grace = (int)$modx->getOption('si_token_grace', null, self::DEFAULT_GRACE);
        return $grace > 0 ? $grace : self::DEFAULT_GRACE;
    }
}
