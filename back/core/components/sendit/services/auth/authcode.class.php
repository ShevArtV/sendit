<?php

include_once dirname(__DIR__) . '/siLogger.class.php';
include_once dirname(__DIR__) . '/sendit.class.php';
include_once dirname(__DIR__) . '/clientip.class.php';
include_once __DIR__ . '/codesender.interface.php';

/**
 * Одноразовые коды входа: выпуск, доставка через siCodeSender проекта, проверка.
 *
 * Код хранится хэшем в si_sessions (class_name siAuthCode) под ключом получателя, а не сессии:
 * лимиты попыток и отправок не обходятся сменой cookie.
 */
class siAuthCode
{
    public const CLASS_NAME = 'siAuthCode';
    /** Отправщики из пакета: подключаются по имени класса, путь указывать не нужно. */
    public const BUILTIN_SENDERS = [
        'siEmailCodeSender' => __DIR__ . '/senders/emailcodesender.class.php',
    ];

    private \modX $modx;
    private array $params;
    private string $error = '';
    /** Достоверный адрес клиента или null, если его нельзя определить (тогда лимит — по получателю). */
    private ?string $clientIp;

    public function __construct(\modX $modx, array $params = [])
    {
        $this->modx = $modx;
        $this->params = array_merge([
            'codeField' => 'phone',
            'codeLength' => 4,
            'codeTtl' => 300,
            'codeResendDelay' => 60,
            'codeAttempts' => 5,
            'codeHourlyLimit' => 5,
            'ipHourlyLimit' => (int)$modx->getOption('si_code_ip_hourly_limit', null, 20),
            'ipAttempts' => (int)$modx->getOption('si_code_ip_attempts', null, 30),
        ], array_filter($params, static function ($value) {
            return $value !== '' && $value !== null;
        }));
        $this->modx->lexicon->load('sendit:default');
        if (!isset($this->modx->packages['sendit'])) {
            $this->modx->addPackage('sendit', $this->modx->getOption('core_path', null, MODX_CORE_PATH) . 'components/sendit/model/');
        }
        $this->clientIp = siClientIp::resolve($modx);
    }

    /**
     * @return string
     */
    public function getError(): string
    {
        return $this->error;
    }

    /**
     * Ключ получателя: телефон сводится к цифрам (российский 8XXXXXXXXXX — к 7XXXXXXXXXX,
     * иначе лимиты обходились бы сменой записи номера), остальное — к нижнему регистру.
     * @param string $recipient
     * @return string
     */
    public static function normalize(string $recipient): string
    {
        $recipient = mb_strtolower(trim($recipient));
        if (!preg_match('/^[\d\s()+\-]+$/', $recipient)) {
            return $recipient;
        }
        $digits = preg_replace('/\D+/', '', $recipient);
        return strlen($digits) === 11 && $digits[0] === '8' ? '7' . substr($digits, 1) : $digits;
    }

    /**
     * Введённый код без пробелов и дефисов: маска 123-456 или 123 456 не сжигает попытку.
     * Только разделители, а не все нецифровые символы: код из siOnBeforeSendCode может быть буквенным.
     * @param string $code
     * @return string
     */
    public static function normalizeCode(string $code): string
    {
        return (string)preg_replace('/[\s\-]+/u', '', $code);
    }

    /**
     * Длина кода с теми же границами, что у generate().
     * @return int
     */
    public function getLength(): int
    {
        return max(4, min(10, (int)$this->params['codeLength']));
    }

    /**
     * Для получателя выпущен код, который ещё можно ввести.
     * @param string $recipient
     * @return bool
     */
    public function hasActive(string $recipient): bool
    {
        $key = self::normalize($recipient);
        $data = $key ? $this->load($key) : [];
        return !empty($data['hash']) && $data['expires'] >= time();
    }

