<?php

include_once __DIR__ . '/cabinet.class.php';

/**
 * Поля оформления заказа, выбранные в кабинете (повтор заказа, сохранённый адрес).
 *
 * Сниппет msOrder у авторизованного покупателя заново пишет в заказ поля профиля, поэтому значения
 * держатся в сессии SendIt и подставляются плагином на msOnBeforeAddToOrder, пока покупатель
 * не поправит поле сам. Адрес по умолчанию становится выбором только через applyDefault().
 */
class siOrderFields
{
    public const ADDRESS_FIELDS = [
        'receiver', 'phone', 'email', 'country', 'index', 'region', 'city', 'metro',
        'street', 'building', 'entrance', 'floor', 'room', 'comment', 'text_address',
    ];
    /** контактные поля: адрес без них не затирает данные профиля */
    public const CONTACT_FIELDS = ['receiver', 'phone', 'email'];
    private const SESSION_KEY = 'cabinetOrderFields';
    /** id покупателя, сделавшего выбор: кука siSession переживает выход, адрес не должен достаться следующему вошедшему */
    private const SESSION_OWNER_KEY = 'cabinetOrderFieldsUser';

    /** @var array|null выбранные поля на время запроса */
    private static ?array $fields = null;

    /**
     * Ключи полей адреса: штатные поля заказа miniShop2 и поля сайта из настройки si_cabinet_address_fields.
     * @param \modX $modx
     * @return string[]
     */
    public static function addressFields(\modX $modx): array
    {
        $extra = array_map('trim', explode(',', (string)$modx->getOption('si_cabinet_address_fields', null, '')));
        return array_values(array_unique(array_merge(self::ADDRESS_FIELDS, array_filter($extra))));
    }

    /**
     * Записывает поля в заказ через order->add() и запоминает их для подстановки на странице оформления.
     * Пустая строка очищает поле заказа, null и массивы пропускаются.
     * @param \modX $modx
     * @param miniShop2 $ms2
     * @param array $fields
     * @return array поля, которые заказ принял
     */
    public static function apply(\modX $modx, $ms2, array $fields): array
    {
        $fields = array_filter($fields, static function ($value) {
            return $value !== null && !is_array($value);
        });
        self::store($modx, $fields);
        $applied = [];
        foreach ($fields as $key => $value) {
            $response = $ms2->order->add($key, $value);
            if (is_string($response)) {
                $response = json_decode($response, true);
            }
            if (!empty($response['success'])) {
                $applied[$key] = $response['data'][$key] ?? $value;
            }
        }
        return $applied;
    }

    /**
     * Поля адреса, которых нет в переданном, становятся пустыми, чтобы в заказе не осталось хвостов прошлого адреса.
     * Контактные поля не трогаются.
     * @param \modX $modx
     * @param array $address
     * @return array
     */
    public static function fillAddress(\modX $modx, array $address): array
    {
        return array_merge(array_fill_keys(array_diff(self::addressFields($modx), self::CONTACT_FIELDS), ''), $address);
    }

    /**
     * Делает адрес по умолчанию выбором покупателя, если выбора ещё не было и адрес в заказе пуст.
     * Пустой массив в сессии — покупатель от выбора отказался: до clear() адрес не подставляется.
     * @param \modX $modx
     * @param miniShop2 $ms2 сервис, инициализированный в текущем контексте
     * @return bool подставлен ли адрес
     */
    public static function applyDefault(\modX $modx, $ms2): bool
    {
        if (!self::isBuyer($modx)
            || !in_array('addresses', siCabinet::getEnabledActions($modx), true)
            || self::stored($modx) !== null) {
            return false;
        }
        $order = (array)$ms2->order->get();
        foreach (array_diff(self::addressFields($modx), self::CONTACT_FIELDS) as $key) {
            if (($order[$key] ?? '') !== '') {
                return false;
            }
        }
        include_once __DIR__ . '/addresses.class.php';
        $address = siUserAddresses::getDefaultFields($modx, (int)$modx->user->get('id'));
        if (!$address) {
            return false;
        }
        self::apply($modx, $ms2, self::fillAddress($modx, $address));
        return true;
    }

    /**
     * Обработчик msOnBeforeAddToOrder.
     * @param \modX $modx
     * @param string $key
     * @param mixed $value
     * @return mixed|null значение для подстановки или null, если подменять нечего
     */
    public static function onBeforeAddToOrder(\modX $modx, string $key, $value)
    {
        if (!self::isBuyer($modx)) {
            return null;
        }
        $fields = self::get($modx);
        if (!array_key_exists($key, $fields)) {
            return null;
        }
        // ms2_action есть только у запросов формы оформления: покупатель правит поле сам — выбор кабинета больше не держим
        if (!empty($_REQUEST['ms2_action'])) {
            if ((string)$fields[$key] !== (string)$value) {
                unset($fields[$key]);
                self::store($modx, $fields);
            }
            return null;
        }
        return $fields[$key];
    }

    /**
     * @param \modX $modx
     * @return void
     */
    public static function clear(\modX $modx): void
    {
        self::$fields = null;
        if (!empty($_COOKIE['siSession'])) {
            SendIt::setSession($modx, [self::SESSION_KEY => null]);
        }
    }

    /**
     * Поля выбора из сессии; без выбора — пустой массив.
     * @param \modX $modx
     * @return array
     */
    public static function get(\modX $modx): array
    {
        if (self::$fields === null) {
            self::$fields = self::stored($modx) ?? [];
        }
        return self::$fields;
    }

    /**
     * @param \modX $modx
     * @return bool вошедший покупатель с сессией SendIt
     */
    private static function isBuyer(\modX $modx): bool
    {
        return !empty($_COOKIE['siSession']) && $modx->user->isAuthenticated($modx->context->get('key'));
    }

    /**
     * @param \modX $modx
     * @return array|null выбор текущего покупателя; null — выбора не было, [] — покупатель от него отказался
     */
    private static function stored(\modX $modx): ?array
    {
        $session = SendIt::getSession($modx);
        $fields = $session[self::SESSION_KEY] ?? null;
        $userId = (int)$modx->user->get('id');
        // без владельца — выбор, сделанный до обновления на 2.14.0
        return is_array($fields) && (int)($session[self::SESSION_OWNER_KEY] ?? $userId) === $userId ? $fields : null;
    }

    /**
     * @param \modX $modx
     * @param array $fields
     * @return void
     */
    private static function store(\modX $modx, array $fields): void
    {
        self::$fields = $fields;
        SendIt::setSession($modx, [
            self::SESSION_KEY => $fields,
            self::SESSION_OWNER_KEY => (int)$modx->user->get('id'),
        ]);
    }
}
