<?php

/**
 * Единый ответ регистрации: форма отвечает одинаково для новой и для уже занятой почты,
 * владельцу занятой почты уходит письмо о том, что учётная запись у него есть.
 */
final class siExistingAccount
{
    private const DEFAULT_TPL = 'siAccountExistsEmail';

    /**
     * Единый ответ возможен, только если регистрация завершается письмом: с активацией по ссылке
     * и автоответчиком FormIt. При мгновенном входе после регистрации ответы неизбежно различаются.
     * @param \modX $modx
     * @param array $config
     * @return bool
     */
    public static function applies(\modX $modx, array $config): bool
    {
        $hooks = array_map('trim', explode(',', (string)($config['hooks'] ?? '')));

        return ($config['method'] ?? '') === 'register'
            && !empty($config['activation'])
            && !empty($config['fiarTpl'])
            && in_array('Identification', $hooks, true)
            && in_array('FormItAutoResponder', $hooks, true)
            && Identification::hideUser($modx, $config);
    }

    /**
     * Почта владельца учётной записи, из-за которой адрес из формы занят.
     * @param \modX $modx
     * @param array $config
     * @param string $email
     * @return string пустая строка — адрес свободен
     */
    public static function ownerEmail(\modX $modx, array $config, string $email): string
    {
        $where = [];
        if (self::emailIsUnique($modx, $config)) {
            $where['Profile.email'] = $email;
        }
        if (($config['usernameField'] ?? '') === 'email') {
            $where[($where ? 'OR:' : '') . 'modUser.username:='] = $email;
        }
        if ($email === '' || !$where) {
            return '';
        }

        $q = $modx->newQuery('modUser');
        $q->innerJoin('modUserProfile', 'Profile');
        $q->select('Profile.email');
        $q->where($where);
        $q->limit(1);

        return $q->prepare() && $q->stmt->execute() ? (string)$q->stmt->fetchColumn() : '';
    }

    /**
     * Письмо автоответчика заменяется письмом владельцу; адрес — из профиля, а не из формы.
     * @param \modX $modx
     * @param object $hook
     * @param array $config
     * @param string $email
     * @return void
     */
    public static function prepareLetter(\modX $modx, object $hook, array $config, string $email): void
    {
        $hook->setValue('email', $email);
        $formitConfig = &$hook->formit->config;
        $formitConfig['fiarToField'] = 'email';
        $formitConfig['fiarTpl'] = ($config['accountExistsTpl'] ?? '') ?: self::DEFAULT_TPL;
        $formitConfig['fiarSubject'] = ($config['accountExistsSubject'] ?? '') ?: $modx->lexicon('si_account_exists_subject');
    }

    /**
     * @param \modX $modx
     * @param array $config
     * @return bool
     */
    private static function emailIsUnique(\modX $modx, array $config): bool
    {
        return !$modx->getOption('allow_multiple_emails', null, true)
            || preg_match('~(?:^|,)\s*email\s*:[^,]*userExists~i', (string)($config['validate'] ?? ''));
    }
}
