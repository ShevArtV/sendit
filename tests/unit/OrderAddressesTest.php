<?php

use PHPUnit\Framework\TestCase;

/** Сценарии openspec/specs/order-addresses. */
class OrderAddressesTest extends TestCase
{
    private const SID = '0123456789abcdef0123456789abcdef';
    private const HOME = ['city' => 'Москва', 'street' => 'Тверская', 'country_code' => 'RU'];
    private const WORK = ['city' => 'Тверь', 'street' => 'Советская', 'floor' => '3'];

    private modX $modx;

    protected function setUp(): void
    {
        $_POST = $_REQUEST = [];
        $_COOKIE['siSession'] = self::SID;
        $this->modx = new modX();
        $this->modx->options['si_cabinet_address_fields'] = 'country_code, federal,,city,corpus';
        $this->address(1, self::HOME, true);
        $this->address(2, self::WORK, false);
        $this->nextRequest();
    }

    private function address(int $id, array $fields, bool $default, int $user = 7): void
    {
        $this->modx->newObject('siUserAddress', [
            'id' => $id, 'user_id' => $user, 'is_default' => (int)$default, 'name' => "a$id", 'data' => json_encode($fields),
        ])->save();
    }

    private function nextRequest(array $request = []): void
    {
        $cache = new ReflectionProperty(siOrderFields::class, 'fields');
        $cache->setAccessible(true);
        $cache->setValue(null, null);
        $_REQUEST = $request;
    }

    /** @return int[] id адресов с отметкой «выбран» */
    private function render(array $properties = ['applyDefault' => 1]): array
    {
        $this->nextRequest();
        $this->modx->chunks = [];
        $this->modx->snippet($properties);
        return array_column(array_filter($this->modx->chunks, static function ($a) { return $a['selected']; }), 'id');
    }

    /** Правка поля покупателем в форме оформления. */
    private function type(string $key, string $value): void
    {
        $this->nextRequest(['ms2_action' => 'order/add']);
        $this->order()->add($key, $value);
    }

    private function choose(array $fields): void
    {
        $this->nextRequest();
        siOrderFields::apply($this->modx, $this->modx->ms2, $fields);
    }

    private function order(): FakeOrder { return $this->modx->ms2->order; }

    private function filled(): array { return array_filter($this->order()->data, 'strlen'); }

    private function session(): array { return SendIt::getSession($this->modx); }

    public function testEmptyOrderGetsDefaultAddress(): void
    {
        self::assertSame([1], $this->render());
        self::assertEquals(self::HOME, $this->filled());
        self::assertEquals(self::HOME, array_filter($this->session()['cabinetOrderFields'], 'strlen'));
        self::assertArrayNotHasKey('phone', $this->order()->data, 'контактные поля не трогаются');
        self::assertSame('', $this->order()->data['corpus']);
    }

    public function testContactsDoNotMakeOrderFilled(): void
    {
        $this->order()->data = ['receiver' => 'Анна', 'phone' => '+7', 'email' => 'a@example.com', 'delivery' => 1, 'city' => null];
        self::assertSame([1], $this->render());
        self::assertSame('Анна', $this->order()->data['receiver']);
    }

    public function testSecondRenderChangesNothing(): void
    {
        $this->render();
        $before = $this->order()->data;
        $adds = $this->order()->adds;
        self::assertSame([1], $this->render());
        self::assertSame($before, $this->order()->data);
        self::assertSame($adds, $this->order()->adds);
    }

    public function testWithoutApplyDefaultNothingHappens(): void
    {
        foreach ([[], ['applyDefault' => 0], ['applyDefault' => '0']] as $properties) {
            self::assertSame([], $this->render($properties));
        }
        self::assertSame([], $this->order()->data);
        self::assertSame(0, $this->modx->ms2->initCount);
        $this->order()->add('city', 'Омск');
        self::assertSame('Омск', $this->order()->data['city'], 'значение не подменяется основным адресом');
    }

    public function testRestoredOrderIsKept(): void
    {
        $this->render();
        $this->nextRequest();
        $this->modx->plugin('msOnCreateOrder');
        $this->order()->data = [];
        $restored = ['city' => 'Казань', 'street' => 'Баумана', 'building' => '', 'country_code' => ''];
        foreach ($restored as $key => $value) {
            $this->order()->add($key, $value);
        }
        self::assertSame($restored, $this->order()->data);
        self::assertSame([], $this->render());
        self::assertSame($restored, $this->order()->data);
    }

