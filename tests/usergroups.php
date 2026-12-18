<?php

// Пункт 3 (2.12.0): Identification::register() отбрасывает пустые группы — пустой usergroups не даёт группу ''.
function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

class modX
{
    public $user;
    public array $processed = [];
    public function getVersionData(): array { return ['version' => 2]; }
    public function getOption($key, $options = null, $default = null) { return $default; }
    public function getObject($class, $id) { return (object)['id' => $id]; }
    public function runProcessor(string $name, array $values)
    {
        $this->processed = $values;
        return new class {
            public array $response = ['object' => ['id' => 7]];
            public function getFieldErrors(): array { return []; }
        };
    }
}
class Hook
{
    public array $values;
    public function __construct(array $values) { $this->values = $values; }
    public function getValues(): array { return $this->values; }
    public function setValue($key, $value): void {}
    public function addError($key, $message): void {}
}

require_once __DIR__ . '/../back/core/components/sendit/services/identification.class.php';

$groups = static function (array $config, array $values = []) {
    $modx = new modX();
    $values += ['username' => 'new@example.com', 'email' => 'new@example.com', 'password' => 'secret12345'];
    $ok = (new Identification($modx, new Hook($values), $config + ['autoLogin' => false]))->register();
    check($ok, 'Регистрация проходит.');
    return array_column($modx->processed['groups'] ?? [], 'usergroup');
};

check($groups(['usergroups' => '']) === [], 'Пустой usergroups — без групп.');
check($groups([]) === [], 'usergroups не задан — без групп.');
check($groups(['usergroups' => 'Users, ,Buyers,']) === ['Users', 'Buyers'], 'Пустые элементы списка отбрасываются.');
check($groups(['usergroups' => 'Users:1:0']) === ['Users'], 'Группа с ролью и рангом — как раньше.');
check($groups(['usergroupsField' => 'user_groups'], ['user_groups' => '']) === [], 'Пустое поле групп из формы — без групп.');

echo "OK usergroups\n";
