<?php

/**
 *
 */
include_once dirname(__FILE__) . '/siLogger.class.php';

class Identification
{
    /**
     * @var modX
     */
    public \modX $modx;
    /**
     * @var array
     */
    public array $config;
    /**
     * @var object
     */
    public object $hook;
    /**
     * @var array
     */
    public array $values;
    /**
     * @var int
     */
    private int $version;

    /**
     * @param \modX $modx A reference to the Modx instance
     * @param array $config
     * @param object $hook
     */
    function __construct(\modX $modx, object $hook, array $config = array())
    {
        $this->modx = $modx;
        $this->config = $config;
        $this->hook = $hook;
        $this->values = $hook->getValues();
        $version = $modx->getVersionData();
        $this->version = (int)$version['version'];
    }

    public function generateUsername(): string
    {
        return 'user_' . time() . '_' . $this->generateCode($this->modx, 'code', 4);
    }

    /**
     * @return bool
     */
    public function register(): bool
    {
        $email = $this->values['email'] ?? '';
        $passwordField = !empty($this->config['passwordField']) ? $this->config['passwordField'] : 'password';
        $usernameField = !empty($this->config['usernameField']) ? $this->config['usernameField'] : 'username';

        if ($usernameField === 'username' && empty($this->values[$usernameField])) {
            $this->values[$usernameField] = $this->generateUsername();
        } else {
            $this->values['username'] = $this->values[$usernameField];
        }

        if (empty($this->values['email'])) {
            $this->values['email'] = ($this->values[$usernameField] ?? time()) . '@' . $this->modx->getOption('http_host');
        }

        $activation = $this->config['activation'] ?? false;
        $moderate = $this->config['moderate'] ?? false;
        $activationResourceId = $this->config['activationResourceId'] ?? $this->modx->getOption('site_start', '', 1);
        require_once __DIR__ . '/existingaccount.class.php';
        $ownerEmail = siExistingAccount::applies($this->modx, $this->config)
            ? siExistingAccount::ownerEmail($this->modx, $this->config, (string)$email)
            : '';
        $visitor = $this->modx->user;
        $this->modx->user = $this->modx->getObject('modUser', 1);

        $groups = $this->resolveRegisterGroups();

        $generated = empty($this->values[$passwordField]);
        if ($generated) {
            $this->values[$passwordField] = $this->generateCode($this->modx, 'pass', 10);
        }
        $password = (string)$this->values[$passwordField];

        // в процессор уходят только разрешённые поля профиля; права, статус, группы и extended
        // задаёт сервер, из формы они не принимаются
        $values = self::allowedValues($this->values, $this->config['registerFields'] ?? '');
        $values['username'] = $this->values[$usernameField];
        // занятый адрес: процессор без почты учётку не создаст, но проверит остальные поля
        $values['email'] = $ownerEmail === '' ? $this->values['email'] : '';
        $values[$passwordField] = $password;
        $values['password'] = $password;
        $values['specifiedpassword'] = $password;
        $values['confirmpassword'] = $password;
        $values['passwordgenmethod'] = 'none';
        $values['passwordnotifymethod'] = 's';
        $values['extended'] = $this->buildRegisterExtended();

        if ($groups) {
            $values['groups'] = $groups;
        }
        if (!$activation) {
            $values['active'] = 1;
        }
        if ($moderate) {
            $values['blocked'] = 1;
        }

        // пароль, заданный пользователем, не оставляем в полях формы
        $this->stripSecretFields();
        if ($generated) {
            // пароль придумал сайт: пользователь узнает его только из письма
            $this->hook->setValue('password', $password);
        }
        $this->hook->setValue('username', $this->values[$usernameField]);

        $processorName = $this->version === 2 ? '/security/user/create' : 'Security/User/Create';
        $response = $this->modx->runProcessor($processorName, $values);

        if ($errors = $response->getFieldErrors()) {
            $failed = false;
            foreach ($errors as $error) {
                $key = $error->getField();
                if ($error->getField() === 'username') {
                    $key = $usernameField;
                }
                if (in_array($error->getField(), ['password', 'specifiedpassword'])) {
                    $key = $passwordField;
                }
                if ($ownerEmail !== '' && $key === 'email') {
                    continue;
                }
                $this->hook->addError($key, $error->getMessage());
                $failed = true;
            }
            if ($failed || $ownerEmail === '') {
                $this->modx->user = null;
                return false;
            }
        }
        if ($ownerEmail !== '') {
            $this->modx->user = $visitor;
            siExistingAccount::prepareLetter($this->modx, $this->hook, $this->config, $ownerEmail);
            $this->keepOutOfSavedForm(['password', 'confirmUrl']);
            return true;
        }

        $this->modx->user = $this->modx->getObject('modUser', $response->response['object']['id']);

        if ($activation && !empty($email) && !empty($activationResourceId)) {
            $confirmUrl = $this->getConfirmUrl($activationResourceId);
            $this->hook->setValue('confirmUrl', $confirmUrl);
        }

        $this->keepOutOfSavedForm(['password', 'confirmUrl']);

        if (!empty($this->config['autoLogin']) && !$activation && !$moderate) {
            return $this->login();
        }
        return true;
    }

