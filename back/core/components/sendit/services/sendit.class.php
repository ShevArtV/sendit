<?php
/**
 *
 */
include_once dirname(__FILE__) . '/siLogger.class.php';
include_once dirname(__FILE__) . '/redirect.class.php';
include_once dirname(__FILE__) . '/siprotection.class.php';
include_once dirname(__FILE__) . '/hookstop.class.php';

class SendIt
{
    /**
     * Расширения, которые сервер способен выполнить сам.
     */
    private const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'pht', 'phtm', 'phtml', 'phar',
        'shtml', 'shtm', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'exe', 'com', 'bat', 'cmd', 'msi',
        'jsp', 'jspx', 'asp', 'aspx', 'asa', 'asax', 'cer', 'htaccess', 'htpasswd', 'user', 'ini', 'conf',
        // опасны при отдаче браузеру (XSS/скрипты), даже если это «не исполняемый» на сервере тип
        'svg', 'xml', 'xhtml', 'html', 'htm', 'js', 'mjs',
    ];

    /** Служебные параметры пресета, которые не должны попадать в ответ клиенту (раскрытие устройства форм). */
    private const SERVICE_PARAMS = [
        'hooks', 'snippet', 'method', 'validate', 'customValidators', 'validationErrorMessage',
        'extends', 'strictValidation',
        'usergroups', 'usergroupsField', 'allowedUsergroups', 'registerFields', 'updateFields',
        'passwordField', 'usernameField', 'loginField', 'secretField', 'errorFieldName',
        'activation', 'moderate', 'autoLogin', 'rememberme', 'authenticateContexts',
        'activationResourceId', 'activationUrlTime', 'afterLoginRedirectId', 'user_exist', 'authHideUser',
        'codeField', 'codeMode', 'codeSender', 'codeSenderPath', 'codeLength', 'codeTtl',
        'codeResendDelay', 'codeAttempts', 'codeHourlyLimit',
        'emailFrom', 'emailTo', 'emailSubject', 'emailBCC', 'emailCC', 'emailReplyTo', 'emailTpl',
        'fiTpl', 'fiSubject', 'fiFrom', 'fiReplyTo', 'fiCC', 'fiBCC',
        'fiarTpl', 'fiarSubject', 'fiarFrom', 'fiarReplyTo', 'fiarCC', 'fiarBCC', 'fiarToField',
        'accountExistsTpl', 'accountExistsSubject',
        'formName', 'formFields', 'store',
        'antispam', 'sendingPerSession', 'pauseBetweenSending',
        'attachFilesToEmail', 'allowFiles',
    ];

    /** Хуки, сохраняющие форму/отправляющие письма: всегда после хуков аутентификации. */
    private const DEFERRED_HOOKS = ['FormItSaveForm', 'email', 'FormItAutoResponder'];

    /**
     * Пресеты аутентификации/регистрации/кода/правки профиля: в них строгий режим обязателен
     * всегда — валидатор нельзя снять пропуском поля.
     */
    private const STRICT_HOOKS = ['Identification', 'siCodeIdentification', 'siLogin', 'SetUserFields'];

    /** Валидаторы пароля/кода: их нельзя терять при отсутствии поля даже в частичной правке профиля. */
    private const SECRET_VALIDATORS = [
        'checkPassLength', 'password_confirm', 'passwordConfirm', 'CheckCode', 'siCheckCode', 'minLength',
    ];

    /**
     * Предел длины сегмента имени.
     */
    private const FILE_NAME_LIMIT = 100;

    /**
     * Предел длины имени вместе с относительным подпутём.
     */
    private const FILE_PATH_LIMIT = 255;

    /**
     * @var modX
     */
    public modX $modx;
    /**
     * @var string|null
     */
    public string $formName;
    /**
     * @var string
     */
    public string $presetName;
    /**
     * @var string
     */
    public string $basePath;
    /**
     * @var string
     */
    public string $assetsPath;
    /**
     * @var string
     */
    public string $jsConfigPath;
    /**
     * @var string
     */
    public string $uploaddir;
    /**
     * @var string
     */
    public string $pathToPresets;
    /**
     * @var string
     */
    public string $corePath;
    /**
     * @var string
     */
    public string $presetKey;
    /**
     * @var array
     */
    public array $presets;
    /**
     * @var array
     */
    public array $preset;
    /**
     * @var array
     */
    public array $extendsPreset;
    /**
     * @var array
     */
    public array $pluginParams;
    /**
     * @var array
     */
    public array $params;
    /**
     * @var array
     */
    public array $validates;
    /**
     * @var array
     */
    public array $defaultValidators;
    /**
     * @var array
     */
    public array $hooks;
    /**
     * @var array
     */
    public array $session;
    /**
     * @var int
     */
    public int $roundPrecision;

    /**
     * @var object
     */
    public object $parser;

    /**
     * @var array
     */
    public array $response;

    /**
     * @var bool
     */
    public bool $forceRemove = false;

    /**
     * Защита от рекурсии, если плагин позовёт нормализацию из обработчика события.
     *
     * @var bool
     */
    private bool $inSanitizeFileName = false;
    /**
     * Потолок суммарного объёма загрузок на сессию, байт (0 — без лимита).
     * @var int
     */
    private int $maxSessionUpload = 0;
    /**
     * Дополнительно запрещённые расширения из настройки si_blocked_ext_extra.
     * @var string[]
     */
    private array $blockedExtExtra = [];
    /**
     * @var array
     */
    private array $unsetParamsList;

    /**
     * @var array<string, bool>
     */
    private array $sqlInjectionFields = [];

    /**
     * @var array
     */
    public array $webConfig = [];
    /**
     * @var Sanitizer $sanitizer
     */
    public Sanitizer $sanitizer;
    /**
     * @var array|mixed|string|null $newValue
     */
    public $newValue;

    /**
     * @var string|null
     */
    public ?string $newPowChallenge = null;

    /**
     * @var string|null
     */
    public ?string $newBehaviorKey = null;


    /**
     * @param \modX $modx
     * @param string|null $presetName
     * @param string|null $formName
     */
    public function __construct(modX $modx, ?string $presetName = '', ?string $formName = '')
    {
        $this->modx = $modx;
        $this->formName = $formName ?: $presetName;
        $this->presetName = $presetName ?: '';
        $this->initialize();
    }

    /**
     * @return void
     */
    private function initialize(): void
    {
        include_once 'sanitizer.class.php';
        $this->sanitizer = new Sanitizer();
        $version = $this->modx->getVersionData();
        $this->session = SendIt::getSession($this->modx) ?: [];
        $this->basePath = $this->modx->getOption('base_path');
        $this->corePath = $this->modx->getOption('core_path');
        $this->assetsPath = $this->modx->getOption('assets_path');
        $this->jsConfigPath = $this->modx->getOption('si_js_config_path', '', '../configs/modules.inc.js');
        $this->roundPrecision = $this->modx->getOption('si_precision', '', 2);
        $unsetParamsList = $this->modx->getOption('si_unset_params', '', 'emailTo,extends');
        $this->unsetParamsList = array_merge(
            explode(',', $unsetParamsList),
            // антибот/служебные поля запроса
            ['_pow_nonce', '_behavior_signature', 'isBot', 'usePoW', 'powDifficulty', 'useBehaviorSign', 'maxBotScore', 'minFillTime'],
            // наружу уходит только то, что нужно фронту; служебная конфигурация пресета — нет
            self::SERVICE_PARAMS
        );
        $this->maxSessionUpload = max(0, (int)$this->modx->getOption('si_max_session_upload_mb', '', 100)) * 1024 * 1024;
        $extra = (string)$this->modx->getOption('si_blocked_ext_extra', null, '');
        $this->blockedExtExtra = array_values(array_filter(array_map(
            static function ($e) { return strtolower(trim((string)$e)); },
            explode(',', $extra)
        ), 'strlen'));
        $uploaddir = $this->modx->getOption('si_uploaddir', '', '[[+asseetsUrl]]components/sendit/uploaded_files/');
        $this->uploaddir = str_replace('[[+asseetsUrl]]', $this->assetsPath, $uploaddir);
        $pathToPresets = $this->modx->getOption('si_path_to_presets', '', 'components/sendit/presets/sendit.inc.php');
        $this->presetKey = str_replace('.inc.php', '', basename($pathToPresets));
        $this->pathToPresets = dirname($this->corePath . $pathToPresets);
        (int)$version['version'] === 2 ? $this->setParser() : $this->setParserModx3();
        $this->setPresets();
        list($this->preset, $this->extendsPreset) = $this->resolvePreset($this->presetName);
        $this->pluginParams = [];
        $this->getFormParams();
        $this->params = [];
        $this->validates = [];
        $this->defaultValidators = [
            'blank',
            'required',
            'password_confirm',
            'email',
            'minLength',
            'maxLength',
            'minValue',
            'maxValue',
            'contains',
            'strip',
            'stripTags',
            'allowTags',
            'isNumber',
            'allowSpecialChars',
            'isDate',
            'regexp',
            'checkbox'
        ];
        if (empty($this->presets)) {
            (new siLogger($this->modx))->write('Путь к пресетам не задан или задан некорректно', [], 'error', 'preset');
        }

        $this->modx->lexicon->load('sendit:default');

        $this->setParams();

        if (!empty($this->params['useLexicons'])) {
            $this->replaceLexicons();
        }

        $this->prepareValues();

        $this->removeUselessField();

        if (!empty($this->params['fieldNames'])) {
            $this->setFieldsAliases();
        }

        if (!empty($this->params['attachFilesToEmail']) && !empty($this->params['allowFiles'])) {
            $this->attachFiles();
        }

        //$this->modx->log(1, print_r($this->validates, 1));
        //$this->modx->log(1, print_r($_POST, 1));
        //$this->modx->log(1, print_r($this->extendsPreset, 1));
        //$this->modx->log(1, print_r($this->params, 1));
        $this->setValidate();
    }

    /**
     * @return void
     */
    private function replaceLexicons(): void
    {
        $lexicons = explode(',', $this->params['useLexicons']);
        foreach ($lexicons as $lexicon) {
            $this->modx->lexicon->load($lexicon);
        }

        foreach ($this->params as $key => $value) {
            if (strpos($key, 'Message') !== false
                || strpos($key, 'message') !== false
                || strpos($key, 'vText') !== false) {
                $this->params[$key] = $this->modx->lexicon($value);
            }
            if ($key === 'fieldNames') {
                $values = explode(',', $value);
                $replaced = [];
                foreach ($values as $item) {
                    $fieldNames = explode('==', $item);
                    $fieldNames[0] = $this->modx->lexicon($fieldNames[0]);
                    $fieldNames[1] = $this->modx->lexicon($fieldNames[1]);
                    $replaced[] = implode('==', $fieldNames);
                }
                $this->params[$key] = implode(',', $replaced);
            }
        }
    }

    /**
     * @return void
     */
    private function prepareValues(): void
    {
        // Ключи с модификатором вида `поле:allowTags` (FormIt разбирает имя по ':') отключают
        // экранирование чужого валидатора. Пропускаем только поля, объявленные в validate пресета;
        // остальные ключи с ':' отбрасываем до обработки.
        foreach (array_keys($_POST) as $k) {
            if (is_string($k) && strpos($k, ':') !== false && !isset($this->validates[$k])) {
                unset($_POST[$k]);
            }
        }

        foreach ($_POST as $k => $v) {
            $this->setValue($v, $k);
            if (is_array($v)) {
                $_POST[$k] = json_encode($v);
            }
        }
        $_POST['fields'] = json_encode($this->stripSecretSnapshot($_POST));
    }

    /**
     * Снимок полей (поле `fields`) сохраняет FormItSaveForm в БД и отдаётся фронту для восстановления.
     * Пароль и служебные антиспам-поля в него попадать не должны — иначе пароль уедет в таблицу форм
     * даже со старым пресетом/чанком сайта.
     *
     * @param array $post
     * @return array
     */
    private function stripSecretSnapshot(array $post): array
    {
        $secret = [
            'password', 'password_confirm', 'confirmpassword', 'specifiedpassword', 'passwordconfirm',
            '_pow_nonce', '_behavior_signature', 'isBot',
        ];
        foreach ($secret as $k) {
            unset($post[$k]);
        }

        return $post;
    }

    /**
     * @return void
     */
    private function setParser(): void
    {
        $this->parser = $this->modx->getService('pdoTools') ?: $this->modx;
    }

    /**
     * @return void
     */
    private function setParserModx3(): void
    {
        $this->parser = $this->modx->services->has('pdoTools') ? $this->modx->services->get('pdoTools') : $this->modx;
    }

    /**
     * @return void
     */
    private function setPresets(): void
    {
        $this->presets = [];
        if (file_exists($this->pathToPresets)) {
            $files = scandir($this->pathToPresets);
            unset($files[0], $files[1]);
            if (count($files)) {
                foreach ($files as $file) {
                    $presets_file_path = $this->pathToPresets . '/' . $file;
                    $this->presets[str_replace('.inc.php', '', $file)] = include($presets_file_path);
                }
            }
        }
    }

    /**
     * @param string $presetName
     * @param array $filePreset
     * @return array [preset, extendsPreset]
     */
    private function resolvePreset(string $presetName, array $filePreset = []): array
    {
        $sessionPreset = $this->session['presets'][$presetName] ?? [];
        if (empty($filePreset)) {
            $filePreset = $this->presets[$this->presetKey][$presetName] ?? [];
        }
        $preset = array_merge($filePreset, $sessionPreset);
        $extendsPreset = !empty($preset['extends']) ? $this->getExtends($preset['extends'], []) : [];
        return [$preset, $extendsPreset];
    }

    /**
     * @param string $preset
     * @param array $extends
     * @return array
     */
    private function getExtends(string $preset, array $extends): array
    {
        $preset = explode('.', $preset);
        if (count($preset) < 2) {
            $preset[1] = $preset[0];
            $preset[0] = $this->presetKey;
        }
        $presetData = $this->presets[$preset[0]][$preset[1]] ?? [];
        if ($presetData && is_array($presetData)) {
            $extends = array_merge($extends, $presetData);
            if (!empty($presetData['extends'])) {
                $extends = $this->getExtends($presetData['extends'], $extends);
            }
        }
        return $extends;
    }

    /**
     * @return void
     */
    private function setParams(): void
    {
        $adminID = $this->modx->getOption('si_default_admin', '', 1);
        $mgrEmail = '';
        $http_host = $this->modx->getOption('http_host', '', 'domain.com');
        $useSMTP = $this->modx->getOption('mail_use_smtp', '', false);
        $emailFrom = $useSMTP ? $this->modx->getOption('emailsender') : "noreply@{$http_host}";
        if ($profile = $this->modx->getObject('modUserProfile', ['internalKey' => $adminID])) {
            $mgrEmail = $profile->get('email');
        }
        $email = $this->modx->getOption('si_default_email') ?: $mgrEmail;
        $email = $email ?: $this->modx->getOption('ms2_email_manager');
        $emailTpl = $this->modx->getOption('si_default_emailtpl', '', 'siDefaultEmail');
        $hooks = $email ? 'FormItSaveForm,email' : 'FormItSaveForm';
        $default = [
            'successMessage' => $this->modx->lexicon('si_msg_success'),
            'hooks' => $hooks,
            'emailTpl' => $emailTpl,
            'emailTo' => $email,
            'emailFrom' => $emailFrom,
            'formName' => $this->modx->lexicon('si_default_formname'),
            'emailSubject' => $this->modx->lexicon('si_default_subject', ['host' => $this->modx->getOption('http_host')]),
        ];

        $this->params = array_merge($this->extendsPreset, $this->preset, $this->pluginParams);
        if (!isset($this->params['snippet']) || $this->params['snippet'] === 'FormIt') {
            $this->params = array_merge($default, $this->params);
        }

        // Хуки сохранения формы и писем идут после хуков аутентификации: секретные поля (пароль)
        // снимаются до сохранения при любом порядке в пресете сайта.
        $this->hooks = self::orderHooks($this->params['hooks'] ?? []);
        $this->params['hooks'] = implode(',', $this->hooks);

        $this->params['sendGoal'] = $this->params['sendGoal'] ?? $this->modx->getOption('si_send_goal', '', false);
        $this->params['counterId'] = $this->params['counterId'] ?? $this->modx->getOption('si_counter_id', '', '');
        $this->params['formName'] = !empty($this->params['formName']) && $this->params['formName'] !== $this->modx->lexicon(
            'si_default_formname'
        ) ? $this->params['formName'] : $this->formName;
        if (!empty($this->params['validate'])) {
            $this->validates = $this->getValidate($this->params['validate']);
        }
    }

    /**
     * @param \modX $modx
     * @return void
     */
    public function loadCssJs(): void
    {
        $frontend_js = $this->modx->getOption('si_frontend_js', '', '[[+assetsUrl]]components/sendit/js/web/index.js');
        $frontend_css = $this->modx->getOption('si_frontend_css', '', '[[+assetsUrl]]components/sendit/css/web/index.css');
        $basePath = $this->modx->getOption('base_path');
        $assetsUrl = str_replace($basePath, '', $this->modx->getOption('assets_path'));
        $this->getWebConfig();

        if (!empty($this->webConfig)) {
            $webConfig = json_encode($this->webConfig, JSON_UNESCAPED_UNICODE);
            $this->modx->regClientScript(
                "<script> window.siConfig = $webConfig; </script>",
                1
            );
        }
        if ($frontend_js) {
            $scriptPath = str_replace('[[+assetsUrl]]', $assetsUrl, $frontend_js);
            $this->modx->regClientScript(
                '<script type="module" src="' . $scriptPath . $this->webConfig['version'] . '"></script>',
                true
            );
        }
        if ($frontend_css) {
            $stylePath = str_replace('[[+assetsUrl]]', $assetsUrl, $frontend_css);
            $this->modx->regClientCSS($stylePath . $this->webConfig['version']);
        }
    }

    /**
     * @return void
     */
    public function getWebConfig(): void
    {
        $scriptsVersion = '?v=' . $this->getVersion($this->basePath . 'assets/components/sendit/js/web/');

        $protectionMap = $this->buildProtectionMap();

        $this->webConfig = [
            'version' => $scriptsVersion,
            'actionUrl' => '/assets/components/sendit/action.php',
            'modulesConfigPath' => $this->jsConfigPath,
            'cookieName' => 'SendIt',
            'protectionMap' => $protectionMap,
        ];

        $this->modx->invokeEvent('senditOnGetWebConfig', [
            'webConfig' => $this->webConfig,
            'object' => $this
        ]);
    }

    /**
     * @return array
     */
    private function buildProtectionMap(): array
    {
        $protectionMap = [];
        foreach ($this->presets as $presetFile => $presetList) {
            if (!is_array($presetList)) continue;
            foreach ($presetList as $presetName => $preset) {
                if (!is_array($preset)) continue;
                list($resolved, $extendsPreset) = $this->resolvePreset($presetName, $preset);
                $protection = siProtection::fromParams(array_merge($extendsPreset, $resolved));
                if ($protection['pow'] || $protection['sign']) {
                    $protectionMap[$presetName] = $protection;
                }
            }
        }
        return $protectionMap;
    }

    /**
     * Защита пресета с учётом параметров, сохранённых в сессии сниппетом renderForm.
     *
     * @param string $presetName
     * @return array{pow: bool, sign: bool, powDifficulty: int}
     */
    public function getProtection(string $presetName): array
    {
        list($preset, $extendsPreset) = $this->resolvePreset($presetName);
        return siProtection::fromParams(array_merge($extendsPreset, $preset));
    }

    /**
     * @param string $lexiconKey
     * @param string $reason
     * @return array
     */
    private function protectionError(string $lexiconKey, string $reason): array
    {
        (new siLogger($this->modx))->write(
            'Антибот-проверка не пройдена: ' . $reason,
            ['preset' => $this->presetName, 'form' => $this->formName],
            'warning',
            'protection'
        );
        return $this->error($lexiconKey);
    }

    /**
     * @param string $directory
     * @return int
     */
    public function getVersion(string $directory): int
    {
        if (!is_dir($directory)) {
            return 1;
        }

        $latestTime = 1;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $fileTime = $file->getMTime();
                if ($fileTime > $latestTime) {
                    $latestTime = $fileTime;
                }
            }
        }

        return $latestTime;
    }

    /**
     * @return void
     */
    private function attachFiles(): void
    {
        $fileList = $_POST[$this->params['allowFiles']];
        $fieldKey = $this->params['attachFilesToEmail'];
        if ($fileList && $fieldKey) {
            $fileList = explode(',', $fileList);
            $_FILES[$fieldKey]['name'] = [];
            $_FILES[$fieldKey]['type'] = [];
            $_FILES[$fieldKey]['tmp_name'] = [];
            $_FILES[$fieldKey]['error'] = [];
            $_FILES[$fieldKey]['size'] = [];
            $uploaddir = $this->getSessionUploadDir();
            if ($uploaddir === '') {
                return;
            }
            foreach ($fileList as $path) {
                // список приходит из POST — путь наружу каталога сессии сюда попасть не должен
                $fullpath = $this->resolveInsideDir($uploaddir, str_replace('\\', '/', trim($path)));
                if ($fullpath === '' || !is_file($fullpath)) {
                    continue;
                }
                $_FILES[$fieldKey]['name'][] = basename($fullpath);
                $_FILES[$fieldKey]['type'][] = filetype($fullpath);
                $_FILES[$fieldKey]['tmp_name'][] = $fullpath;
                $_FILES[$fieldKey]['error'][] = 0;
                $_FILES[$fieldKey]['size'][] = filesize($fullpath);
            }
        }
    }

    /**
     * @return void
     */
    private function removeUselessField(): void
    {
        $allValidators = [];
        // Строгий режим: параметр пресета strictValidation либо пресет с хуком аутентификации.
        // В нём валидатор отсутствующего поля не снимается, а полю подставляется пустое значение,
        // чтобы обязательность, длина/подтверждение пароля и проверка кода срабатывали серверно.
        $strict = !empty($this->params['strictValidation']) || (bool)array_intersect(self::STRICT_HOOKS, $this->hooks);
        // Частичная правка профиля (method=update): неизменяемые поля не требуются, но пароль — остаётся.
        $partialEdit = ($this->params['method'] ?? '') === 'update';
        foreach ($this->validates as $fieldName => &$validators) {
            $allValidators = array_merge($allValidators, $validators);
            if (!isset($_POST[$fieldName]) && !in_array('checkbox', $validators)) {
                if ($strict && $this->mustKeepValidators($validators, $partialEdit)) {
                    $_POST[$fieldName] = '';
                } else {
                    unset($this->validates[$fieldName]);
                }
            }
            $k = array_search('checkbox', $validators);
            if ($k !== false) {
                unset($validators[$k]);
                if (!isset($_POST[$fieldName])) {
                    $_POST[$fieldName] = '';
                }
            }
        }
        $allValidators = array_unique($allValidators);
        $this->setCustomValidators($allValidators);
    }

    /**
     * Оставлять ли валидаторы отсутствующего поля в строгом режиме.
     * @param array $validators
     * @param bool $partialEdit частичная правка профиля (required на неизменяемые поля не требуется)
     * @return bool
     */
    private function mustKeepValidators(array $validators, bool $partialEdit): bool
    {
        $names = array_map(static function ($v) { return explode('=', (string)$v)[0]; }, $validators);
        if (array_intersect(self::SECRET_VALIDATORS, $names)) {
            return true;
        }
        return !$partialEdit && in_array('required', $names, true);
    }

    /**
     * @param array $allValidators
     * @return void
     */
    private function setCustomValidators(array $allValidators): void
    {
        if (!empty($allValidators)) {
            $output = [];
            foreach ($allValidators as $validator) {
                $items = explode('=', $validator);
                if (!in_array($items[0], $this->defaultValidators)) {
                    $output[] = $items[0];
                }
            }

            if (!empty($output)) {
                $this->params['customValidators'] = implode(',', array_unique($output));
            }
        }
    }

    /**
     * @return void
     */
    private function setFieldsAliases(): void
    {
        $fields = explode(',', $this->params['fieldNames']);
        $result = [];
        foreach ($fields as $field) {
            $f = explode('==', trim($field));
            $result[$f[0]] = $f[1];
        }
        $_POST['fieldsAliases'] = $this->modx->toJSON($result);
    }


    /**
     * @param $value
     * @param $key
     * @return void
     */
    private function setValue($value, $key): void
    {
        if ($key === 'fields') {
            return;
        }
        if (!is_array($value)) {
            if ($this->sanitizer->isSqlInjection($value)) {
                $this->sqlInjectionFields[$key] = true;
            }
            $this->newValue = $this->sanitizer->process($value);
            $this->modx->invokeEvent('senditOnSetValue', [
                'key' => $key,
                'value' => $value,
                'SendIt' => $this
            ]);

            $_POST[$key] = $this->newValue;
            $k = preg_replace('/\[\d*?\]/', '[*]', $key);
            if (!empty($this->validates[$k]) && !isset($this->validates[$key])) {
                $this->validates[$key] = $this->validates[$k];
            }
        } else {
            $_POST[$key . '[]'] = implode(', ', $value);
            foreach ($value as $k => $v) {
                $this->setValue($v, $key . '[' . $k . ']');
            }
        }
    }

    /**
     * @param string|null $validate
     * @return array
     */
    private function getValidate(?string $validate = ''): array
    {
        $output = [];
        if (!$validate) {
            return $output;
        }
        $validate = str_replace(["\r", "\n", ', '], ['', '', ','], $validate);
        $validates = explode(',', $validate);

        foreach ($validates as $v) {
            $v = trim($v);
            $items = explode(':', $v);
            $key = $items[0];
            unset($items[0]);
            $output[$key] = $items;
        }
        return $output;
    }

    /**
     * @return void
     */
    private function setValidate(): void
    {
        $output = [];
        foreach ($this->validates as $fieldName => $validators) {
            $output[] = $fieldName . ':' . implode(':', $validators);
        }
        $this->params['validate'] = implode(',', $output);
    }

    /**
     * Переносит хуки сохранения формы и писем в конец, сохраняя порядок остальных.
     * @param array|string $hooks
     * @return array
     */
    public static function orderHooks($hooks): array
    {
        $list = is_array($hooks)
            ? $hooks
            : array_values(array_filter(array_map('trim', explode(',', (string)$hooks)), 'strlen'));

        $front = [];
        $deferred = [];
        foreach ($list as $hook) {
            if (in_array($hook, self::DEFERRED_HOOKS, true)) {
                $deferred[] = $hook;
            } else {
                $front[] = $hook;
            }
        }

        return array_merge($front, $deferred);
    }

    /**
     * @return void
     */
    private function getFormParams(): void
    {
        $this->modx->invokeEvent('OnGetFormParams', [
            'formName' => $this->formName,
            'presetName' => $this->presetName,
            'SendIt' => $this
        ]);
    }

    /**
     * @return array|string
     */
    public function process()
    {
        if (!empty($this->sqlInjectionFields)) {
            return $this->error('si_msg_sql_injection_err');
        }

        /* Пресет не найден ни в файлах, ни в сессии, ни от плагина (OnGetFormParams):
         * без этой проверки отправка шла по дефолтам с хуком email на адрес админа —
         * любой POST с выдуманным именем пресета слал письмо (2.10.2 / 3.1.8). */
        if (empty($this->preset) && empty($this->pluginParams)) {
            return $this->error('si_msg_preset_err');
        }

        $originalPowChallenge = $this->session['powChallenge'] ?? '';

        if (!empty($this->params['usePoW'])) {
            $powResult = $this->verifyProofOfWork();
            if (!$powResult['success']) {
                return $powResult;
            }
        }

        if (!empty($this->params['useBehaviorSign'])) {
            $behaviorResult = $this->verifyBehaviorSignature($originalPowChallenge);
            if (!$behaviorResult['success']) {
                return $behaviorResult;
            }
        }

        $result = $this->checkPossibilityWork();

        $this->modx->invokeEvent('OnCheckPossibilityWork', [
            'formName' => $this->formName,
            'result' => $result
        ]);

        $response = isset($this->modx->event->returnedValues) && !empty($this->modx->event->returnedValues['result']) ? $this->modx->event->returnedValues['result'] : '';
        if (!empty($response)) {
            $result = $response;
        }

        if ($result['success']) {
            $rateLimit = in_array('FormItAutoResponder', $this->hooks) || !empty($this->params['antispam'])
                ? $this->rateLimit()
                : null;
            if ($rateLimit) {
                $rateLimit->hit($this->limitKey());
            }

            $snippet = !empty($this->params['snippet']) ? $this->params['snippet'] : 'FormIt';
            if ($snippet !== 'FormIt') {
                if (!empty($this->params['validate'])) {
                    $this->runSnippet('FormIt');
                    $result = $this->handleFormIt();
                    if (!$result['success']) {
                        if ($rateLimit) {
                            $rateLimit->refund($this->limitKey());
                        }
                        return $this->error($result['message'], $result['data']);
                    }
                }
                $this->params['SendIt'] = $this;
                return $this->runSnippet($snippet);
            } else {
                $this->runSnippet('FormIt');
                $result = $this->handleFormIt();
                if (!$result['success'] && $rateLimit) {
                    $rateLimit->refund($this->limitKey());
                }
                $status = $result['success'] ? 'success' : 'error';
                return $this->$status($result['message'], $result['data']);
            }
        }

        return $result;
    }

    /**
     * @param string $snippet
     * @return mixed
     */
    private function runSnippet(string $snippet)
    {
        return $this->parser->runSnippet($snippet, $this->params);
    }

    /**
     * @return array
     */
    public function paginationHandler(): array
    {
        $snippetName = $this->params['render'] ?? '!pdoResources';
        $pageKey = ($this->params['pagination'] ?? '') . 'page';
        unset($this->params['SendIt']);
        // limit из запроса ограничиваем потолком и не допускаем 0 (деление на ноль ниже).
        $default = (int)($this->params['limit'] ?? 10) ?: 10;
        $maxLimit = (int)$this->modx->getOption('si_pagination_max_limit', '', 100);
        $limit = (int)($_REQUEST['limit'] ?? $default);
        if ($limit < 1) {
            $limit = $default;
        }
        // Значение самого пресета настройка не урезает: она ограничивает только запрос из браузера.
        if ($maxLimit > 0 && $limit > max($maxLimit, $default)) {
            $limit = max($maxLimit, $default);
        }
        $this->params['limit'] = $limit;
        $currentPage = !empty($_REQUEST[$pageKey]) ? (int)$_REQUEST[$pageKey] : 1;
        $hashParams = [];
        $this->modx->invokeEvent('OnBeforePageRender', [
            'formName' => $this->formName,
            'presetName' => $this->presetName,
            'SendIt' => $this
        ]);

        $this->params['hashParams'] = !empty($this->params['hashParams']) ? explode(',', $this->params['hashParams']) : [];
        $this->params['hashParams'] = array_unique(array_merge(['pagination', 'limit', 'presetName'], $this->params['hashParams']));
        foreach ($this->params as $key => $value) {
            if (in_array($key, $this->params['hashParams'])) {
                $hashParams[$key] = $value;
            }
        }

        $resultShowMethod = $_REQUEST['resultShowMethod'] ?? $this->params['resultShowMethod'] ?? 'insert';
        $oldHash = $this->session['hash'][$this->presetName] ?? '';
        $newHash = md5(json_encode($hashParams));
        if ($oldHash !== $newHash) {
            $this->session['hash'][$this->presetName] = $newHash;
            SendIt::setSession($this->modx, [
                'hash' => $this->session['hash']
            ]);
            $currentPage = !$oldHash ? $currentPage : 1;
            $resultShowMethod = 'insert';
        }

        $this->params['offset'] = $this->params['offset'] ?? $this->params['limit'] * ($currentPage - 1);
        $html = $this->runSnippet($snippetName);
        $total = $this->modx->getPlaceholder($this->params['totalVar'] ?? 'total');
        $totalPages = ceil($total / $this->params['limit']);
        if ($totalPages && $currentPage > $totalPages) {
            $this->params['offset'] = $this->params['offset'] ?? ($totalPages - 1) * $this->params['limit'];
            $currentPage = $totalPages;
            $html = $this->runSnippet($snippetName);
        }

        if (!$html && $this->params['tplEmpty']) {
            $html = $this->parser->getChunk($this->params['tplEmpty'], $this->params);
        }

        if ((int)$totalPages === 1) {
            $resultShowMethod = 'insert';
        }

        return $this->success('', [
            'html' => $html,
            'totalPages' => $totalPages ?: 1,
            'total' => $total ?: 0,
            'limit' => $this->params['limit'],
            'pagination' => $this->params['pagination'],
            'currentPage' => $currentPage,
            'resultShowMethod' => $resultShowMethod,
            'pageList' => $this->getPageList($currentPage, $totalPages)
        ]);
    }

    /**
     * @param int $currentPage
     * @param int $totalPages
     * @return string
     */
    private function getPageList(int $currentPage, int $totalPages): string
    {
        $maxPageListItems = $this->params['maxPageListItems'] ?? 0;
        if (!$maxPageListItems) {
            return '';
        }

        if ($maxPageListItems > $totalPages) {
            $maxPageListItems = $totalPages;
        }

        $firstValue = $currentPage > 1 ? $currentPage - 1 : $currentPage;
        $lastValue = $firstValue + ($maxPageListItems - 1);
        if ($lastValue > $totalPages) {
            $firstValue -= $lastValue - $totalPages;
        }
        $pageKey = ($this->params['pagination'] ?? '') . 'page';
        $tplPageListItem = $this->params['tplPageListItem'] ?? 'siPageListItem';
        $tplPageListWrapper = $this->params['tplPageListWrapper'] ?? 'siPageListWrapper';
        $items = '';
        for ($i = 0; $i < $maxPageListItems; $i++) {
            $items .= $this->parser->getChunk($tplPageListItem, [
                'page' => $firstValue++,
                'currentPage' => $currentPage,
                'totalPages' => $totalPages,
                'pageKey' => $pageKey
            ]);
        }
        if ($items) {
            return $this->parser->getChunk($tplPageListWrapper, [
                'items' => $items,
                'currentPage' => $currentPage,
                'totalPages' => $totalPages,
                'pageKey' => $pageKey
            ]);
        }
        return '';
    }


    /**
     * @return array
     */
    private function verifyProofOfWork(): array
    {
        $nonce = $_POST['_pow_nonce'] ?? '';
        $challenge = $this->session['powChallenge'] ?? '';
        $difficulty = (int)($this->params['powDifficulty'] ?? 18);

        if (!$nonce || !$challenge) {
            return $this->protectionError('si_msg_pow_err', $nonce ? 'нет PoW-задачи в сессии' : 'браузер не прислал решение PoW');
        }

        $challengeBytes = hex2bin($challenge);
        $hash = hash('sha256', $challengeBytes . $nonce, true);

        $zeroBits = 0;
        for ($i = 0; $i < strlen($hash); $i++) {
            $byte = ord($hash[$i]);
            if ($byte === 0) {
                $zeroBits += 8;
            } else {
                for ($bit = 7; $bit >= 0; $bit--) {
                    if (($byte >> $bit) & 1) break;
                    $zeroBits++;
                }
                break;
            }
        }

        if ($zeroBits < $difficulty) {
            return $this->protectionError('si_msg_pow_err', "решение PoW неверно ($zeroBits из $difficulty бит)");
        }

        $newChallenge = bin2hex(random_bytes(16));
        SendIt::setSession($this->modx, [
            'powChallenge' => $newChallenge,
            'powTimestamp' => time(),
        ]);
        $this->newPowChallenge = $newChallenge;

        return $this->success();
    }

    /**
     * @return array
     */
    private function verifyBehaviorSignature(string $originalPowChallenge = ''): array
    {
        $signature = $_POST['_behavior_signature'] ?? '';
        $key = $this->session['behaviorKey'] ?? '';

        if (!$signature || !$key) {
            return $this->protectionError('si_msg_behavior_err', $signature ? 'нет ключа подписи в сессии' : 'браузер не прислал подпись поведения');
        }

        $raw = hex2bin($signature);
        if ($raw === false || strlen($raw) < 28) {
            return $this->protectionError('si_msg_behavior_err', 'подпись поведения повреждена');
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, -16);
        $ciphertext = substr($raw, 12, -16);
        $keyBin = hex2bin($key);

        $decrypted = openssl_decrypt($ciphertext, 'aes-128-gcm', $keyBin, OPENSSL_RAW_DATA, $iv, $tag);
        if ($decrypted === false) {
            return $this->protectionError('si_msg_behavior_err', 'подпись поведения не расшифровывается ключом сессии');
        }

        $data = json_decode($decrypted, true);
        if (!is_array($data)) {
            return $this->protectionError('si_msg_behavior_err', 'подпись поведения не содержит данных');
        }

        if (!empty($data['isBot'])) {
            return $this->protectionError('si_msg_trusted_err', 'анализ поведения: бот');
        }

        $maxScore = (int)($this->params['maxBotScore'] ?? 50);
        if (isset($data['score']) && (int)$data['score'] > $maxScore) {
            return $this->protectionError('si_msg_trusted_err', "анализ поведения: {$data['score']} баллов при пороге $maxScore");
        }

        $sessionChallenge = $originalPowChallenge ?: ($this->session['powChallenge'] ?? '');
        if (!empty($sessionChallenge) && (!isset($data['powChallenge']) || $data['powChallenge'] !== $sessionChallenge)) {
            return $this->protectionError('si_msg_behavior_err', 'подпись выдана для другой PoW-задачи');
        }

        $minFillTime = (int)($this->params['minFillTime'] ?? 3) * 1000;
        $formFillTimes = $data['formFillTimes'] ?? [];
        if (!empty($this->formName) && isset($formFillTimes[$this->formName])) {
            if ((int)$formFillTimes[$this->formName] < $minFillTime) {
                return $this->protectionError('si_msg_behavior_err', "форма заполнена за {$formFillTimes[$this->formName]} мс при минимуме $minFillTime мс");
            }
        } elseif (!empty($this->formName) && empty($formFillTimes[$this->formName])) {
            return $this->protectionError('si_msg_behavior_err', 'нет времени заполнения формы');
        }

        $newKey = bin2hex(random_bytes(16));
        SendIt::setSession($this->modx, [
            'behaviorKey' => $newKey,
        ]);
        $this->newBehaviorKey = $newKey;

        return $this->success();
    }

    /**
     * @return array
     */
    private function checkPossibilityWork(): array
    {
        if (!in_array('email', $this->hooks)
            && !in_array('FormItAutoResponder', $this->hooks)
            && empty($this->params['pauseBetweenSending'])
            && empty($this->params['sendingPerSession'])
        ) {
            return $this->success();
        }

        $pause = $this->params['pauseBetweenSending'] ?? $this->modx->getOption('si_pause_between_sending', '', 30);
        $maxSendingCount = $this->params['sendingPerSession'] ?? $this->modx->getOption('si_max_sending_per_session', '', 2);
        list($reason, $value) = $this->rateLimit()->check($this->limitKey(), (int)$maxSendingCount, (int)$pause);
        if ($reason === 'count') {
            return $this->error('si_msg_count_sending_err', [], ['count' => $value]);
        }
        if ($reason === 'pause') {
            return $this->error('si_msg_pause_err', [], ['left' => $value]);
        }

        return $this->success();
    }

    /**
     * Ключ лимита: имя пресета (проверяется сервером), а не formName из заголовка — сменой formName
     * квоту не обнулить. Пустой пресет — на formName как запасной ключ.
     * @return string
     */
    private function limitKey(): string
    {
        return $this->presetName !== '' ? $this->presetName : (string)$this->formName;
    }

    /**
     * @return siRateLimit
     */
    private function rateLimit(): siRateLimit
    {
        require_once __DIR__ . '/ratelimit.class.php';
        $recipient = '';
        if (in_array('FormItAutoResponder', $this->hooks)) {
            $recipient = $_POST[($this->params['fiarToField'] ?? '') ?: 'email'] ?? '';
        }
        return new siRateLimit(
            $this->modx,
            (string)($this->session['session_id'] ?? ''),
            is_scalar($recipient) ? (string)$recipient : ''
        );
    }

    /**
     * @return array
     */
    private function handleFormIt(): array
    {
        $plPrefix = $this->params['placeholderPrefix'] ?? 'fi.';
        $plPrefix = $plPrefix . 'error.';
        $data = [];
        foreach ($this->modx->placeholders as $pls => $v) {
            if (strpos($pls, $plPrefix) === false) {
                continue;
            }
            $v = strip_tags(trim($v));
            preg_match('/[^\s]/', $v, $matches);
            if (empty($matches)) {
                continue;
            }
            if ($k = str_replace($plPrefix, '', $pls)) {
                $data['errors'][$k] = $v;
            }
        }

        $this->params['aliases'] = [];
        if (!empty($this->params['fieldNames'])) {
            $fields = explode(',', $this->params['fieldNames']);
            foreach ($fields as $field) {
                $items = explode('==', $field);
                $this->params['aliases'][$items[0]] = $items[1];
            }
        }

        $stop = empty($data['errors'])
            ? SiHookStop::find($this->modx->placeholders, $plPrefix, $this->hooks)
            : null;
        if ($stop) {
            $this->modx->log(\modX::LOG_LEVEL_ERROR, SiHookStop::message($stop, (string)$this->formName, (string)$this->presetName));
        }

        if (!empty($data['errors'])) {
            $message = $this->params['validationErrorMessage'] ?? '';
            $success = false;
        } elseif ($stop && $this->modx->getOption('si_error_on_failed_hook', null, false)) {
            $message = 'si_msg_hook_failed_err';
            $success = false;
        } else {
            $message = $this->params['successMessage'];
            $success = true;

            $data['redirectTimeout'] = $this->params['redirectTimeout'] ?? 2000;
            $data['redirectUrl'] = siRedirect::url($this->modx, $this->params['redirectTo'] ?? '');
            if (!$data['redirectUrl'] && !empty($this->params['reloadPage'])) {
                $data['redirectUrl'] = $_SERVER['HTTP_REFERER'] ?? '';
            }
        }

        return ['success' => $success, 'message' => $message, 'data' => $data];
    }


    /**
     * @param array $filesData
     * @param int|null $totalCount
     * @return array
     */
    public function validateFiles(array $filesData, ?int $totalCount = 0): array
    {
        $this->modx->invokeEvent('OnBeforeFileValidate', [
            'formName' => $this->formName,
            'presetName' => $this->presetName,
            'SendIt' => $this,
            'filesData' => $filesData,
            'totalCount' => $totalCount
        ]);

        $totalCount = $this->modx->event->returnedValues['totalCount'] ?? $totalCount;

        $uploaddir = $this->getSessionUploadDir();
        if ($uploaddir === '') {
            return $this->error('si_msg_file_remove_session_err', [], ['filename' => '']);
        }
        $allowExt = !empty($this->params['allowExt']) ? explode(',', $this->params['allowExt']) : [];
        $maxSize = !empty($this->params['maxSize']) ? (float)$this->params['maxSize'] * 1024 * 1024 : 1024 * 1024;
        $maxCount = !empty($this->params['maxCount']) ? (int)$this->params['maxCount'] : 1;
        $status = 'success';
        $data['fileNames'] = [];
        $data['errors'] = [];
        $data['names'] = [];
        $data['portion'] = !empty($this->params['portion']) ? $this->params['portion'] : 0.1;
        $data['threadsQuantity'] = !empty($this->params['threadsQuantity']) ? $this->params['threadsQuantity'] : 1;
        $validated = [];

        if ($maxCount < ($totalCount + count($filesData))) {
            $left = $maxCount - $totalCount;
            $declension = $this->getDeclension($left, 'файл', 'файла', 'файлов');
            if ($totalCount === 0) {
                $data['errors']['size'] = $this->modx->lexicon('si_msg_files_maxcount_err', ['left' => $left, 'declension' => $declension]);
            } elseif ($left === 0) {
                $data['errors']['size'] = $this->modx->lexicon('si_msg_files_loaded_err');
            } else {
                $data['errors']['size'] = $this->modx->lexicon('si_msg_files_count_err', ['left' => $left, 'declension' => $declension]);
            }
            return $this->error('', $data);
        }

        // Потолок суммарного объёма на сессию: уже принятые файлы + заявленные к загрузке.
        if ($this->maxSessionUpload > 0) {
            $sessionTotal = 0;
            foreach ($this->session['uploadFiles'] ?? [] as $existing) {
                $sessionTotal += (int)($existing['size'] ?? 0);
            }
            $incomingTotal = array_sum(array_map('intval', (array)$filesData));
            if ($sessionTotal + $incomingTotal > $this->maxSessionUpload) {
                $data['errors']['size'] = $this->modx->lexicon('si_msg_files_total_err');
                return $this->error('', $data);
            }
        }

        foreach ($filesData as $filename => $filesize) {
            $data['aliases'][$filename] = $filename;

            $safeName = $this->sanitizeFileName((string)$filename, 'upload', $uploaddir);
            $target = $safeName !== '' ? $this->resolveInsideDir($uploaddir, $safeName) : '';
            if ($safeName === '' || $target === '') {
                $data['errors'][$filename] = $this->modx->lexicon('si_msg_file_name_err');
                $data['fileNames'][] = $filename;
                $status = 'error';
                continue;
            }
            $data['names'][$filename] = $safeName;

            list($nameWithoutExt, $fileExt) = $this->splitFileName($safeName);
            $dir = $uploaddir . $nameWithoutExt . '/';
            if ($status === 'error') {
                $data['fileNames'][] = $filename;
            }

            if (file_exists($target)) {
                $data['loaded'][$filename] = str_replace($this->basePath, '', $this->uploaddir) . $this->session['session_id'] . '/' . $safeName;
                $status = 'success';
            }
            $uploadedSize = $this->session['uploadedSize'][$filename] ?? 0;
            if (file_exists($dir) && $uploadedSize) {
                $percent = $this->getPercent($uploadedSize, $filesize);
                if ($percent < 100 && $percent > 0) {
                    $chunks = scandir($dir);
                    unset($chunks[0], $chunks[1]);
                    $msg = $this->getLoadingMsg($percent, $uploadedSize, $filesize, $filename);
                    $data['start'][$filename] = [
                        'percent' => "{$percent}%",
                        'bytes' => $uploadedSize,
                        'chunks' => implode(',', $chunks),
                        'msg' => $msg
                    ];
                }
            }
            $isValid = true;
            if ($maxSize <= $filesize) {
                $data['errors'][$filename] = ($data['errors'][$filename] ?? '') . $this->modx->lexicon('si_msg_file_size_err');
                $data['fileNames'][] = $filename;
                $status = 'error';
                $isValid = false;
            }
            if (!in_array($fileExt, $allowExt)) {
                $data['errors'][$filename] = ($data['errors'][$filename] ?? '') . $this->modx->lexicon('si_msg_file_extention_err');
                $data['fileNames'][] = $filename;
                $status = 'error';
                $isValid = false;
            }

            if ($isValid) {
                // uploadChunk принимает только то, что прошло эту проверку, и с теми же параметрами
                $validated[$safeName] = [
                    'client' => (string)$filename,
                    'size' => (float)$filesize,
                    'ext' => $fileExt,
                    'preset' => $this->presetName,
                    'portion' => (float)$data['portion'],
                    'maxSize' => $maxSize,
                ];
            }
        }

        if ($validated) {
            $uploadFiles = array_merge($this->session['uploadFiles'] ?? [], $validated);
            SendIt::setSession($this->modx, ['uploadFiles' => $uploadFiles]);
            $this->session['uploadFiles'] = $uploadFiles;
        }

        $data['fileNames'] = array_unique($data['fileNames']);
        $data['queueMsg'] = $this->modx->lexicon('si_msg_queue');
        return $this->$status('', $data);
    }


    /**
     * @param int $number
     * @param string $form1
     * @param string $form2
     * @param string $form3
     * @return string
     */
    private function getDeclension(int $number, string $form1, string $form2, string $form3): string
    {
        $number = abs($number) % 100;
        $mod = $number % 10;
        if ($number > 10 && $number < 20) {
            return $form3;
        } elseif ($mod > 1 && $mod < 5) {
            return $form2;
        } elseif ($mod == 1) {
            return $form1;
        } else {
            return $form3;
        }
    }

    /**
     * @param string $content
     * @param array $headers
     * @return array
     */
    public function uploadChunk(string $content, array $headers): array
    {
        $requestedName = (string)($headers['x-content-name'] ?? '');
        $chunkId = $headers['x-chunk-id'] ?? '';
        $totalLength = $headers['x-total-length'] ?? '';
        $displayName = basename(str_replace('\\', '/', $requestedName));

        // приём чанка разрешён только для файла, который уже прошёл серверную валидацию в этой сессии
        list($safeName, $file) = $this->findValidatedFile($requestedName);
        if (!$file) {
            return $this->error('si_msg_file_not_validated_err', [], ['filename' => $displayName]);
        }

        if (!is_numeric($chunkId) || (int)$chunkId < 0 || !is_numeric($totalLength) || (float)$totalLength <= 0) {
            return $this->error('si_msg_file_upload_params_err', [], ['filename' => $displayName]);
        }

        $chunkId = (int)$chunkId;
        $totalLength = (float)$totalLength;
        $portion = !empty($file['portion']) ? (float)$file['portion'] * 1024 * 1024 : 1024 * 1024;
        $maxSize = !empty($file['maxSize']) ? (float)$file['maxSize'] : 0;
        if ($totalLength > (float)$file['size'] || ($maxSize && $totalLength > $maxSize)) {
            return $this->error('si_msg_file_size_err', [], ['filename' => $displayName]);
        }
        if (strlen($content) > $portion + 1024 || $chunkId > ceil((float)$file['size'] / $portion)) {
            return $this->error('si_msg_file_upload_params_err', [], ['filename' => $displayName]);
        }

        $uploaddir = $this->getSessionUploadDir();
        $filename = $uploaddir !== '' ? $this->resolveInsideDir($uploaddir, $safeName) : '';
        if ($filename === '') {
            return $this->error('si_msg_file_name_err', [], ['filename' => $displayName]);
        }

        $relativePath = str_replace($this->basePath, '', $this->uploaddir) . $this->session['session_id'] . '/' . $safeName;

        // Потолок суммарного объёма на сессию по фактически записанным байтам.
        if ($this->maxSessionUpload > 0) {
            $sessionBytes = array_sum(array_map('intval', (array)($this->session['uploadedSize'] ?? [])));
            if ($sessionBytes + strlen($content) > $this->maxSessionUpload) {
                return $this->error('si_msg_files_total_err', [], ['filename' => $displayName]);
            }
        }

        if (!is_dir($uploaddir)) {
            mkdir($uploaddir, 0755, true);
        }

        if (file_exists($filename)) {
            return $this->success($this->modx->lexicon('si_msg_loading', [
                'filename' => $displayName,
                'percent' => 100
            ]), [
                'path' => $relativePath,
                'percent' => "100%",
                'filename' => $requestedName,
                'savedName' => $safeName,
                'chunkId' => $chunkId,
            ]);
        }

        list($nameWithoutExt, $fileExt) = $this->splitFileName($safeName);

        $dir = $this->resolveInsideDir($uploaddir, $nameWithoutExt . '/');
        if ($dir === '') {
            return $this->error('si_msg_file_name_err', [], ['filename' => $displayName]);
        }
        $dir .= '/';
        $chunkName = $fileExt !== '' ? $chunkId . '.' . $fileExt : (string)$chunkId;
        $chunkPath = $dir . $chunkName;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (!file_exists($chunkPath) || filesize($chunkPath) < strlen($content)) {
            file_put_contents($chunkPath, $content);
        }

        $countChunks = count(scandir($dir)) - 2;
        $uploadedSize = $countChunks * $portion;
        if ($uploadedSize > $totalLength) {
            $uploadedSize = $totalLength;
        }
        $percent = $this->getPercent($uploadedSize, $totalLength);
        $msg = $this->getLoadingMsg($percent, $uploadedSize, $totalLength, $displayName);
        if ($uploadedSize < $totalLength) {
            return $this->success($msg, [
                'percent' => "$percent%",
                'bytes' => $this->session['uploadedSize'][$safeName] ?? 0,
                'filename' => $requestedName,
                'savedName' => $safeName,
                'chunkId' => $chunkId,
            ]);
        }

        $i = 0;
        while (file_exists($dir . ($fileExt !== '' ? $i . '.' . $fileExt : (string)$i))) {
            $name = $dir . ($fileExt !== '' ? $i . '.' . $fileExt : (string)$i);
            if (!file_exists($filename)) {
                $fout = fopen($filename, "wb");
            } else {
                $fout = fopen($filename, "ab");
            }
            $fin = fopen($name, "rb");
            if ($fin) {
                while (!feof($fin)) {
                    $data = fread($fin, 1024 * 1024);
                    fwrite($fout, $data);
                }
                fclose($fin);
            }
            fclose($fout);
            unlink($name);
            $i++;
        }

        SendIt::removeDir($dir, $this->modx);

        if ($this->modx->getOption('si_check_file_content', '', true) && !$this->contentAllowed($filename, $fileExt)) {
            @unlink($filename);
            return $this->error('si_msg_file_content_err', [], ['filename' => $displayName]);
        }

        return $this->success($msg, [
            'path' => $relativePath,
            'percent' => "$percent%",
            'filename' => $requestedName,
            'savedName' => $safeName,
            'chunkId' => $chunkId,
        ]);
    }

    /**
     * @param string $path
     * @param string $extension
     * @return bool
     */
    private function contentAllowed(string $path, string $extension): bool
    {
        require_once __DIR__ . '/filecontent.class.php';
        $result = siFileContent::matches($path, $extension);
        if ($result === null) {
            $this->modx->log(\modX::LOG_LEVEL_ERROR, '[SendIt] Содержимое файла не проверено: нет расширения PHP fileinfo');
        }

        return $result !== false;
    }

    /**
     * @param string $filename
     * @return array
     */
    private function getFileParts(string $filename): array
    {
        $nameParts = explode('.', $filename);
        $lastIndex = count($nameParts) - 1;
        $fileExt = $nameParts[$lastIndex];
        unset($nameParts[$lastIndex]);
        $nameWithoutExt = implode('.', $nameParts);
        return [$nameWithoutExt, $fileExt];
    }

    /**
     * Приводит имя файла к правилам пакета, затем даёт проекту переопределить его
     * событием siOnSanitizeFileName и в любом случае прогоняет результат через
     * обязательный security-постфильтр.
     *
     * @param string $name имя, пришедшее от клиента
     * @param string $context upload|remove
     * @param string $directory каталог, в который планируется запись
     * @return string безопасное имя (может содержать относительный подпуть) или '' при отказе
     */
    public function sanitizeFileName(string $name, ?string $context = 'upload', ?string $directory = ''): string
    {
        $sanitized = $this->hardenFileName($this->defaultFileName($name));
        if ($this->inSanitizeFileName) {
            return $sanitized;
        }

        $this->inSanitizeFileName = true;
        list(, $extension) = $this->splitFileName($sanitized);
        $this->modx->invokeEvent('siOnSanitizeFileName', [
            'name' => $name,
            'sanitized' => $sanitized,
            'extension' => $extension,
            'directory' => $directory,
            'context' => $context ?: 'upload',
            'formName' => $this->formName,
            'presetName' => $this->presetName,
            'SendIt' => $this,
        ]);
        $this->inSanitizeFileName = false;

        $custom = '';
        if (isset($this->modx->event->returnedValues['name'])) {
            $custom = $this->modx->event->returnedValues['name'];
            // иначе имя, возвращённое для одного файла, протечёт на все следующие в цикле
            unset($this->modx->event->returnedValues['name']);
        }

        if (!is_string($custom) || trim($custom) === '') {
            return $sanitized;
        }

        // всё, что вернул проект, обязано пройти постфильтр: событие задаёт стиль имени, но не безопасность
        return $this->hardenFileName($custom);
    }

    /**
     * Правила именования пакета по умолчанию. Совпадают с translitName() клиентского
     * загрузчика, чтобы без плагина проекта имя на сервере и на клиенте не расходилось.
     *
     * @param string $name
     * @return string
     */
    private function defaultFileName(string $name): string
    {
        list($base, $extension) = $this->splitFileName(basename(str_replace('\\', '/', $name)));
        $base = $this->translitFileName($base);
        $extension = $this->normalizeExtension($extension);

        return $extension !== '' ? $base . '.' . $extension : $base;
    }

    /**
     * Обязательный security-постфильтр: срезает путь наружу, управляющие символы,
     * схлопывает точки и обезвреживает исполняемые расширения.
     *
     * @param string $name
     * @return string
     */
    private function hardenFileName(string $name): string
    {
        $name = str_replace(["\0", '\\'], ['', '/'], $name);
        $segments = explode('/', $name);
        $filePart = (string)array_pop($segments);

        $directories = [];
        foreach ($segments as $segment) {
            $segment = $this->translitFileName($segment);
            if ($segment === '') {
                continue;
            }
            $directories[] = mb_substr($segment, 0, self::FILE_NAME_LIMIT, 'UTF-8');
        }

        list($base, $extension) = $this->splitFileName($filePart);
        $base = $this->translitFileName($base);
        $extension = $this->normalizeExtension($extension);

        $blocked = $this->blockedExtExtra
            ? array_merge(self::BLOCKED_EXTENSIONS, $this->blockedExtExtra)
            : self::BLOCKED_EXTENSIONS;
        if ($extension !== '' && in_array($extension, $blocked, true)) {
            // shell.php -> shell-php: исполняемое расширение уезжает в базу имени, а не остаётся хвостом
            $base = $this->translitFileName($base . '-' . $extension);
            $extension = '';
        }

        if ($base === '') {
            return '';
        }

        $base = mb_substr($base, 0, self::FILE_NAME_LIMIT, 'UTF-8');
        $filePart = $extension !== '' ? $base . '.' . $extension : $base;
        $result = implode('/', array_merge($directories, [$filePart]));

        return mb_strlen($result, 'UTF-8') > self::FILE_PATH_LIMIT ? '' : $result;
    }

    /**
     * @param string $filename
     * @return array [база имени, расширение]
     */
    private function splitFileName(string $filename): array
    {
        $position = strrpos($filename, '.');
        if ($position === false) {
            return [$filename, ''];
        }

        return [substr($filename, 0, $position), substr($filename, $position + 1)];
    }

    /**
     * @param string $extension
     * @return string
     */
    private function normalizeExtension(string $extension): string
    {
        return strtolower((string)preg_replace('/[^0-9a-zA-Z]/', '', $extension));
    }

    /**
     * Транслитерация без ext-intl: результат обязан быть одинаковым на любом хостинге,
     * иначе одно и то же имя даёт разные файлы на разных серверах.
     *
     * @param string $value
     * @return string
     */
    private function translitFileName(string $value): string
    {
        $converter = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd',
            'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i',
            'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n',
            'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't',
            'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch',
            'ш' => 'sh', 'щ' => 'sch', 'ь' => '', 'ы' => 'y', 'ъ' => '',
            'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];

        $value = mb_strtolower($value, 'UTF-8');
        $result = '';
        $length = mb_strlen($value, 'UTF-8');
        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($value, $i, 1, 'UTF-8');
            $result .= $converter[$char] ?? $char;
        }

        $result = (string)preg_replace('/[^0-9a-z]+/', '-', $result);

        return trim($result, '-');
    }

    /**
     * Резолвит относительный путь внутри каталога и гарантирует, что он оттуда не вышел.
     *
     * @param string $base каталог, за пределы которого выходить нельзя
     * @param string $relative относительный путь
     * @return string абсолютный путь или '' если путь небезопасен
     */
    private function resolveInsideDir(string $base, string $relative): string
    {
        if ($relative === '' || strpos($relative, "\0") !== false) {
            return '';
        }

        $relative = str_replace('\\', '/', $relative);
        if (strpos($relative, '/') === 0 || preg_match('/^[a-z]:/i', $relative)) {
            return '';
        }

        $baseCanonical = $this->canonicalizePath($base);
        $target = $this->canonicalizePath($baseCanonical . '/' . $relative);
        if ($baseCanonical === '' || $target === '' || strpos($target, $baseCanonical . '/') !== 0) {
            return '';
        }

        // существующий путь дополнительно проверяем по realpath — на случай симлинка внутри каталога
        if (file_exists($target)) {
            $realTarget = realpath($target);
            $realBase = realpath($baseCanonical);
            if (!$realTarget || !$realBase || strpos($realTarget . '/', rtrim($realBase, '/') . '/') !== 0) {
                return '';
            }
        }

        return $target;
    }

    /**
     * @param string $path
     * @return string
     */
    private function canonicalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $isAbsolute = strpos($path, '/') === 0;
        $result = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($result);
                continue;
            }
            $result[] = $part;
        }

        return ($isAbsolute ? '/' : '') . implode('/', $result);
    }

    /**
     * @return string каталог загрузок текущей сессии или '' если сессии нет
     */
    private function getSessionUploadDir(): string
    {
        $sessionId = (string)($this->session['session_id'] ?? '');
        // без session_id границей стал бы весь каталог загрузок, то есть файлы всех сессий
        if ($sessionId === '' || $sessionId !== basename(str_replace('\\', '/', $sessionId)) || $sessionId === '.' || $sessionId === '..') {
            return '';
        }

        return $this->uploaddir . $sessionId . '/';
    }

    /**
     * Ищет файл в списке прошедших серверную валидацию: сначала по итоговому имени,
     * затем по имени, под которым файл прислал клиент (совместимость со старым JS).
     *
     * @param string $name
     * @return array [итоговое имя, запись] либо ['', []]
     */
    private function findValidatedFile(string $name): array
    {
        if ($name === '') {
            return ['', []];
        }

        $files = $this->session['uploadFiles'] ?? [];
        if (isset($files[$name])) {
            return [$name, $files[$name]];
        }

        foreach ($files as $safeName => $file) {
            if (isset($file['client']) && $file['client'] === $name) {
                return [(string)$safeName, $file];
            }
        }

        return ['', []];
    }

    /**
     * @param int $percent
     * @param int $uploadedSize
     * @param int $totalSize
     * @param string $filename
     * @return string
     */
    protected function getLoadingMsg(int $percent, int $uploadedSize, int $totalSize, string $filename): string
    {
        $unit = $this->params['loadedUnit'] ?? '%';
        $key = 'si_msg_loading_bytes';
        $data = [
            'filename' => $filename,
            'unit' => $unit
        ];
        switch (strtolower($unit)) {
            case 'b':
                $data['bytes'] = $uploadedSize;
                $data['total'] = $totalSize;
                break;
            case 'kb':
                $data['bytes'] = round($uploadedSize / 1024);
                $data['total'] = round($totalSize / 1024);
                break;
            case 'mb':
                $data['bytes'] = round($uploadedSize / (1024 * 1024), 1);
                $data['total'] = round($totalSize / (1024 * 1024), 1);
                break;
            case 'gb':
                $data['bytes'] = round($uploadedSize / (1024 * 1024 * 1024), 2);
                $data['total'] = round($totalSize / (1024 * 1024 * 1024), 2);
                break;
            default:
                $key = 'si_msg_loading';
                $data['percent'] = $percent;
                break;
        }
        return $this->modx->lexicon($key, $data);
    }

    /**
     * @param int $uploadedSize
     * @param int $totalSize
     * @return int
     */
    protected function getPercent(int $uploadedSize, int $totalSize): int
    {
        $percent = round($uploadedSize * 100 / $totalSize, $this->roundPrecision);
        if ($percent > 99) {
            $percent = 100;
        }
        return $percent;
    }

    /**
     * @param string $dir
     * @param \modX $modx
     * @return void
     */
    public static function removeDir(string $dir, \modX $modx, string $base = ''): void
    {
        $allowDirs = $modx->getOption('si_allow_dirs', '', 'uploaded_files');
        $allowDirs = explode(',', $allowDirs);
        $dirParts = explode('/', $dir);
        if (empty(array_intersect($allowDirs, $dirParts))) {
            return;
        }

        // путь обязан лежать строго внутри каталога загрузок: `../` в session_id не даёт выйти наружу
        if ($base !== '') {
            $canonBase = rtrim(self::canonicalPath($base), '/');
            $canonDir = self::canonicalPath($dir);
            if ($canonBase === '' || $canonDir === '' || $canonDir === $canonBase
                || strpos($canonDir . '/', $canonBase . '/') !== 0) {
                return;
            }
        }

        if (substr($dir, -1) !== '/') {
            $dir .= '/';
        }

        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . $object) && !is_link($dir . $object)) {
                        SendIt::removeDir($dir . $object, $modx, $base);
                    } else {
                        if (file_exists($dir . $object)) {
                            unlink($dir . $object);
                        }
                    }
                }
            }
            if (file_exists($dir) && is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    /**
     * Допустимый session_id/ключ записи сессии: буквы, цифры, запятая, дефис, подчёркивание
     * (PHP session_id, hex при si_use_custom_session_id, внутренние ключи вида `code_<md5>`,
     * `rate_<md5>`, `ip_<md5>`), но без `/`, `.`, `\` — путь `../` в каталог загрузок не выйдет.
     * @param string $id
     * @return bool
     */
    public static function isValidId(string $id): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9,_\-]{1,128}$/', $id);
    }

    /**
     * Канонизация пути без обращения к ФС: убирает `.`/`..`, не идёт по симлинкам.
     * @param string $path
     * @return string
     */
    public static function canonicalPath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $absolute = strpos($path, '/') === 0;
        $result = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($result);
                continue;
            }
            $result[] = $part;
        }

        return ($absolute ? '/' : '') . implode('/', $result);
    }

    /**
     * @param string $path
     * @param bool|null $nomsg
     * @return array
     */
    public function removeFile(string $path, ?bool $nomsg = false): array
    {
        $filename = basename(str_replace('\\', '/', $path));
        $uploaddir = $this->getSessionUploadDir();
        if ($uploaddir === '' && !$this->forceRemove) {
            return $this->error('si_msg_file_remove_session_err', [], ['filename' => $filename]);
        }

        if ($this->forceRemove) {
            // внутренний вызов из кода проекта — путь считается доверенным
            $target = $path;
            $chunkDir = str_replace($filename, '', $path);
        } else {
            $relative = $this->getPathInsideUploadDir($path, $uploaddir);
            $target = $relative !== '' ? $this->resolveInsideDir($uploaddir, $relative) : '';
            if ($target === '') {
                return $this->error('si_msg_file_remove_session_err', [], ['filename' => $filename]);
            }
            // файла может не быть, если загрузка оборвалась — тогда убираем каталог его чанков,
            // а не каталог сессии целиком, как делала прежняя реализация
            list($nameWithoutExt) = $this->splitFileName($relative);
            $chunkDir = $nameWithoutExt !== '' ? $this->resolveInsideDir($uploaddir, $nameWithoutExt . '/') : '';
        }

        $this->modx->invokeEvent('OnBeforeFileRemove', [
            'path' => $target,
            'SendIt' => $this
        ]);

        unset($this->session['uploadedSize'][$filename]);
        SendIt::setSession($this->modx, ['uploadedSize' => $this->session['uploadedSize'] ?? []]);

        if (!empty($this->session['uploadFiles'])) {
            $uploadFiles = $this->session['uploadFiles'];
            list($safeName) = $this->findValidatedFile(ltrim(str_replace($uploaddir, '', $target), '/'));
            if ($safeName !== '') {
                unset($uploadFiles[$safeName]);
                SendIt::setSession($this->modx, ['uploadFiles' => $uploadFiles]);
                $this->session['uploadFiles'] = $uploadFiles;
            }
        }

        if (file_exists($target)) {
            unlink($target);
        } elseif ($chunkDir && file_exists($chunkDir)) {
            $this->removeDir($chunkDir, $this->modx);
        }

        $msg = 'si_msg_file_remove_success';
        if ($nomsg) {
            $msg = '';
        }

        return $this->success($msg, [
            'filename' => $filename,
            'path' => str_replace($this->basePath, '', $path),
            'nomsg' => $nomsg
        ]);
    }

    /**
     * Переводит присланный клиентом путь в путь относительно каталога загрузок сессии.
     *
     * @param string $path
     * @param string $uploaddir
     * @return string относительный путь или '' если путь ведёт наружу
     */
    private function getPathInsideUploadDir(string $path, string $uploaddir): string
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || strpos($path, "\0") !== false) {
            return '';
        }

        $absolute = strpos($path, $this->basePath) === 0
            ? $path
            : rtrim($this->basePath, '/') . '/' . ltrim($path, '/');

        $absolute = $this->canonicalizePath($absolute);
        $base = $this->canonicalizePath($uploaddir);
        if ($base === '' || strpos($absolute, $base . '/') !== 0) {
            return '';
        }

        return substr($absolute, strlen($base) + 1);
    }

    /**
     *
     * @param string|null $message
     * @param array|null $data
     * @param array|null $placeholders
     *
     * @return array
     */
    public function error(?string $message = '', ?array $data = [], ?array $placeholders = []): array
    {
        return $this->getResponse(false, $message ?? '', $data ?? [], $placeholders ?? []);
    }

    /**
     *
     * @param string|null $message
     * @param array|null $data
     * @param array|null $placeholders
     *
     * @return array
     */
    public function success(?string $message = '', ?array $data = [], ?array $placeholders = []): array
    {
        return $this->getResponse(true, $message ?? '', $data ?? [], $placeholders ?? []);
    }

    /**
     *
     * @param bool $status
     * @param string $message
     * @param array $data
     * @param array $placeholders
     *
     * @return array
     */
    private function getResponse(bool $status, string $message = '', array $data = [], array $placeholders = []): array
    {
        $this->response = array_merge($this->params, $data);

        $this->modx->invokeEvent('OnBeforeReturnResponse', [
            'formName' => $this->formName,
            'presetName' => $this->presetName,
            'SendIt' => $this
        ]);

        $this->response = $this->unsetParams($this->response);

        unset($this->response['SendIt']);

        if (!empty($this->newPowChallenge)) {
            $this->response['_newPowChallenge'] = $this->newPowChallenge;
        }
        if (!empty($this->newBehaviorKey)) {
            $this->response['_newBehaviorKey'] = $this->newBehaviorKey;
        }

        return [
            'success' => $status,
            'message' => $this->modx->lexicon($message, $placeholders),
            'data' => $this->response,
        ];
    }

    /**
     * @param array $paramList
     * @return array
     */
    private function unsetParams(array $paramList): array
    {
        if (!empty($this->unsetParamsList)) {
            foreach ($this->unsetParamsList as $param) {
                unset($paramList[$param]);
            }
        }
        return $paramList;
    }

    /**
     * @param \modX $modx
     * @param array|null $values
     * @param string|null $sessionId
     * @param string|null $className
     * @return void
     */
    public static function setSession(\modX $modx, ?array $values = [], ?string $sessionId = '', ?string $className = 'SendIt'): void
    {
        $sessionId = $sessionId ?: ($_COOKIE['siSession'] ?? '');
        if (!$sessionId || !self::isValidId($sessionId)) {
            return;
        }

        if (!isset($modx->packages['sendit'])) {
            $corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
            $modx->addPackage('sendit', $corePath . 'components/sendit/model/');
        }       

        if (!$session = $modx->getObject('siSession', ['session_id' => $sessionId, 'class_name' => $className])) {
            $session = $modx->newObject('siSession');
        }
        if (!$session) {
            (new siLogger($modx))->write('Таблица si_sessions не найдена', [], 'error', 'session');
            return;
        }
        $item = $session->get('data') ? json_decode($session->get('data'), true) : [];
        $item = array_merge($item, $values);
        $session->fromArray([
            'session_id' => $sessionId,
            'data' => $item ? json_encode($item) : '',
            'class_name' => $className,
            'createdon' => time(),
        ]);
        $session->save();
    }

    /**
     * @param \modX $modx
     * @param string|null $sessionId
     * @param string|null $className
     * @return array
     */
    public static function getSession(\modX $modx, ?string $sessionId = '', ?string $className = 'SendIt'): array
    {
        if (!isset($modx->packages['sendit'])) {
            $corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
            $modx->addPackage('sendit', $corePath . 'components/sendit/model/');
        }
        $sessionId = $sessionId ?: $_COOKIE['siSession'];
        if (!$session = $modx->getObject('siSession', ['session_id' => $sessionId, 'class_name' => $className])) {
            return [];
        }
        $sessionData = $session->get('data') ? json_decode($session->get('data'), true) : [];
        $sessionData['session_id'] = $sessionId;
        return $sessionData;
    }

    /**
     * @param \modX $modx
     * @param string|null $className
     * @return void
     */
    public static function clearSession(\modX $modx, ?string $className = 'SendIt'): void
    {
        if (empty($modx->packages['sendit'])) {
            $corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
            $modx->addPackage('sendit', $corePath . 'components/sendit/model/');
        }
        $assetsPath = $modx->getOption('assets_path', null, '');
        $uploaddir = $modx->getOption('si_uploaddir', '', '[[+asseetsUrl]]components/sendit/uploaded_files/');
        $uploaddir = str_replace('[[+asseetsUrl]]', $assetsPath, $uploaddir);
        $storageTime = $modx->getOption('si_storage_time', '', 86400);
        $max = date('Y-m-d H:i:s', time() - $storageTime);
        $sessions = $modx->getIterator('siSession', ['class_name' => $className, 'createdon:<' => $max]);
        foreach ($sessions as $session) {
            $sessionId = (string)$session->get('session_id');
            // файлы удаляем только для записей корректного вида; недопустимый id — чистим лишь строку
            if ($className === 'SendIt' && self::isValidId($sessionId)) {
                SendIt::removeDir($uploaddir . $sessionId, $modx, $uploaddir);
            }
            $session->remove();
        }

        // Служебные записи лимитов (антиспам по IP/сессии) чистим вместе с основными сессиями.
        if ($className === 'SendIt') {
            $modx->removeCollection('siSession', [
                'class_name' => 'siRateLimit',
                'createdon:<' => $max,
            ]);
        }
    }

    /**
     * @param \modX $modx
     * @return string
     */
    public static function getSessionId(\modX $modx): string
    {
        if ($modx->getOption('si_use_custom_session_id', '', false)) {
            // Идентификатор сессии всегда криптослучайный: по нему нельзя предсказать чужой.
            return bin2hex(random_bytes(16));
        }
        return session_id();
    }
}
