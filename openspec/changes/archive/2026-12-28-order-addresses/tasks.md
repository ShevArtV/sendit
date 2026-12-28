## 1. Код

- [x] 1.1 `si_cabinet_address_fields`, `siOrderFields::addressFields()` — tests/unit/OrderAddressesTest.php
- [x] 1.2 Событие `si:orderfields:fill` — tests/orderfields.mjs
- [x] 1.3 `applyDefault()`, параметр сниппета, `get()` без подстановки — tests/unit/OrderAddressesTest.php
- [x] 1.4 Владелец выбора, отметка «выбран» по полному набору полей — tests/unit/OrderAddressesTest.php

## 2. Проверка

- [x] 2.1 Новые тесты падают на 2.13.5 и проходят на 2.14.0; прежние tests/*.php зелёные
- [x] 2.2 PHPStan без новых ошибок, Infection по изменённым строкам, impact-diff
- [x] 2.3 Сценарии спеки на стенде с настоящим miniShop2

## 3. Релиз

- [x] 3.1 changelog, версия 2.14.0-pl, docs/addresses.md
- [x] 3.2 Сборка и проверка на стенде