    /**
     * @param string $username
     * @param modX $modx
     * @param array|null $properties
     * @return bool
     */
    public static function loginWithoutPass(string $username, \modX $modx, ?array $properties = []): bool
    {
        $lifetime = (int)$modx->getOption('session_cookie_lifetime', null,0);
        $contexts = !empty($properties['authenticateContexts']) ? explode(',', $properties['authenticateContexts']) : ['web'];
        $q = $modx->newQuery('modUser');
        $q->leftJoin('modUserProfile', 'Profile');
        $q->select($modx->getSelectColumns('modUser', 'modUser', '', array('id', 'username', 'active')));
        $q->select($modx->getSelectColumns('modUserProfile', 'Profile', '', array('blocked')));
        $q->where(['modUser.username' => $username, 'modUser.active' => 1, 'Profile.blocked' => 0]);
        $user = $modx->getObject('modUser', $q);

        if (!$user) {
            (new siLogger($modx))->write("Пользователь {$username} не существует, не активирован или заблокирован", ['username' => $username], 'warning', 'auth');
            return false;
        }

        // Новый идентификатор сессии при входе без пароля — чтобы заранее зафиксированный
        // гостевой session_id не стал идентификатором уже вошедшего пользователя.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $session_id = session_id();
        foreach ($contexts as $ctx) {
            $user->addSessionContext($ctx);
            $_SESSION['modx.' . $ctx . '.session.cookie.lifetime'] = $properties['rememberme'] ? $lifetime : 0;
        }
        $modx->user = $user;

        $modx->invokeEvent('OnWebLogin', array(
            'user' => $user,
            'attributes' => $properties['rememberme'] ?? 0,
            'lifetime' => $modx->getOption('session_gc_maxlifetime'),
            'loginContext' => $modx->context->key,
            'addContexts' => $properties['authenticateContexts'] ?? '',
            'session_id' => $session_id
        ));

        $user = $modx->getObject('modUser', $q);
        $profile = $user->getOne('Profile');
        $extended = $profile->get('extended');
        unset($extended['autologin']);
        $profile->set('extended', $extended);
        $profile->save();

        return true;
    }