    /** @dataProvider startedOrders */
    public function testStartedAddressIsKept(array $data): void
    {
        $this->order()->data = $data;
        self::assertSame([], $this->render());
        self::assertSame($data, $this->order()->data);
        self::assertArrayNotHasKey('cabinetOrderFields', $this->session());
    }

    public function startedOrders(): array
    {
        return [
            'город выбран до входа' => [['city' => 'Казань']],
            'только страна' => [['country' => 'Беларусь', 'city' => '']],
            'только код страны' => [['country_code' => 'BY', 'city' => '']],
            'поле сайта' => [['corpus' => '0']],
        ];
    }

    public function testExplicitChoiceReplacesProgrammaticValues(): void
    {
        $this->choose(siOrderFields::fillAddress($this->modx, self::WORK));
        $this->nextRequest();
        $this->order()->add('city', 'Омск');
        $this->order()->add('delivery', 2);
        self::assertSame('Тверь', $this->order()->data['city']);
        self::assertSame(2, $this->order()->data['delivery']);
        self::assertSame([2], $this->render());
    }

    public function testManualEditDropsSelection(): void
    {
        $this->render();
        $this->type('street', 'Арбат');
        self::assertArrayNotHasKey('street', $this->session()['cabinetOrderFields']);
        self::assertSame([], $this->render());
        self::assertSame('Арбат', $this->order()->data['street']);
    }

    public function testManualEditOfFieldEmptyInAddressDropsSelection(): void
    {
        $this->render();
        $this->type('floor', '5');
        self::assertSame([], $this->render());
        self::assertSame('5', $this->order()->data['floor']);
    }

    public function testSameValueKeepsSelection(): void
    {
        $this->render();
        $this->type('street', 'Тверская');
        self::assertSame([1], $this->render());
    }

    public function testOnlyChosenOfSimilarAddressesIsSelected(): void
    {
        $this->address(3, self::HOME + ['floor' => '9'], false);
        self::assertSame([1], $this->render());
        $this->choose(siOrderFields::fillAddress($this->modx, self::HOME + ['floor' => '9']));
        self::assertSame([3], $this->render());
    }

    public function testRefusedChoiceIsKeptUntilOrderCreated(): void
    {
        $this->choose([]);
        self::assertSame([], $this->render());
        self::assertSame([], $this->order()->data);
        $this->modx->plugin('msOnCreateOrder');
        self::assertSame([1], $this->render());
    }

    public function testChoiceOfAnotherBuyerIsIgnored(): void
    {
        $this->render();
        $this->order()->data = [];
        $this->modx->user->id = 8;
        $this->address(5, ['city' => 'Пермь'], true, 8);
        $this->nextRequest();
        $this->order()->add('city', 'Омск');
        self::assertSame('Омск', $this->order()->data['city']);
        self::assertSame([], $this->render([]));
        $this->order()->data = [];
        self::assertSame([5], $this->render());
        self::assertSame(['city' => 'Пермь'], $this->filled());
    }

    public function testChoiceSavedBeforeUpdateIsValid(): void
    {
        SendIt::setSession($this->modx, ['cabinetOrderFields' => siOrderFields::fillAddress($this->modx, self::WORK)]);
        self::assertSame([2], $this->render([]));
    }

    public function testNoDefaultAddress(): void
    {
        $this->modx->rows = [];
        $this->address(2, self::WORK, false);
        self::assertSame([], $this->render());
        self::assertSame([], $this->order()->data);
        self::assertArrayNotHasKey('cabinetOrderFields', $this->session());
    }