    /**
     * Выпускает код и отдаёт его отправщику проекта.
     *
     * С $deliver = false (неизвестный получатель при si_auth_hide_user) проходят те же проверки и учёт
     * отправок, а сохраняется хэш случайного кода, который никуда не уходит: ответы на запрос и на ввод
     * кода не отличаются от ответов существующему пользователю.
     * @param string $recipient
     * @param bool $deliver
     * @return bool
     */
    public function issue(string $recipient, bool $deliver = true): bool
    {
        if (!$key = self::normalize($recipient)) {
            return $this->fail('si_msg_code_recipient_err');
        }
        $this->removeExpired();
        $data = $this->load($key);
        $now = time();
        if (!empty($data['sentAt']) && $now - $data['sentAt'] < (int)$this->params['codeResendDelay']) {
            return $this->fail('si_msg_code_delay_err', ['seconds' => (int)$this->params['codeResendDelay'] - ($now - $data['sentAt'])]);
        }
        $sends = array_values(array_filter($data['sends'] ?? [], static function ($time) use ($now) {
            return $now - $time < 3600;
        }));
        if (count($sends) >= (int)$this->params['codeHourlyLimit']) {
            return $this->fail('si_msg_code_limit_err');
        }
        // Лимит отправок с одного адреса (если его удаётся достоверно определить) — защита от
        // рассылки кодов на множество получателей с одного клиента.
        if ($this->ipSendLimited($now)) {
            return $this->fail('si_msg_code_limit_err');
        }
        if (!$sender = $this->getSender()) {
            return $this->fail('si_msg_code_sender_err');
        }

        $code = $this->generate((int)$this->params['codeLength']);
        if (!$deliver) {
            $this->store($key, $code, $now, $sends);
            return true;
        }
        if (is_object($this->modx->event)) {
            $this->modx->event->returnedValues = null;
        }
        $this->modx->invokeEvent('siOnBeforeSendCode', [
            'recipient' => $recipient,
            'code' => $code,
            'params' => $this->params,
        ]);
        $returned = is_object($this->modx->event) ? ($this->modx->event->returnedValues ?? []) : [];
        if (!empty($returned['error'])) {
            return $this->fail((string)$returned['error']);
        }
        $code = (string)($returned['code'] ?? $code);

        if (!$sender->send($recipient, $code, $this->params)) {
            (new siLogger($this->modx))->write('Отправщик не доставил код', ['class' => get_class($sender), 'error' => $sender->getError()], 'error', 'auth');
            return $this->fail($sender->getError() ?: 'si_msg_code_send_err');
        }
        $this->store($key, $code, $now, $sends);
        return true;
    }

    /**
     * @param string $key
     * @param string $code
     * @param int $now
     * @param array $sends
     * @return void
     */
    private function store(string $key, string $code, int $now, array $sends): void
    {
        $sends[] = $now;
        $this->save($key, [
            'hash' => $this->hash($key, $code),
            'expires' => $now + (int)$this->params['codeTtl'],
            'attempts' => 0,
            'sentAt' => $now,
            'sends' => $sends,
        ]);
        $this->ipRecordSend($now);
    }

    /**
     * Проверяет код; неверный ввод расходует попытку, после последней код сгорает.
     * @param string $recipient
     * @param string $code
     * @param bool $consume погасить код после успешной проверки
     * @return bool
     */
    public function verify(string $recipient, string $code, bool $consume = false): bool
    {
        $key = self::normalize($recipient);
        if ($key === '') {
            return $this->fail('si_msg_code_expired_err');
        }
        // Слишком много неверных вводов с одного адреса — дальше не проверяем.
        if ($this->ipAttemptsExceeded()) {
            return $this->fail('si_msg_code_expired_err');
        }
        $data = $this->load($key);
        if (empty($data['hash']) || $data['expires'] < time()) {
            return $this->fail('si_msg_code_expired_err');
        }
        // код с маской (123-456, 123 456) сравнивается без разделителей — см. hash()
        if (!hash_equals($data['hash'], $this->hash($key, $code))) {
            $burned = $this->registerFailure($key);
            return $this->fail($burned ? 'si_msg_code_expired_err' : 'si_msg_code_wrong_err');
        }
        if ($consume) {
            $data['hash'] = '';
            $this->save($key, $data);
        }
        return true;
    }

