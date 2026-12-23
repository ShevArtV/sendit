<?php

require_once __DIR__ . '/clientip.class.php';

/**
 * Лимиты отправки форм за час, по имени пресета: на сессию посетителя, на получателя письма
 * и общий, заметно более высокий потолок на адрес клиента. Посетители за общим адресом
 * (офис, мобильный оператор, прокси) друг другу не мешают.
 */
class siRateLimit
{
    /** Окно учёта, секунд. */
    public const WINDOW = 3600;
    public const CLASS_NAME = 'siRateLimit';
    /** Нижние границы потолков за окно: на одного получателя и на один адрес. */
    private const RECIPIENT_MIN = 5;
    private const ADDRESS_MIN = 20;

    /** @var array<string,string> слой → ключ записи */
    private array $anchors = [];
    private int $addressFactor;
    private \modX $modx;

    public function __construct(\modX $modx, string $sessionId, string $recipient = '')
    {
        $this->modx = $modx;
        $this->addressFactor = siClientIp::limitFactor($modx);
        $anchors = [
            'session' => $sessionId,
            'recipient' => mb_strtolower(trim($recipient), 'UTF-8'),
            'address' => (string)siClientIp::resolve($modx),
        ];
        foreach ($anchors as $layer => $value) {
            if ($value !== '') {
                $this->anchors[$layer] = 'rate_' . md5($layer . '|' . $value);
            }
        }
    }

    /**
     * @param string $limitKey имя пресета
     * @param int $max отправок на сессию за окно
     * @param int $pause пауза между отправками, сек
     * @return array{0:string,1:int} ['', 0] — можно; ['count', max] или ['pause', осталось секунд]
     */
    public function check(string $limitKey, int $max, int $pause): array
    {
        $now = time();
        foreach ($this->ceilings($max) as $layer => $ceiling) {
            $times = $this->times($layer, $limitKey, $now);
            if (count($times) >= $ceiling) {
                return ['count', $max];
            }
            if ($layer === 'session' && $times && $now - max($times) < $pause) {
                return ['pause', $pause - ($now - max($times))];
            }
        }
        return ['', 0];
    }

    /**
     * Учитывает отправку.
     * @param string $limitKey
     * @return void
     */
    public function hit(string $limitKey): void
    {
        $now = time();
        foreach (array_keys($this->anchors) as $layer) {
            $times = $this->times($layer, $limitKey, $now);
            $times[] = $now;
            $this->store($layer, $limitKey, $times);
        }
    }

    /**
     * Форма не прошла валидацию, письма не было: квоту посетителя и получателя возвращаем,
     * обращение с адреса остаётся учтённым.
     * @param string $limitKey
     * @return void
     */
    public function refund(string $limitKey): void
    {
        foreach (['session', 'recipient'] as $layer) {
            if (!isset($this->anchors[$layer])) {
                continue;
            }
            $times = $this->times($layer, $limitKey, time());
            array_pop($times);
            $this->store($layer, $limitKey, $times);
        }
    }

    /**
     * @param int $max
     * @return array<string,int>
     */
    private function ceilings(int $max): array
    {
        $all = [
            'session' => $max,
            'recipient' => max(self::RECIPIENT_MIN, $max * 2),
            'address' => max(self::ADDRESS_MIN, $max * 10) * $this->addressFactor,
        ];
        return array_intersect_key($all, $this->anchors);
    }

    /**
     * @param string $layer
     * @param string $limitKey
     * @param int $now
     * @return int[]
     */
    private function times(string $layer, string $limitKey, int $now): array
    {
        $times = $this->limits($layer)[$limitKey] ?? [];
        return array_values(array_filter((array)$times, static function ($time) use ($now) {
            return is_int($time) && $now - $time < self::WINDOW;
        }));
    }

    /**
     * @param string $layer
     * @return array
     */
    private function limits(string $layer): array
    {
        $record = SendIt::getSession($this->modx, $this->anchors[$layer], self::CLASS_NAME);
        return is_array($record['limits'] ?? null) ? $record['limits'] : [];
    }

    /**
     * @param string $layer
     * @param string $limitKey
     * @param int[] $times
     * @return void
     */
    private function store(string $layer, string $limitKey, array $times): void
    {
        $limits = $this->limits($layer);
        $limits[$limitKey] = $times;
        SendIt::setSession($this->modx, ['limits' => $limits], $this->anchors[$layer], self::CLASS_NAME);
    }
}
