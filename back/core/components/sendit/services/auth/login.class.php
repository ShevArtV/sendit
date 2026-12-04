<?php

include_once __DIR__ . '/authcode.class.php';
include_once __DIR__ . '/userfinder.class.php';
include_once __DIR__ . '/secretmode.class.php';
include_once dirname(__DIR__) . '/identification.class.php';

/**
 * Вход одной формой (хук siLogin): логин — email, телефон или username (поиск по si_auth_fields),
 * в общее поле вводят одноразовый код или пароль, что именно — решает si_auth_secret_mode.
 */
class siLogin
{
    private \modX $modx;
    private object $hook;
    private array $config;
    private array $values;

    public function __construct(\modX $modx, object $hook, array $config = [])
    {
        $this->modx = $modx;
        $this->hook = $hook;
        $this->config = array_merge(['loginField' => 'login', 'secretField' => 'password', 'errorFieldName' => 'errorLogin'], $config);
        $this->values = $hook->getValues();
        $modx->lexicon->load('sendit:default');
    }

    /**
     * @return bool
     */
    public function login(): bool
    {
        $login = trim((string)($this->values[$this->config['loginField']] ?? ''));
        $secret = (string)($this->values[$this->config['secretField']] ?? '');
        if ($login === '' || trim($secret) === '') {
            return $this->error($this->modx->lexicon('si_msg_login_err'));
        }

        $hide = Identification::hideUser($this->modx, $this->config);
        $username = siUserFinder::fromConfig($this->modx, $this->config)->resolve($login);
        $codes = new siAuthCode($this->modx, $this->config);
        $mode = trim((string)($this->config['secretMode'] ?? '')) ?: (string)$this->modx->getOption('si_auth_secret_mode', null, siSecretMode::AUTO, true);
        $kind = siSecretMode::detect($mode, $secret, $codes->getLength(), $codes->hasActive($login));

        if ($kind !== siSecretMode::PASSWORD) {
            if ($codes->verify($login, $secret, true)) {
                return $this->loginByCode($username, $login, $hide);
            }
            if ($kind === siSecretMode::CODE) {
                return $this->error($codes->getError(), $this->config['secretField']);
            }
        }

        if ($username === '') {
            return $this->error($this->modx->lexicon($hide ? 'si_msg_auth_failed' : 'si_msg_username_err'));
        }
        $identification = new Identification($this->modx, $this->hook, $this->config);
        if ($error = $identification->authenticate($username, $secret)) {
            return $this->error($error);
        }
        return true;
    }

    /**
     * @param string $username
     * @param string $login
     * @param bool $hide
     * @return bool
     */
    private function loginByCode(string $username, string $login, bool $hide): bool
    {
        if ($username === '' || !Identification::loginWithoutPass($username, $this->modx, $this->config)) {
            return $this->error($this->modx->lexicon($hide ? 'si_msg_auth_failed' : 'si_msg_login_err'));
        }
        $this->modx->invokeEvent('siOnCodeLogin', ['method' => 'login', 'user' => $this->modx->user, 'recipient' => $login]);
        return true;
    }

    /**
     * @param string $message
     * @param string $field
     * @return bool
     */
    private function error(string $message, string $field = ''): bool
    {
        $this->hook->addError($field ?: $this->config['errorFieldName'], $message);
        return false;
    }
}
