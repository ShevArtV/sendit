<?php

include_once dirname(__DIR__) . '/siLogger.class.php';

/**
 * Поиск пользователя по одному или нескольким полям modUser / modUserProfile (email, телефон, логин).
 *
 * Телефон сравнивается цифрами: маска ввода и маска в профиле могут не совпадать, российский
 * номер мог быть сохранён и с 7, и с 8 в начале.
 */
class siUserFinder
{
    public const MATCH_TYPED = 'typed';
    public const MATCH_ALL = 'all';
    public const MULTIPLE_DENY = 'deny';
    public const MULTIPLE_FIRST = 'first';

    private const PHONE_PATTERN = '/^[\d\s()+\-]+$/';
    private const MAX_USERS = 10;

    private \modX $modx;
    private array $fields;
    private string $match;
    private string $multiple;

    /**
     * @param \modX $modx
     * @param array $fields поля в порядке поиска
     * @param string $match typed — значение ищется только в полях своего вида; all — во всех полях
     * @param string $multiple deny — несколько найденных пользователей = никого; first — первый по порядку
     */
    public function __construct(\modX $modx, array $fields, string $match = self::MATCH_TYPED, string $multiple = self::MULTIPLE_DENY)
    {
        $this->modx = $modx;
        $this->fields = self::parseFields($fields);
        $this->match = $match === self::MATCH_ALL ? self::MATCH_ALL : self::MATCH_TYPED;
        $this->multiple = $multiple === self::MULTIPLE_FIRST ? self::MULTIPLE_FIRST : self::MULTIPLE_DENY;
    }

    /**
     * Поиск по нескольким полям: параметры пресета authFields, authFieldMatch, authMultiple
     * важнее настроек si_auth_fields, si_auth_field_match, si_auth_multiple.
     * @param \modX $modx
     * @param array $config
     * @return self
     */
    public static function fromConfig(\modX $modx, array $config): self
    {
        $option = static function (string $param, string $setting, string $default) use ($modx, $config): string {
            $value = trim((string)($config[$param] ?? ''));
            return $value !== '' ? $value : trim((string)$modx->getOption($setting, null, $default, true));
        };
        return new self(
            $modx,
            explode(',', $option('authFields', 'si_auth_fields', 'email,phone,mobilephone,username')),
            $option('authFieldMatch', 'si_auth_field_match', self::MATCH_TYPED),
            $option('authMultiple', 'si_auth_multiple', self::MULTIPLE_DENY)
        );
    }

    /**
     * Один пользователь по правилу si_auth_multiple; при deny и нескольких совпадениях — пустая строка.
     * @param string $value
     * @return string username или пустая строка
     */
    public function resolve(string $value): string
    {
        $usernames = $this->find($value);
        if (count($usernames) > 1 && $this->multiple === self::MULTIPLE_DENY) {
            (new siLogger($this->modx))->write('Найдено несколько пользователей, вход отклонён (si_auth_multiple=deny)', [
                'fields' => $this->candidateFields($value),
                'users' => $usernames,
            ], 'warning', 'auth');
        }
        return self::pick($usernames, $this->multiple);
    }

    /**
     * Все найденные username: по полям в заданном порядке, внутри поля — по id.
     * @param string $value
     * @return array
     */
    public function find(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }
        $usernames = [];
        foreach ($this->candidateFields($value) as $field) {
            foreach ($this->findByField($field, $value) as $username) {
                $usernames[$username] = $username;
            }
            if (count($usernames) >= self::MAX_USERS) {
                break;
            }
        }
        return array_values($usernames);
    }

    /**
     * @param array $usernames
     * @param string $multiple
     * @return string
     */
    public static function pick(array $usernames, string $multiple): string
    {
        if (!$usernames || (count($usernames) > 1 && $multiple !== self::MULTIPLE_FIRST)) {
            return '';
        }
        return (string)reset($usernames);
    }

    /**
     * Поля, в которых имеет смысл искать значение.
     * @param string $value
     * @return array
     */
    public function candidateFields(string $value): array
    {
        if ($this->match === self::MATCH_ALL) {
            return $this->fields;
        }
        $type = self::detectType($value);
        return array_values(array_filter($this->fields, static function ($field) use ($type) {
            return self::fieldType($field) === $type;
        }));
    }

    /**
     * Вид введённого значения: email, phone или login.
     * @param string $value
     * @return string
     */
    public static function detectType(string $value): string
    {
        $value = trim($value);
        if (strpos($value, '@') !== false) {
            return 'email';
        }
        if (self::isPhone($value) && strlen(preg_replace('/\D+/', '', $value)) >= 5) {
            return 'phone';
        }
        return 'login';
    }

    /**
     * Вид поля: email, phone (все поля с phone в имени) или login.
     * @param string $field
     * @return string
     */
    public static function fieldType(string $field): string
    {
        $field = strtolower($field);
        if ($field === 'email') {
            return 'email';
        }
        return strpos($field, 'phone') !== false ? 'phone' : 'login';
    }

    /**
     * @param string $value
     * @return bool
     */
    public static function isPhone(string $value): bool
    {
        return (bool)preg_match(self::PHONE_PATTERN, trim($value));
    }

    /**
     * Цифры номера, российский 8XXXXXXXXXX сводится к 7XXXXXXXXXX.
     * @param string $value
     * @return string
     */
    public static function phoneDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value);
        return strlen($digits) === 11 && $digits[0] === '8' ? '7' . substr($digits, 1) : $digits;
    }

    /**
     * Российский номер мог быть сохранён и с 7, и с 8 в начале.
     * @param string $digits
     * @return array
     */
    public static function phoneVariants(string $digits): array
    {
        if (strlen($digits) === 11 && in_array($digits[0], ['7', '8'], true)) {
            return ['7' . substr($digits, 1), '8' . substr($digits, 1)];
        }
        return [$digits];
    }

    /**
     * @param array $fields
     * @return array
     */
    private static function parseFields(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            $field = trim((string)$field);
            if ($field !== '' && preg_match('/^\w+$/', $field)) {
                $result[$field] = $field;
            }
        }
        return array_values($result);
    }

    /**
     * @param string $field
     * @param string $value
     * @return array
     */
    private function findByField(string $field, string $value): array
    {
        if (array_key_exists($field, $this->modx->getFields('modUser'))) {
            $column = 'modUser.' . $field;
        } elseif (array_key_exists($field, $this->modx->getFields('modUserProfile'))) {
            $column = 'Profile.' . $field;
        } else {
            return [];
        }
        $q = $this->modx->newQuery('modUser');
        $q->leftJoin('modUserProfile', 'Profile');
        if (self::isPhone($value)) {
            $stripped = $column;
            foreach ([' ', '-', '(', ')', '+'] as $char) {
                $stripped = "REPLACE({$stripped}, '{$char}', '')";
            }
            $quoted = array_map([$this->modx, 'quote'], self::phoneVariants(self::phoneDigits($value)));
            $q->where($stripped . ' IN (' . implode(',', $quoted) . ')');
        } else {
            $q->where([$column => $value]);
        }
        $q->select('modUser.username');
        $q->sortby('modUser.id', 'ASC');
        $q->limit(self::MAX_USERS);
        return ($q->prepare() && $q->stmt->execute()) ? $q->stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    }
}