    /**
     * @return bool
     */
    public function login(): bool
    {
        $passwordField = !empty($this->config['passwordField']) ? $this->config['passwordField'] : 'password';
        $usernameField = !empty($this->config['usernameField']) ? $this->config['usernameField'] : 'username';
        $errorField = $this->config['errorFieldName'] ?? 'errorLogin';

        if (empty($this->values[$usernameField]) || empty($this->values[$passwordField])) {
            (new siLogger($this->modx))->write('Не заполнен логин или пароль при авторизации', [
                'usernameField' => $usernameField,
                'passwordField' => $passwordField,
            ], 'debug', 'auth');
            $this->hook->addError($errorField, $this->modx->lexicon('si_msg_login_err'));
            return false;
        }

        if (!$username = $this->getUsername($usernameField, $this->values[$usernameField])) {
            $this->hook->addError($errorField, $this->modx->lexicon(self::hideUser($this->modx, $this->config) ? 'si_msg_auth_failed' : 'si_msg_username_err'));
            return false;
        }

        if ($error = $this->authenticate($username, (string)$this->values[$passwordField])) {
            $this->hook->addError($errorField, $error);
            return false;
        }
        return true;
    }

    /**
     * Вход по паролю процессором MODX (его же блокировка по failed_login_attempts).
     * @param string $username
     * @param string $password
     * @return string текст ошибки или пустая строка при успехе
     */
    public function authenticate(string $username, string $password): string
    {
        $c = [
            'login_context' => $this->modx->context->key,
            'add_contexts' => $this->config['authenticateContexts'] ?? '',
            'username' => $username,
            'password' => $password,
            'rememberme' => $this->values['rememberme'] ?? 0,
        ];
        $processorName = $this->version === 2 ? '/security/login' : 'Security/Login';
        $response = $this->modx->runProcessor($processorName, $c);
        if (!$response->isError()) {
            return '';
        }
        // «заблокирован», «не активирован» и т.п. выдают, что аккаунт существует
        return self::hideUser($this->modx, $this->config) ? $this->modx->lexicon('si_msg_auth_failed') : (string)$response->getMessage();
    }

