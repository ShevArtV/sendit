<?php

// Юнит-проверка siUserFinder без БД: вид значения и полей, порядок полей, правило нескольких пользователей.
class modX
{
    private $options;
    public function __construct(array $options = []) { $this->options = $options; }
    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        $value = $this->options[$key] ?? $default;
        return ($skipEmpty && $value === '') ? $default : $value;
    }
}

require_once __DIR__ . '/../back/core/components/sendit/services/auth/userfinder.class.php';

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

check(siUserFinder::detectType('User@Mail.ru') === 'email', 'Значение с @ — email.');
check(siUserFinder::detectType('+7 (999) 000-11-22') === 'phone', 'Номер с маской — телефон.');
check(siUserFinder::detectType('89990001122') === 'phone', 'Номер с 8 — телефон.');
check(siUserFinder::detectType('ivan_petrov') === 'login', 'Строка без @ и не номер — логин.');
check(siUserFinder::detectType('123') === 'login', 'Короткие цифры — логин, а не телефон.');

check(siUserFinder::fieldType('email') === 'email', 'Поле email.');
check(siUserFinder::fieldType('mobilephone') === 'phone' && siUserFinder::fieldType('phone') === 'phone', 'Поля телефонов.');
check(siUserFinder::fieldType('username') === 'login', 'Поле username — логин.');

check(siUserFinder::phoneDigits('8 (999) 000-11-22') === '79990001122', '8 сводится к 7.');
check(siUserFinder::phoneVariants('79990001122') === ['79990001122', '89990001122'], 'Варианты 7 и 8.');
check(siUserFinder::phoneVariants('12345') === ['12345'], 'Не российский номер — без вариантов.');

$modx = new modX();
$typed = new siUserFinder($modx, ['email', 'phone', 'mobilephone', 'username'], 'typed');
check($typed->candidateFields('a@b.ru') === ['email'], 'typed: email ищется только в email.');
check($typed->candidateFields('+79990001122') === ['phone', 'mobilephone'], 'typed: телефон — в полях телефонов по порядку.');
check($typed->candidateFields('ivan') === ['username'], 'typed: логин — в username.');

$all = new siUserFinder($modx, ['username', 'email', 'bad field', 'username'], 'all');
check($all->candidateFields('ivan') === ['username', 'email'], 'all: все поля по порядку, без дублей и мусора.');

$unknown = new siUserFinder($modx, ['email'], 'whatever');
check($unknown->candidateFields('ivan') === [], 'Неизвестный режим поиска = typed.');

check(siUserFinder::pick([], 'first') === '', 'Никого не нашли.');
check(siUserFinder::pick(['ivan'], 'deny') === 'ivan', 'Один пользователь при deny.');
check(siUserFinder::pick(['ivan', 'petr'], 'deny') === '', 'Несколько при deny — никого.');
check(siUserFinder::pick(['ivan', 'petr'], 'first') === 'ivan', 'Несколько при first — первый.');
check(siUserFinder::pick(['ivan', 'petr'], 'garbage') === '', 'Неизвестное правило = deny.');

$fromSetting = siUserFinder::fromConfig(new modX(['si_auth_fields' => 'username,email', 'si_auth_field_match' => 'all']), []);
check($fromSetting->candidateFields('x') === ['username', 'email'], 'Поля и режим из настроек.');
$fromPreset = siUserFinder::fromConfig(new modX(['si_auth_fields' => 'username,email']), ['authFields' => 'phone', 'authFieldMatch' => 'all']);
check($fromPreset->candidateFields('x') === ['phone'], 'Параметр пресета важнее настройки.');
$defaults = siUserFinder::fromConfig(new modX(['si_auth_fields' => '']), []);
check($defaults->candidateFields('+79990001122') === ['phone', 'mobilephone'], 'Пустая настройка — поля по умолчанию.');

echo "OK userfinder\n";
