## Why

QW tako 2612-242 (ЛК Ayris Silk, адреса доставки). Основной адрес подставлялся в заказ неявно, при любой
записи поля без действия покупателя, и затирал адрес, восстановленный после неудачной оплаты, и город,
выбранный до входа. У сайта есть свои поля адреса, которых пакет не знает, а город сайт ставит через
подсказку: `change` по этому полю он считает ручным вводом.

## What Changes

- Системная настройка `si_cabinet_address_fields` — дополнительные поля адреса.
- Отменяемое событие `si:orderfields:fill` перед заполнением формы заказа.
- **BREAKING**: основной адрес подставляется, только если вызван `siUserAddresses` с `&applyDefault=1`,
  и только в пустой заказ.
- Выбор адреса привязан к покупателю; отметка «выбран» снимается и при правке поля, пустого в адресе.
- Тесты на PHPUnit, Infection на `services/minishop`.
- Версия 2.14.0-pl, changelog, `docs/addresses.md`.

Не входит: линия MODX 3 (`sendit3`), установка на сайты.

## Capabilities

### New Capabilities
- `order-addresses`: сохранённые адреса и заполнение формы заказа.

### Modified Capabilities

## Impact

`services/minishop/{orderfields,addresses,orders}.class.php`, сниппет `siUserAddresses`,
`js/web/modules/orderfields.js`, настройки и лексикон, `tests/unit`, `tests/orderfields.mjs`.