    /**
     * Группы из строки «группа[:роль[:ранг]],…»: пустые элементы отбрасываются,
     * иначе пустой usergroups давал группу '' и регистрация падала.
     * @param mixed $groups
     * @return array
     */
    public static function parseUserGroups($groups): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)$groups)), 'strlen'));
    }

    /**
     * Сообщения не раскрывают, есть ли пользователь: параметр пресета authHideUser важнее настройки si_auth_hide_user.
     * @param \modX $modx
     * @param array $config
     * @return bool
     */
    public static function hideUser(\modX $modx, array $config): bool
    {
        if (isset($config['authHideUser']) && $config['authHideUser'] !== '') {
            return (bool)$config['authHideUser'];
        }
        return (bool)$modx->getOption('si_auth_hide_user', null, true);
    }

    /**
     * Пользователь по одному полю (usernameField пресета); телефон сравнивается цифрами.
     * @param string $key
     * @param mixed $value
     * @return string username или пустая строка
     */
    public function getUsername(string $key, $value)
    {
        include_once __DIR__ . '/auth/userfinder.class.php';
        return (new siUserFinder($this->modx, [$key], siUserFinder::MATCH_ALL, siUserFinder::MULTIPLE_FIRST))->find((string)$value)[0] ?? '';
    }

    public function getTableColumns($className)
    {
        $tableName = $this->modx->getTableName($className);
        $tableName = str_replace('`', '\'', $tableName);
        $sql = "SELECT COLUMN_NAME 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_NAME = $tableName";
        $stmt = $this->modx->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Служебные поля modUser/modUserProfile, которые форма не задаёт НИКОГДА — даже будучи
     * перечисленными в updateFields/registerFields. Права, статус, групповое членство и
     * идентификаторы задаёт только сервер из доверенного конфига пресета.
     */
    private const PROTECTED_FIELDS = [
        'id', 'internalKey', 'sudo', 'primary_group', 'class_key', 'hash_class', 'salt', 'cachepwd',
        'remote_key', 'remote_data', 'session_stale', 'sessionid', 'createdon',
        'active', 'blocked', 'blockeduntil', 'groups', 'context_key',
    ];

    /**
     * Служебные ключи extended: из формы не принимаются, их выставляет только сервер
     * (автовход, срок активации, одноразовый секрет восстановления).
     */
    private const PROTECTED_EXTENDED = [
        'autologin', 'authenticateContexts', 'activate_before', 'activate_pass_before',
        'temp_password', 'reset_token', 'reset_before', 'activate_token',
    ];

    /** Поля пароля, которые нельзя оставлять в наборе полей формы (FormItSaveForm, письма, чанки). */
    private const SECRET_FORM_FIELDS = [
        'password', 'password_confirm', 'confirmpassword', 'specifiedpassword', 'passwordconfirm',
    ];

    /**
     * Правка своего профиля. Пишутся только поля из updateFields пресета (пусто — все поля формы, кроме служебных).
     * Чужой профиль (поле uid) правит только менеджер с правом save_user; без входа — ошибка.
     * @return bool
     */
    public function update(): bool
    {
        $errorField = $this->config['errorFieldName'] ?? 'errors';
        if (!$this->modx->user->isAuthenticated($this->modx->context->get('key'))) {
            $this->hook->addError($errorField, $this->modx->lexicon('si_msg_not_authenticated'));
            return false;
        }

        $user = $this->modx->user;
        if (!empty($this->values['uid']) && (int)$this->values['uid'] !== (int)$user->get('id')) {
            if (!$this->canEditUsers()) {
                $this->hook->addError($errorField, $this->modx->lexicon('si_msg_uid_denied'));
                return false;
            }
            $user = $this->modx->getObject('modUser', (int)$this->values['uid']);
            if (!$user) {
                $this->hook->addError($errorField, $this->modx->lexicon('si_msg_user_not_found'));
                return false;
            }
        }

        $values = self::allowedValues($this->values, $this->config['updateFields'] ?? '');
        $profile = $user->getOne('Profile');
        $profileData = $profile->toArray();
        if (array_key_exists('extended', $values)) {
            // служебные ключи extended из формы не принимаем — их задаёт только сервер
            $extended = self::stripServiceExtended($this->decodeExtended($values['extended']));
            $values['extended'] = array_merge($profileData['extended'] ?? [], $extended);
        }
        // пароль сменили вручную — гасим ещё живую ссылку восстановления, иначе она откатит пароль
        if (!empty($values['password'])) {
            $values['extended'] = $values['extended'] ?? ($profileData['extended'] ?? []);
            unset(
                $values['extended']['activate_pass_before'],
                $values['extended']['temp_password'],
                $values['extended']['reset_token'],
                $values['extended']['reset_before']
            );
            $this->stripSecretFields();
        }
        if (array_key_exists('dob', $values)) {
            $values['dob'] = !empty($values['dob']) ? strtotime($values['dob']) : $profile->get('dob');
        }
        $userData = $user->toArray();
        unset($userData['password']);
        unset($userData['cachepwd']);

        $user->fromArray(array_merge($userData, $values));
        $profile->fromArray(array_merge($profileData, $values));
        $user->save();
        $profile->save();

        $this->modx->invokeEvent('siOnUserUpdate', array(
            'user' => $user,
            'profile' => $profile,
            'data' => $values
        ));
        return true;
    }

    /**
     * @return bool вошёл в админку и может сохранять пользователей
     */
    private function canEditUsers(): bool
    {
        $mgr = $this->modx->user->hasSessionContext('mgr') ? $this->modx->getContext('mgr') : null;
        return $mgr && $mgr->checkPolicy('save_user');
    }

    /**
     * Значения формы, разрешённые к записи в modUser/modUserProfile. Пустой список полей —
     * все поля формы; непустой — только названные. Служебные поля (PROTECTED_FIELDS) и uid
     * вычёркиваются ВСЕГДА, даже если перечислены в списке.
     * @param array $values
     * @param mixed $fields список через запятую; пусто — все значения, кроме служебных
     * @return array
     */
    public static function allowedValues(array $values, $fields): array
    {
        unset($values['uid']);
        $fields = array_values(array_filter(array_map('trim', explode(',', (string)$fields)), 'strlen'));
        $allowed = $fields ? array_intersect_key($values, array_flip($fields)) : $values;
        return array_diff_key($allowed, array_flip(self::PROTECTED_FIELDS));
    }

    /**
     * Группы при регистрации: из доверенного `usergroups` пресета (роль/ранг — оттуда же), либо —
     * если задан `usergroupsField` — из названного поля формы принимается только выбор имени группы
     * из белого списка `allowedUsergroups`; роль и ранг берутся из записи белого списка, не из
     * присланной строки. Нет совпадений или список пуст — доверенные usergroups пресета.
     * @return array
     */
    private function resolveRegisterGroups(): array
    {
        $trusted = $this->parseGroupMap($this->config['usergroups'] ?? '');
        $field = $this->config['usergroupsField'] ?? '';

        if ($field !== '' && array_key_exists($field, $this->values)) {
            $allowed = $this->parseGroupMap($this->config['allowedUsergroups'] ?? '');
            $raw = $this->values[$field];
            $raw = is_array($raw) ? $raw : $this->splitList((string)$raw);
            $selected = [];
            foreach ($raw as $item) {
                $name = trim(explode(':', (string)$item)[0]);
                if ($name !== '' && isset($allowed[$name])) {
                    $selected[$name] = $allowed[$name];
                }
            }
            $source = $selected ?: $trusted;
        } else {
            $source = $trusted;
        }

        return array_values($source);
    }

    /**
     * Карта групп из строки конфига пресета: «имя[:роль[:ранг]]» через запятую.
     * Роль/ранг берутся только отсюда (из доверенного конфига), не из формы.
     * @param mixed $list
     * @return array
     */
    private function parseGroupMap($list): array
    {
        $map = [];
        foreach ($this->splitList($list) as $k => $item) {
            $parts = explode(':', (string)$item);
            $name = trim($parts[0]);
            if ($name === '') {
                continue;
            }
            $map[$name] = [
                'usergroup' => $name,
                'role' => (isset($parts[1]) && $parts[1] !== '') ? $parts[1] : 1,
                'rank' => (isset($parts[2]) && $parts[2] !== '') ? $parts[2] : $k,
            ];
        }
        return $map;
    }

    /**
     * extended для регистрации: пользовательские ключи формы сохраняем, служебные выкидываем,
     * автовход добавляет только сервер по autoLogin пресета.
     * @return array
     */
    private function buildRegisterExtended(): array
    {
        $extended = self::stripServiceExtended($this->decodeExtended($this->values['extended'] ?? ''));
        if (!empty($this->config['autoLogin'])) {
            $extended['autologin'] = [
                'rememberme' => $this->config['rememberme'] ?? 1,
                'authenticateContexts' => $this->config['authenticateContexts'] ?? 'web',
                'afterLoginRedirectId' => $this->config['afterLoginRedirectId'] ?? '',
            ];
        }
        return $extended;
    }

    /**
     * @param mixed $raw
     * @return array
     */
    private function decodeExtended($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $raw = !empty($raw) ? str_replace('&quot;', '"', (string)$raw) : '';
        $decoded = $raw ? json_decode($raw, true) : [];
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array $extended
     * @return array
     */
    public static function stripServiceExtended(array $extended): array
    {
        return array_diff_key($extended, array_flip(self::PROTECTED_EXTENDED));
    }

    /**
     * Исключает служебные значения письма из данных, которые сохраняет FormItSaveForm.
     * @param string[] $names
     * @return void
     */
    private function keepOutOfSavedForm(array $names): void
    {
        if (!isset($this->hook->formit->config) || !is_array($this->hook->formit->config)) {
            return;
        }
        $config = &$this->hook->formit->config;
        $fields = !empty($config['formFields'])
            ? array_map('trim', explode(',', (string)$config['formFields']))
            : array_keys((array)$this->hook->fields);
        $config['formFields'] = implode(',', array_diff($fields, $names));
    }

    /**
     * Новый пароль для ссылки сброса. Вычисляется из секрета ссылки и нигде не хранится.
     * @param string $secret
     * @param \modX $modx
     * @return string
     */
    private static function passwordFromSecret(string $secret, \modX $modx): string
    {
        $length = min(40, max(12, (int)$modx->getOption('password_min_length', null, 8)));
        return substr(strtr(base64_encode(hash('sha256', 'password|' . $secret, true)), '+/=', 'xyz'), 0, $length);
    }

    /**
     * Убирает пароль из общего набора полей формы: FormItSaveForm, письма и чанки его не увидят,
     * даже со старым пресетом/чанком сайта (при штатном порядке хуков auth → save).
     * @return void
     */
    private function stripSecretFields(): void
    {
        if (!isset($this->hook->fields) || !is_array($this->hook->fields)) {
            return;
        }
        $passwordField = !empty($this->config['passwordField']) ? $this->config['passwordField'] : 'password';
        foreach (array_merge(self::SECRET_FORM_FIELDS, [$passwordField]) as $f) {
            unset($this->hook->fields[$f]);
        }
    }

    /**
     * @param mixed $list
     * @return array
     */
    private function splitList($list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)$list)), 'strlen'));
    }

    /**
     * Криптослучайный одноразовый секрет для ссылок восстановления/активации (URL-safe).
     * @param int $bytes
     * @return string
     */
    public static function secret(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes(max(16, $bytes))), '+/', '-_'), '=');
    }

    /**
     * Хеш секрета для хранения в профиле: в БД не лежит сам секрет, только его SHA-256.
     * @param string $secret
     * @return string
     */
    public static function hashSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * Сверка одноразового секрета ссылки с сохранённым хешем (constant-time).
     * @param string $secret секрет из ссылки
     * @param string $storedHash SHA-256 секрета из профиля
     * @return bool
     */
    public static function secretValid(string $secret, string $storedHash): bool
    {
        return $secret !== '' && $storedHash !== ''
            && hash_equals($storedHash, self::hashSecret($secret));
    }

    /**
     * @return bool
     */
    public function logout(): bool
    {
        $contexts = $this->config['authenticateContexts'] ?? '';
        $processorName = $this->version === 2 ? '/security/logout' : 'Security/Logout';
        $response = $this->modx->runProcessor($processorName, array(
            'login_context' => $this->modx->context->key,
            'add_contexts' => $contexts
        ));

        if ($response->isError()) {
            $this->hook->addError($this->config['errorFieldName'], $response->getMessage());
            return false;
        }
        return true;
    }

    /**
     * @return bool
     */
    public function forgot(): bool
    {
        $usernameField = $this->config['usernameField'] ?? 'username';
        $username = $this->values[$usernameField];
        if ($usernameField !== 'username') {
            $username = $this->getUsername($usernameField, $this->values[$usernameField]);
        }
        $activationResourceId = $this->config['activationResourceId'] ?? $this->modx->getOption('site_start', '', 1);
        $user = is_string($username) && $username !== ''
            ? $this->modx->getObject('modUser', ['username' => $username])
            : null;

        // Ответ одинаков при любом исходе: существование учётки и наличие email не раскрываем.
        if ($user && ($profile = $user->getOne('Profile')) && $profile->get('email')) {
            $secret = self::secret();
            $extended = (array)$profile->get('extended');
            $extended['reset_token'] = self::hashSecret($secret);
            $extended['reset_before'] = time() + ($this->config['activationUrlTime'] ?: 60 * 60 * 3); // срок жизни ссылки
            // устаревший открытый временный пароль больше не используем
            unset($extended['temp_password'], $extended['activate_pass_before']);

            if (!empty($this->config['autoLogin'])) {
                $extended['autologin'] = [
                    'rememberme' => $this->config['rememberme'] ?? 1,
                    'authenticateContexts' => $this->config['authenticateContexts'] ?? 'web',
                    'afterLoginRedirectId' => $this->config['afterLoginRedirectId'] ?? ''
                ];
            }
            $profile->set('extended', $extended);
            $profile->save();

            $confirmParams = [
                'rp' => $this->base64url_encode($user->get('username')),
                'rt' => $secret,
            ];
            $confirmUrl = $this->modx->makeUrl($activationResourceId, '', $confirmParams, 'full');
            $this->hook->setValue('email', $profile->get('email'));
            $this->hook->setValue('confirmUrl', $confirmUrl);
            $this->hook->setValue('password', self::passwordFromSecret($secret, $this->modx));
            $this->keepOutOfSavedForm(['password', 'confirmUrl']);
        }
        return true;
    }

    /**
     * @param modX $modx
     * @param string|null $type
     * @param int|null $length
     *
     * @return string
     */
    public static function generateCode(\modX $modx, ?string $type = 'pass', ?int $length = 0): string
    {
        if (!$length) {
            $length = $modx->getOption('password_min_length');
        }

        $result = '';

        switch ($type) {
            case 'pass':
                $arr = [
                    'a',
                    'b',
                    'c',
                    'd',
                    'e',
                    'f',
                    'g',
                    'h',
                    'i',
                    'j',
                    'k',
                    'l',
                    'm',
                    'n',
                    'o',
                    'p',
                    'q',
                    'r',
                    's',
                    't',
                    'u',
                    'v',
                    'w',
                    'x',
                    'y',
                    'z',
                    'A',
                    'B',
                    'C',
                    'D',
                    'E',
                    'F',
                    'G',
                    'H',
                    'I',
                    'J',
                    'K',
                    'L',
                    'M',
                    'N',
                    'O',
                    'P',
                    'Q',
                    'R',
                    'S',
                    'T',
                    'U',
                    'V',
                    'W',
                    'X',
                    'Y',
                    'Z',
                    '1',
                    '2',
                    '3',
                    '4',
                    '5',
                    '6',
                    '7',
                    '8',
                    '9',
                    '0',
                    '#',
                    '!',
                    "?"
                ];
                break;
            case 'hash':
                $arr = [
                    'a',
                    'b',
                    'c',
                    'd',
                    'e',
                    'f',
                    'g',
                    'h',
                    'i',
                    'j',
                    'k',
                    'l',
                    'm',
                    'n',
                    'o',
                    'p',
                    'q',
                    'r',
                    's',
                    't',
                    'u',
                    'v',
                    'w',
                    'x',
                    'y',
                    'z',
                    'A',
                    'B',
                    'C',
                    'D',
                    'E',
                    'F',
                    'G',
                    'H',
                    'I',
                    'J',
                    'K',
                    'L',
                    'M',
                    'N',
                    'O',
                    'P',
                    'Q',
                    'R',
                    'S',
                    'T',
                    'U',
                    'V',
                    'W',
                    'X',
                    'Y',
                    'Z',
                    '1',
                    '2',
                    '3',
                    '4',
                    '5',
                    '6',
                    '7',
                    '8',
                    '9',
                    '0'
                ];
                break;
            case 'code':
                $arr = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
                break;
        }

        for ($i = 0; $i < $length; $i++) {
            $result .= $arr[random_int(0, count($arr) - 1)];
        }

        return $result;
    }

    /**
     * @param integer $activationResourceId
     *
     * @return string
     */
    public function getConfirmUrl(int $activationResourceId): string
    {
        $secret = self::secret();
        $profile = $this->modx->user->getOne('Profile');
        $extended = (array)$profile->get('extended');
        $extended['activate_before'] = time() + ($this->config['activationUrlTime'] ?? 60 * 60 * 3);
        $extended['activate_token'] = self::hashSecret($secret);
        $profile->set('extended', $extended);
        $profile->save();
        $confirmParams = [
            'lu' => $this->base64url_encode($this->modx->user->get('username')),
            'lt' => $secret,
        ];
        return $this->modx->makeUrl($activationResourceId, '', $confirmParams, 'full');
    }

    /**
     * @param string $str
     * @return string
     */
    public function base64url_encode(string $str): string
    {
        return rtrim(strtr(base64_encode($str), '+/', '-_'), '=');
    }

    /**
     * @param string $str
     * @return string
     */
    public static function base64url_decode(string $str): string
    {
        return base64_decode(str_pad(strtr($str, '-_', '+/'), strlen($str) % 4, '=', STR_PAD_RIGHT));
    }


    /**
     * @param string $username
     * @param modX $modx
     * @param string|null $toPls
     * @return array
     */
    public static function activateUser(string $username, \modX $modx, ?string $toPls = '', string $secret = ''): array
    {
        $userData = [];
        if ($user = $modx->getObject('modUser', array('username' => $username))) {
            $profile = $user->getOne('Profile');
            $extended = (array)$profile->get('extended');

            // Ни одно действие (удаление неактивной учётки, активация, автовход) без валидного секрета.
            if (!self::secretValid($secret, $extended['activate_token'] ?? '')) {
                return $userData;
            }

            if (!$user->get('active') && ($extended['activate_before'] ?? 0) - time() <= 0) {
                $user->remove();
                return $userData;
            }

            // срок ссылки истёк — ни активации, ни автовхода
            if (($extended['activate_before'] ?? 0) - time() <= 0) {
                return $userData;
            }

            $userData = array_merge($profile->toArray(), $user->toArray());

            $user->set('active', 1);
            $user->save();
            unset($extended['activate_before'], $extended['activate_token']);
            $profile->set('extended', $extended);
            $profile->save();

            $modx->invokeEvent('OnUserActivate', array(
                'user' => $user,
                'profile' => $profile,
                'data' => $userData
            ));

            if ($toPls && $userData) {
                $modx->setPlaceholders($userData, $toPls);
            }
            return $userData;
        }
        return $userData;
    }

    /**
     * @param string $username
     * @param modX $modx
     * @param string|null $toPls
     * @return array
     */
    public static function resetPassword(string $username, \modX $modx, ?string $toPls = '', string $secret = '')
    {
        $user = $modx->getObject('modUser', array('username' => $username));
        if ($user) {
            $profile = $user->getOne('Profile');
            $extended = (array)$profile->get('extended');
            $resetBefore = $extended['reset_before'] ?? 0;

            // срок ссылки истёк: секрет больше не нужен, чистим профиль
            if ($resetBefore - time() <= 0) {
                if (isset($extended['reset_before']) || isset($extended['reset_token'])
                    || isset($extended['activate_pass_before']) || isset($extended['temp_password'])) {
                    unset($extended['reset_before'], $extended['reset_token'],
                        $extended['activate_pass_before'], $extended['temp_password']);
                    $profile->set('extended', $extended);
                    $profile->save();
                }
                return [];
            }

            // одноразовый секрет обязателен и сверяется до любого действия
            if (!self::secretValid($secret, $extended['reset_token'] ?? '')) {
                return [];
            }

            // новый пароль — тот, что ушёл в письме; не сохранился — ссылку не гасим, переход можно повторить
            $user->set('password', self::passwordFromSecret($secret, $modx));
            if (!$user->save()) {
                return [];
            }

            // секрет гасим сразу — ссылка одноразовая
            unset($extended['reset_token'], $extended['reset_before'],
                $extended['activate_pass_before'], $extended['temp_password']);
            $profile->set('extended', $extended);
            $profile->save();

            $userData = array_merge($profile->toArray(), $user->toArray());

            if ($toPls && $userData) {
                $modx->setPlaceholders($userData, $toPls);
            }

            return $userData;
        }
        return [];
    }
}
