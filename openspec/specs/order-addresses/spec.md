# order-addresses Specification

## Purpose
Сохранённые адреса покупателя в заказе miniShop2: подстановка основного адреса, поля сайта, заполнение формы оформления.

## Requirements

### Requirement: Поля адреса дополняются настройкой
`siOrderFields::addressFields()` SHALL возвращать `ADDRESS_FIELDS` и ключи системной настройки
`si_cabinet_address_fields` (через запятую, по умолчанию пусто). Этот набор SHALL определять, какие поля
сохраняет адрес, какие очищаются при выборе адреса или повторе заказа и пуст ли адрес в заказе.

#### Scenario: Сохранение адреса с полем сайта
- **WHEN** в настройке есть `corpus`, а форма адреса прислала `corpus` и неизвестное поле `foo`
- **THEN** в адрес сохраняется `corpus`, `foo` отбрасывается (tests/unit/OrderAddressesTest.php)

#### Scenario: Выбор адреса без поля сайта
- **WHEN** в заказе заполнен `corpus`, а в выбранном адресе его нет
- **THEN** `corpus` в заказе очищается, контактные поля не меняются (tests/unit/OrderAddressesTest.php)

### Requirement: Заполнение формы можно отменить
Перед заполнением формы заказа пакет SHALL отправить на `document` отменяемое событие
`si:orderfields:fill` с `detail: {fields, form}`. При `defaultPrevented` форма SHALL NOT заполняться.

#### Scenario: Сайт отменил событие
- **WHEN** обработчик вызвал `preventDefault()`
- **THEN** значения полей не меняются, `change` не отправляется (tests/orderfields.mjs)

#### Scenario: Обработчика нет
- **WHEN** событие никто не отменил
- **THEN** форма заполняется, по изменённым полям уходит `change` (tests/orderfields.mjs)

### Requirement: Основной адрес подставляется явно и только в пустой заказ
`siOrderFields::get()` SHALL возвращать только выбор из сессии. Сниппет `siUserAddresses` с
`&applyDefault=1` (по умолчанию 0) SHALL до расчёта `selected` вызвать `siOrderFields::applyDefault()`.
Метод SHALL подставить основной адрес, только если выбора в сессии нет (ключа нет или `null`) и в заказе
пусты все поля `addressFields()`, кроме контактных. Подставленный адрес SHALL сохраняться как обычный выбор.

#### Scenario: Первый вход на оформление
- **WHEN** выбора нет, адрес в заказе пуст, `applyDefault=1`
- **THEN** основной адрес записан в заказ и сессию, он отмечен выбранным (tests/unit/OrderAddressesTest.php)

#### Scenario: Перезагрузка страницы
- **WHEN** сниппет выполнен повторно
- **THEN** адрес отмечен выбранным, значения заказа не меняются (tests/unit/OrderAddressesTest.php)

#### Scenario: Параметр не задан
- **WHEN** `applyDefault` не задан или равен 0
- **THEN** в заказ ничего не подставляется, в том числе при `order->add()` (tests/unit/OrderAddressesTest.php)

#### Scenario: Восстановление заказа после неудачной оплаты
- **WHEN** после `msOnCreateOrder` код сайта вернул поля через `order->add()`, часть — пустыми
- **THEN** значения не подменяются, основной адрес не подставляется (tests/unit/OrderAddressesTest.php)

#### Scenario: Адрес начат до входа
- **WHEN** в заказе есть только город, только `country` или только `country_code`
- **THEN** основной адрес не подставляется (tests/unit/OrderAddressesTest.php)

#### Scenario: Отказ от выбора
- **WHEN** в сессии пустой массив («Новый адрес») и заказ пуст
- **THEN** адрес не подставляется до следующего созданного заказа (tests/unit/OrderAddressesTest.php)

### Requirement: Сервис miniShop2 не инициализируется повторно
Сниппет SHALL инициализировать miniShop2, только если он ещё не поднят в текущем контексте. Обработчик
`msOnBeforeAddToOrder` SHALL NOT инициализировать его.

#### Scenario: Заказ уже поднят
- **WHEN** miniShop2 инициализирован до вызова сниппета
- **THEN** `initialize()` не вызывается (tests/unit/OrderAddressesTest.php)

### Requirement: Явный выбор держится до заказа или правки
Пока выбор есть в сессии, значение `order->add()` без `ms2_action` SHALL заменяться значением выбора.
Значение из формы (`ms2_action`), отличное от выбора, SHALL снимать поле с выбора. Адрес SHALL быть отмечен
выбранным, только если все его поля, включая пустые, совпадают с выбором.

#### Scenario: Код сайта пишет другое значение
- **WHEN** адрес выбран, затем до `msOnCreateOrder` выполнен `order->add()` без `ms2_action`
- **THEN** в заказ попадает значение выбранного адреса (tests/unit/OrderAddressesTest.php)

#### Scenario: Ручная правка
- **WHEN** покупатель изменил в форме поле выбранного адреса, в том числе пустое в этом адресе
- **THEN** правка остаётся в заказе, адрес не отмечен (tests/unit/OrderAddressesTest.php)

### Requirement: Выбор принадлежит покупателю
Выбор SHALL храниться с id покупателя. Выбор другого покупателя в той же сессии браузера SHALL считаться
отсутствующим. Выбор без id, сделанный до 2.14.0, SHALL действовать.

#### Scenario: Вход другого покупателя
- **WHEN** один покупатель выбрал адрес и вышел, в том же браузере вошёл другой
- **THEN** чужой адрес в заказ не попадает (tests/unit/OrderAddressesTest.php)
