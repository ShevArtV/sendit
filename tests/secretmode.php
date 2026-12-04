<?php

// Юнит-проверка siSecretMode: код или пароль в общем поле.
require_once __DIR__ . '/../back/core/components/sendit/services/auth/secretmode.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

check(siSecretMode::detect('auto', '1234', 4, true) === 'code', 'auto: цифры длины кода при активном коде — код.');
check(siSecretMode::detect('auto', ' 1234 ', 4, true) === 'code', 'auto: пробелы по краям не мешают.');
check(siSecretMode::detect('auto', '1234', 4, false) === 'password', 'auto: код не запрашивали — пароль.');
check(siSecretMode::detect('auto', '12345', 4, true) === 'password', 'auto: другая длина — пароль.');
check(siSecretMode::detect('auto', '12a4', 4, true) === 'password', 'auto: не только цифры — пароль.');
check(siSecretMode::detect('', '1234', 4, true) === 'code', 'Пустой режим = auto.');
check(siSecretMode::detect('code', 'secret', 4, false) === 'code', 'code: всегда код.');
check(siSecretMode::detect('password', '1234', 4, true) === 'password', 'password: всегда пароль.');
check(siSecretMode::detect('both', 'secret', 4, true) === 'both', 'both: при активном коде — сначала код.');
check(siSecretMode::detect('both', '1234', 4, false) === 'password', 'both: без кода — сразу пароль.');

echo "OK secretmode\n";