    /**
     * Атомарное списание попытки неверного ввода: счётчик получателя увеличивается под именованным
     * локом (параллельные вводы не затирают инкремент), после последней попытки код гаснет.
     * Параллельно растёт счётчик попыток по адресу.
     * @param string $key
     * @return bool код сгорел
     */
    private function registerFailure(string $key): bool
    {
        $this->ipBumpAttempts();
        return (bool)$this->withLock($this->sessionKey($key), function () use ($key) {
            $data = $this->load($key);
            if (empty($data['hash'])) {
                return true;
            }
            $data['attempts'] = (int)($data['attempts'] ?? 0) + 1;
            $burned = $data['attempts'] >= (int)$this->params['codeAttempts'];
            if ($burned) {
                $data['hash'] = '';
            }
            $this->save($key, $data);
            return $burned;
        });
    }

    /**
     * Лимит отправок кода с одного адреса за час.
     * @param int $now
     * @return bool
     */
    private function ipSendLimited(int $now): bool
    {
        if ($this->clientIp === null) {
            return false;
        }
        $limit = (int)$this->params['ipHourlyLimit'] * siClientIp::limitFactor($this->modx);
        if ($limit <= 0) {
            return false;
        }
        $data = SendIt::getSession($this->modx, $this->ipKey(), self::CLASS_NAME);
        $sends = array_filter($data['sends'] ?? [], static function ($time) use ($now) {
            return $now - $time < 3600;
        });
        return count($sends) >= $limit;
    }

    /**
     * @param int $now
     * @return void
     */
    private function ipRecordSend(int $now): void
    {
        if ($this->clientIp === null) {
            return;
        }
        $data = SendIt::getSession($this->modx, $this->ipKey(), self::CLASS_NAME);
        $sends = array_values(array_filter($data['sends'] ?? [], static function ($time) use ($now) {
            return $now - $time < 3600;
        }));
        $sends[] = $now;
        SendIt::setSession($this->modx, ['sends' => $sends], $this->ipKey(), self::CLASS_NAME);
    }

    /**
     * @return bool
     */
    private function ipAttemptsExceeded(): bool
    {
        if ($this->clientIp === null) {
            return false;
        }
        $limit = (int)$this->params['ipAttempts'] * siClientIp::limitFactor($this->modx);
        if ($limit <= 0) {
            return false;
        }
        $data = SendIt::getSession($this->modx, $this->ipKey(), self::CLASS_NAME);
        return count($this->recentFails($data)) >= $limit;
    }

    /**
     * @return void
     */
    private function ipBumpAttempts(): void
    {
        if ($this->clientIp === null) {
            return;
        }
        $this->withLock($this->ipKey(), function () {
            $data = SendIt::getSession($this->modx, $this->ipKey(), self::CLASS_NAME);
            SendIt::setSession(
                $this->modx,
                ['fails' => array_merge($this->recentFails($data), [time()])],
                $this->ipKey(),
                self::CLASS_NAME
            );
        });
    }

    /**
     * Неверные вводы с адреса за последний час.
     * @param array $data
     * @return int[]
     */
    private function recentFails(array $data): array
    {
        $now = time();
        return array_values(array_filter($data['fails'] ?? [], static function ($time) use ($now) {
            return $now - $time < 3600;
        }));
    }

    /**
     * @return string
     */
    private function ipKey(): string
    {
        return 'ip_' . md5((string)$this->clientIp);
    }

