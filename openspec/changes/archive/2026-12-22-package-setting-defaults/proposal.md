## Why

Поручение Тимлида от 22.12.2026 (QW tako): в сборку 2.13.0 попало стендовое `si_cabinet_page_id=5`, по
умолчанию должно быть 0. Убедиться, что обновление не перетирает заданные на сайте `si_cabinet_page_id` и
`si_cabinet_actions`, и что другие стендовые значения в сборку не попали.

## What Changes

- Сборщик подставляет умолчания пакета для настроек, занятых на стенде, а не берёт их значения из его БД.
- Версия 2.13.1-pl, changelog.

Не входит: сброс значения 5 на сайтах, где его поставила прошлая установка, — отличить его от заданного
владельцем нельзя.

## Capabilities

### New Capabilities
- `package-defaults`: значения системных настроек в transport-пакете.

### Modified Capabilities

## Impact

`back/modxbuilder/sendit/build/data/transport.settings.php`, `tests/packagedefaults.php`.
