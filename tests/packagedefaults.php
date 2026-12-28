<?php

// 2.13.1: сборщик не уносит в пакет стендовые значения настроек.
class Setting
{
    public array $d;
    public function __construct(array $d = []) { $this->d = $d; }
    public function toArray(): array { return $this->d; }
    public function fromArray(array $d): void { $this->d = $d; }
}
class Builder
{
    public $modx;
    public function load(): array
    {
        $namespace = 'sendit';
        return require __DIR__ . '/../back/modxbuilder/sendit/build/data/transport.settings.php';
    }
}
$builder = new Builder();
$builder->modx = new class {
    public function getCollection(): array
    {
        return array_map(static fn($k, $v) => new Setting(['key' => $k, 'value' => $v]),
            ['si_cabinet_page_id', 'si_cabinet_checkout_id', 'si_cabinet_address_fields', 'si_code_sender', 'si_code_sender_path', 'si_token_ttl'],
            ['5', '109', 'country_code', 'siStandCodeSender', '/stand.php', '900']);
    }
    public function newObject(): Setting { return new Setting(); }
};
$values = array_map(static fn($s) => $s->d['value'], $builder->load());
if ($values !== ['0', '0', '', '', '', '900']) {
    fwrite(STDERR, 'FAIL: ' . json_encode($values) . "\n");
    exit(1);
}
echo "OK packagedefaults\n";