    /**
     * Сериализует read-modify-write именованным локом MySQL (работает на любом движке таблицы,
     * в т.ч. MyISAM si_sessions). Без доступного соединения (юнит-тесты) выполняет колбэк напрямую.
     * @param string $name
     * @param callable $fn
     * @return mixed
     */
    private function withLock(string $name, callable $fn)
    {
        if (!method_exists($this->modx, 'prepare')) {
            return $fn();
        }
        $lock = 'sendit_code_' . md5($name);
        $acquired = false;
        try {
            $stmt = $this->modx->prepare('SELECT GET_LOCK(?, 5)');
            $acquired = $stmt && $stmt->execute([$lock]) && (int)$stmt->fetchColumn() === 1;
        } catch (\Throwable $e) {
            $acquired = false;
        }
        try {
            return $fn();
        } finally {
            if ($acquired) {
                try {
                    $release = $this->modx->prepare('SELECT RELEASE_LOCK(?)');
                    if ($release) {
                        $release->execute([$lock]);
                    }
                } catch (\Throwable $e) {
                    // освобождение не критично: лок снимется при закрытии соединения
                }
            }
        }
    }

    /**
     * @return siCodeSender|null
     */
    private function getSender(): ?siCodeSender
    {
        $class = (string)($this->params['codeSender'] ?? '') ?: (string)$this->modx->getOption('si_code_sender', null, '');
        $path = (string)($this->params['codeSenderPath'] ?? '') ?: (string)$this->modx->getOption('si_code_sender_path', null, '');
        if (!$path && isset(self::BUILTIN_SENDERS[$class])) {
            $path = self::BUILTIN_SENDERS[$class];
        }
        if ($path) {
            $path = str_replace(['{core_path}', '{base_path}'], [MODX_CORE_PATH, MODX_BASE_PATH], $path);
            if (is_file($path)) {
                include_once $path;
            }
        }
        if (!$class || !class_exists($class) || !is_subclass_of($class, 'siCodeSender')) {
            (new siLogger($this->modx))->write('Отправщик кода не найден или не реализует siCodeSender', ['class' => $class, 'path' => $path], 'error', 'auth');
            return null;
        }
        return new $class($this->modx, $this->params);
    }

    /**
     * @param int $length
     * @return string
     */
    private function generate(int $length): string
    {
        $length = max(4, min(10, $length));
        return str_pad((string)random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    /**
     * @param string $key
     * @param string $code
     * @return string
     */
    private function hash(string $key, string $code): string
    {
        // и выданный, и введённый код — без разделителей: маска ввода и код из siOnBeforeSendCode сравниваются одинаково
        return hash_hmac('sha256', $key . '|' . self::normalizeCode($code), (string)$this->modx->site_id);
    }

    /**
     * @param string $key
     * @return array
     */
    private function load(string $key): array
    {
        return SendIt::getSession($this->modx, $this->sessionKey($key), self::CLASS_NAME);
    }

    /**
     * @param string $key
     * @param array $data
     * @return void
     */
    private function save(string $key, array $data): void
    {
        unset($data['session_id']);
        SendIt::setSession($this->modx, $data, $this->sessionKey($key), self::CLASS_NAME);
    }

    /**
     * @param string $key
     * @return string
     */
    private function sessionKey(string $key): string
    {
        return 'code_' . md5($key);
    }

    /**
     * Записи старше часа: дольше не живут ни код, ни счётчик отправок.
     * @return void
     */
    private function removeExpired(): void
    {
        $this->modx->removeCollection('siSession', [
            'class_name' => self::CLASS_NAME,
            'createdon:<' => date('Y-m-d H:i:s', time() - max(3600, (int)$this->params['codeTtl'])),
        ]);
    }

    /**
     * @param string $message ключ лексикона или готовый текст
     * @param array $placeholders
     * @return bool
     */
    private function fail(string $message, array $placeholders = []): bool
    {
        $this->error = $this->modx->lexicon($message, $placeholders);
        return false;
    }
}
