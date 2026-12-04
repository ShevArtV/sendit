<?php

include_once dirname(__DIR__) . '/codesender.interface.php';
include_once dirname(__DIR__, 2) . '/siLogger.class.php';

/**
 * Одноразовый код письмом через штатную почту MODX (modPHPMailer).
 *
 * Подключение: si_code_sender = siEmailCodeSender (или параметр пресета codeSender), путь не нужен.
 * Ввели email — письмо уходит на него; ввели телефон или логин — на email найденного пользователя
 * (username приходит в параметре codeUsername от siSendCode).
 * Тема — параметр codeEmailSubject или настройка si_code_email_subject, чанк — codeEmailTpl или
 * si_code_email_tpl (по умолчанию siCodeEmail). В чанке: {$code}, {$ttl} (минуты), {$recipient}, {$site_name}.
 */
class siEmailCodeSender implements siCodeSender
{
    private \modX $modx;
    private array $params;
    private string $error = '';

    public function __construct(\modX $modx, array $params = [])
    {
        $this->modx = $modx;
        $this->params = $params;
        $this->modx->lexicon->load('sendit:default');
    }

    /**
     * @param string $recipient
     * @param string $code
     * @param array $params
     * @return bool
     */
    public function send(string $recipient, string $code, array $params): bool
    {
        $params = array_merge($this->params, $params);
        $email = $this->resolveEmail($recipient, (string)($params['codeUsername'] ?? ''));
        if ($email === '') {
            return $this->fail('Нет email для отправки кода', ['recipient' => $recipient]);
        }

        $siteName = (string)$this->modx->getOption('site_name');
        $data = [
            'code' => $code,
            'ttl' => (int)ceil((int)($params['codeTtl'] ?? 300) / 60),
            'recipient' => $recipient,
            'site_name' => $siteName,
        ];
        $tpl = $this->option($params, 'codeEmailTpl', 'si_code_email_tpl') ?: 'siCodeEmail';
        $parser = $this->modx->getService('pdoTools') ?: $this->modx;
        $body = (string)$parser->getChunk($tpl, $data);
        if (trim($body) === '') {
            return $this->fail('Пустое письмо с кодом: чанк не найден', ['tpl' => $tpl]);
        }
        $subject = $this->option($params, 'codeEmailSubject', 'si_code_email_subject');
        $subject = $subject !== ''
            ? str_replace('{site_name}', $siteName, $subject)
            : $this->modx->lexicon('si_code_email_subject', ['site_name' => $siteName]);

        /** @var \modPHPMailer $mail */
        $mail = $this->modx->getService('mail', 'mail.modPHPMailer');
        if (!$mail) {
            return $this->fail('Почтовый сервис MODX недоступен');
        }
        $mail->set(\modMail::MAIL_BODY, $body);
        $mail->set(\modMail::MAIL_FROM, $this->modx->getOption('emailsender'));
        $mail->set(\modMail::MAIL_FROM_NAME, $siteName);
        $mail->set(\modMail::MAIL_SUBJECT, $subject);
        $mail->address('to', $email);
        $mail->setHTML(true);
        $sent = $mail->send();
        $error = $sent ? '' : (string)($mail->mailer->ErrorInfo ?? '');
        $mail->reset();
        if (!$sent) {
            return $this->fail('Письмо с кодом не отправлено', ['error' => $error]);
        }
        return true;
    }

    /**
     * @return string
     */
    public function getError(): string
    {
        return $this->error;
    }

    /**
     * @param string $recipient
     * @param string $username
     * @return string
     */
    private function resolveEmail(string $recipient, string $username): string
    {
        $recipient = trim($recipient);
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return $recipient;
        }
        if ($username === '' || !$user = $this->modx->getObject('modUser', ['username' => $username])) {
            return '';
        }
        $profile = $user->getOne('Profile');
        $email = $profile ? trim((string)$profile->get('email')) : '';
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * @param array $params
     * @param string $param
     * @param string $setting
     * @return string
     */
    private function option(array $params, string $param, string $setting): string
    {
        $value = trim((string)($params[$param] ?? ''));
        return $value !== '' ? $value : trim((string)$this->modx->getOption($setting, null, ''));
    }

    /**
     * @param string $log
     * @param array $data
     * @return bool
     */
    private function fail(string $log, array $data = []): bool
    {
        (new siLogger($this->modx))->write($log, $data, 'error', 'auth');
        $this->error = $this->modx->lexicon('si_msg_code_send_err');
        return false;
    }
}
