<?php

/** Объект xPDO в памяти. */
class FakeRow
{
    public modX $modx;
    public string $class;
    public array $data;

    public function __construct(modX $modx, string $class, array $data = [])
    {
        $this->modx = $modx;
        $this->class = $class;
        $this->data = $data;
    }

    public function get($key) { return $this->data[$key] ?? null; }
    public function set($key, $value): void { $this->data[$key] = $value; }
    public function fromArray(array $data): void { $this->data = array_merge($this->data, $data); }
    public function getOne(string $alias) { return $this->data[$alias] ?? null; }

    public function save(): bool
    {
        if (!in_array($this, $this->modx->rows, true)) {
            $this->data += ['id' => count($this->modx->rows) + 1];
            $this->modx->rows[] = $this;
        }
        return true;
    }
}

class FakeQuery
{
    public array $where;

    public function __construct(array $where) { $this->where = $where; }
    public function sortby(string $column, string $direction): void {}
}

class FakeUser
{
    public int $id = 7;
    public bool $auth = true;

    public function get(string $key): string { return (string)$this->id; }
    public function isAuthenticated(string $ctx): bool { return $this->auth; }
}

/** Заказ miniShop2: add() проводит значение через плагин пакета, как msOnBeforeAddToOrder на сайте. */
class FakeOrder
{
    public array $data = [];
    public int $adds = 0;
    private modX $modx;

    public function __construct(modX $modx) { $this->modx = $modx; }
    public function get(): array { return $this->data; }

    public function add(string $key, $value): array
    {
        $this->adds++;
        $value = $this->modx->plugin('msOnBeforeAddToOrder', compact('key', 'value'))['value'] ?? $value;
        $this->data[$key] = $value;
        return ['success' => true, 'data' => [$key => $value]];
    }
}

class FakeMiniShop
{
    public array $initialized = [];
    public int $initCount = 0;
    public bool $works = true;
    public FakeOrder $order;

    public function __construct(modX $modx) { $this->order = new FakeOrder($modx); }

    public function initialize(string $ctx, array $properties = []): bool
    {
        $this->initCount++;
        $this->initialized[$ctx] = $this->works;
        return $this->works;
    }
}

class FakeLexicon
{
    public function load(string ...$topics): void {}
}

class modX
{
    public array $options = [];
    /** @var FakeRow[] */
    public array $rows = [];
    public array $packages = [];
    public array $chunks = [];
    public FakeUser $user;
    public FakeRow $context;
    public FakeLexicon $lexicon;
    public stdClass $event;
    public ?FakeMiniShop $ms2;

    public function __construct()
    {
        $this->user = new FakeUser();
        $this->context = new FakeRow($this, 'modContext', ['key' => 'web']);
        $this->lexicon = new FakeLexicon();
        $this->event = new stdClass();
        $this->ms2 = new FakeMiniShop($this);
    }

    public function getOption($key, $options = null, $default = null)
    {
        return (is_array($options) ? $options : [])[$key] ?? $this->options[$key] ?? $default;
    }
    public function getService(string $name) { return $name === 'miniShop2' ? $this->ms2 : null; }
    public function getVersionData(): array { return ['version' => 2]; }
    public function addPackage(string $name, string $path): void { $this->packages[$name] = $path; }
    public function lexicon($key): string { return (string)$key; }
    public function log($level, $message): void {}
    public function invokeEvent(string $name, array $params = []): array { return []; }
    public function newQuery(string $class, array $where): FakeQuery { return new FakeQuery($where); }
    public function newObject(string $class, array $data = []): FakeRow { return new FakeRow($this, $class, $data); }

    public function getObject(string $class, array $where): ?FakeRow
    {
        return $this->getIterator($class, new FakeQuery($where))[0] ?? null;
    }

    public function getIterator(string $class, FakeQuery $query): array
    {
        return array_values(array_filter($this->rows, static function (FakeRow $row) use ($class, $query) {
            return $row->class === $class && !array_diff_assoc($query->where, $row->data);
        }));
    }

    public function getChunk(string $name, array $properties): string
    {
        $this->chunks[] = $properties;
        return $name;
    }

    public function plugin(string $event, array $scriptProperties = []): array
    {
        $modx = $this;
        $this->event->name = $event;
        $this->event->returnedValues = [];
        extract($scriptProperties);
        include MODX_CORE_PATH . 'components/sendit/elements/plugins/plugin.sendit.php';
        return $this->event->returnedValues;
    }

    /** @return string|int */
    public function snippet(array $scriptProperties = [])
    {
        $modx = $this;
        return include MODX_CORE_PATH . 'components/sendit/elements/snippets/snippet.useraddresses.php';
    }
}
