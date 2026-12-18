<?php

include_once __DIR__ . '/authcode.class.php';
include_once __DIR__ . '/userfinder.class.php';
include_once dirname(__DIR__) . '/identification.class.php';

/**
 * Вход и регистрация по одноразовому коду (хук siCodeIdentification, method login|register|auto).
 * auto: получатель найден среди пользователей — login(), иначе register().
 * Код проверяется здесь заново и гасится: без этого пресет без валидатора siCheckCode
 * пускал бы в любой аккаунт по одному номеру телефона.
 */
class siCodeIdentification
{
    private \modX $modx;
    private object $hook;
    private array $config;
    private array $values;
    private siAuthCode $codes;

    public function __construct(\modX $modx, object $hook, array $config = [])
    {
        $this->modx = $modx;
        $this->hook = $hook;
        $this->config = array_merge(['codeField' => 'phone', 'codeInputField' => 'code', 'errorFieldName' => 'errorLogin'], $config);
        $this->values = $hook->getValues();
        $this->codes = new siAuthCode($modx, $this->config);
        $modx->lexicon->load('sendit:default');
    }

    /**
     * @return bool
     */
    public function login(): bool
    {
        $field = $this->config['codeField'];
        $recipient = (string)($this->values[$field] ?? '');
        $username = self::findUsername($this->modx, $field, $recipient);
        if (Identification::hideUser($this->modx, $this->config)) {
            // сначала код: неизвестному получателю ушёл «пустой» код, ответ тот же, что существующему
            if (!$this->checkCode($recipient)) {
                return false;
            }
            if (!$username) {
                $this->hook->addError($this->config['errorFieldName'], $this->modx->lexicon('si_msg_auth_failed'));
                return false;
            }
        } else {
            if (!$username) {
                $this->hook->addError($field, $this->modx->lexicon('si_msg_code_user_nf'));
                return false;
            }
            if (!$this->checkCode($recipient)) {
                return false;
            }
        }
        if (!Identification::loginWithoutPass($username, $this->modx, $this->config)) {
            $this->hook->addError($this->config['errorFieldName'], $this->modx->lexicon('si_msg_login_err'));
            return false;
        }
        $this->modx->invokeEvent('siOnCodeLogin', ['method' => 'login', 'user' => $this->modx->user, 'recipient' => $recipient]);
        return true;
    }

    /**
     * Регистрация через Identification::register(): пароль генерируется, вход — по autoLogin пресета.
     * @return bool
     */
    public function register(): bool
    {
        $field = $this->config['codeField'];
        $recipient = (string)($this->values[$field] ?? '');
        if (self::findUsername($this->modx, $field, $recipient)) {
            $this->hook->addError($field, $this->modx->lexicon('si_msg_code_user_exists_err'));
            return false;
        }
        if (!$this->checkCode($recipient)) {
            return false;
        }
        if (!(new Identification($this->modx, $this->hook, $this->config))->register()) {
            return false;
        }
        $this->modx->invokeEvent('siOnCodeLogin', ['method' => 'register', 'user' => $this->modx->user, 'recipient' => $recipient]);
        return true;
    }

    /**
     * Вход, если получатель есть среди пользователей, иначе регистрация.
     * siOnCodeLogin получает фактическую ветку (method login или register).
     * Неактивный или заблокированный пользователь найден — уходит в login() и получает ошибку входа.
     * @return bool
     */
    public function auto(): bool
    {
        $field = $this->config['codeField'];
        $recipient = (string)($this->values[$field] ?? '');
        return self::findUsername($this->modx, $field, $recipient) !== '' ? $this->login() : $this->register();
    }

    /**
     * Пользователь по полю modUser или modUserProfile (username, email, phone, mobilephone...).
     * @param \modX $modx
     * @param string $field
     * @param string $value
     * @return string username или пустая строка
     */
    public static function findUsername(\modX $modx, string $field, string $value): string
    {
        return (new siUserFinder($modx, [$field], siUserFinder::MATCH_ALL, siUserFinder::MULTIPLE_FIRST))->find($value)[0] ?? '';
    }

    /**
     * @param string $recipient
     * @return bool
     */
    private function checkCode(string $recipient): bool
    {
        $input = $this->config['codeInputField'];
        if (!$this->codes->verify($recipient, (string)($this->values[$input] ?? ''), true)) {
            $this->hook->addError($input, $this->codes->getError());
            return false;
        }
        return true;
    }
}