    public function testApplyDefaultResultAndGuards(): void
    {
        $apply = function (): bool {
            $this->nextRequest();
            return siOrderFields::applyDefault($this->modx, $this->modx->ms2);
        };
        $this->modx->user->auth = false;
        self::assertFalse($apply(), 'гость');
        $this->modx->user->auth = true;
        unset($_COOKIE['siSession']);
        self::assertFalse($apply(), 'нет сессии SendIt');
        $_COOKIE['siSession'] = self::SID;
        $this->modx->options['si_cabinet_actions'] = 'repeat,pay';
        self::assertFalse($apply(), 'действие addresses выключено');
        $this->modx->options['si_cabinet_actions'] = 'addresses';
        $this->order()->data = ['city' => 'Казань'];
        self::assertFalse($apply(), 'адрес уже начат');
        $this->order()->data = [];
        $rows = $this->modx->rows;
        $this->modx->rows = [];
        self::assertFalse($apply(), 'нет основного адреса');
        $this->modx->rows = $rows;
        self::assertSame([], $this->order()->data);
        self::assertTrue($apply());
        self::assertFalse($apply(), 'выбор уже есть');
    }

    public function testMiniShopIsInitializedOnlyOnce(): void
    {
        $this->render();
        self::assertSame(1, $this->modx->ms2->initCount);
        $this->render();
        self::assertSame(1, $this->modx->ms2->initCount);
    }

    public function testWithoutMiniShopListIsShown(): void
    {
        $this->modx->ms2->works = false;
        self::assertSame([], $this->render());
        self::assertCount(2, $this->modx->chunks);
        self::assertSame([], $this->order()->data);
        $this->modx->ms2 = null;
        self::assertSame([], $this->render());
        self::assertCount(2, $this->modx->chunks);
    }

    public function testAddressFieldsFromSetting(): void
    {
        $extra = array_diff(siOrderFields::addressFields($this->modx), siOrderFields::ADDRESS_FIELDS);
        self::assertSame(['country_code', 'federal', 'corpus'], array_values($extra));
        self::assertSame(range(0, 17), array_keys(siOrderFields::addressFields($this->modx)));
        $this->modx->options = [];
        self::assertSame(siOrderFields::ADDRESS_FIELDS, siOrderFields::addressFields($this->modx));
    }

    public function testSavedAddressKeepsSiteFields(): void
    {
        $_POST = ['name' => 'Дача', 'city' => ' Клин ', 'corpus' => '2', 'foo' => 'x', 'federal' => ['x']];
        $this->cabinet(siUserAddresses::class)->save();
        $row = $this->modx->getObject('siUserAddress', ['name' => 'Дача']);
        self::assertSame(['city' => 'Клин', 'corpus' => '2'], json_decode($row->get('data'), true));
    }

    public function testFillAddressClearsSiteFields(): void
    {
        $filled = siOrderFields::fillAddress($this->modx, ['city' => 'Клин']);
        self::assertSame('Клин', $filled['city']);
        self::assertSame(['', '', ''], [$filled['country_code'], $filled['federal'], $filled['corpus']]);
        self::assertSame([], array_intersect(array_keys($filled), siOrderFields::CONTACT_FIELDS));
    }

    public function testAppliedAddressClearsSiteFields(): void
    {
        $this->order()->data = ['corpus' => '4', 'phone' => '+7'];
        $_POST = ['address_id' => 2];
        $cabinet = $this->cabinet(siUserAddresses::class);
        $cabinet->ms2 = $this->modx->ms2;
        $cabinet->apply();
        self::assertEquals(self::WORK + ['phone' => '+7'], $this->filled());
    }

    public function testRepeatedOrderCarriesSiteFields(): void
    {
        $address = $this->modx->newObject('msOrderAddress', ['city' => 'Клин', 'corpus' => '2', 'phone' => '+7']);
        $order = $this->modx->newObject('msOrder', ['delivery' => 3, 'payment' => 0, 'Address' => $address]);
        $method = new ReflectionMethod(siUserOrders::class, 'getOrderFields');
        $method->setAccessible(true);
        $fields = $method->invoke($this->cabinet(siUserOrders::class), $order);
        self::assertEquals(['delivery' => 3, 'city' => 'Клин', 'corpus' => '2', 'phone' => '+7'], array_filter($fields));
        self::assertSame('', $fields['country_code']);
        self::assertArrayNotHasKey('payment', $fields);
        self::assertArrayNotHasKey('email', $fields, 'пустой контакт прошлого заказа не стирает текущий');
    }

    private function cabinet(string $class)
    {
        $sendIt = $this->getMockBuilder(SendIt::class)->disableOriginalConstructor()->getMock();
        return new $class($this->modx, $sendIt);
    }
}
