# package-defaults Specification

## Purpose
Значения системных настроек в transport-пакете: что получает сайт при новой установке и что остаётся при обновлении.

## Requirements

### Requirement: Стендовые значения не попадают в пакет
Сборщик SHALL класть в пакет `si_cabinet_page_id=0`, `si_cabinet_checkout_id=0`, пустые `si_code_sender` и
`si_code_sender_path` независимо от значений этих настроек в БД стенда.

#### Scenario: На стенде задана своя страница кабинета
- **WHEN** на стенде `si_cabinet_page_id=5`, `si_code_sender=siStandCodeSender`
- **THEN** в пакете `si_cabinet_page_id=0`, `si_code_sender` пуст, остальные настройки без изменений (tests/packagedefaults.php)

### Requirement: Обновление не меняет настройки сайта
Обновление пакета SHALL NOT менять значения существующих системных настроек, включая пустые и `0`.

#### Scenario: Сайт задал свои значения
- **WHEN** на сайте с 2.13.0 заданы `si_cabinet_page_id=77` и `si_cabinet_actions=tocart,repeat` (или `0` и пусто) и ставится 2.13.1
- **THEN** значения всех настроек SendIt прежние (установка на стенде: сверка таблицы настроек до и после)

### Requirement: Обновление не меняет плагин сайта
Обновление SHALL NOT менять выключенность плагина `sendit` и приоритеты его событий. Источник кода плагина SHALL
указывать на файл пакета.

#### Scenario: Свои приоритеты и выключенный плагин
- **WHEN** на сайте `OnMODXInit=7`, плагин выключен и ставится новая версия
- **THEN** приоритет 7, плагин выключен (tests/plugin-update.php; установка на стенде: сверка `site_plugin_events`)
