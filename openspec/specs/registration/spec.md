# registration Specification

## Purpose
TBD - created by archiving change security-hardening. Update Purpose after archive.

## Requirements

### Requirement: Только разрешённые поля в создание учётной записи
`Identification::register()` SHALL передавать в процессор создания только разрешённые поля профиля
(по умолчанию — все поля формы, кроме служебных; пресет MAY сузить/расширить параметром `registerFields`).
Служебные поля (права, статус, групповое членство, идентификаторы) SHALL NOT приниматься из формы даже
будучи названными в `registerFields`; их задаёт только сервер.

#### Scenario: Форма прислала служебные поля
- **WHEN** форма регистрации прислала `sudo=1`, `active=1`, `groups`, `primary_group`, `class_key`
- **THEN** ни одно из них не уходит в создание учётной записи (tests/security-hardening.php)

#### Scenario: Служебное поле в registerFields
- **WHEN** `registerFields` перечисляет `sudo`
- **THEN** `sudo` всё равно не принимается из формы (tests/security-hardening.php)

### Requirement: Группы только из конфига пресета
Групповое членство SHALL определяться доверенным `usergroups` пресета. Если задан `usergroupsField`,
из формы SHALL приниматься только выбор ИМЕНИ группы из белого списка `allowedUsergroups`; роль и ранг
SHALL браться из конфига пресета, а не из присланной строки. Если `allowedUsergroups` пуст или ни одно
значение формы не прошло список, SHALL назначаться доверенные `usergroups` пресета.

#### Scenario: Выбор запрещённой группы
- **WHEN** `usergroupsField` задан, `allowedUsergroups=Customers`, форма прислала `Administrator`
- **THEN** назначаются доверенные `usergroups` пресета, не `Administrator` (tests/security-hardening.php)

#### Scenario: Роль и ранг из формы игнорируются
- **WHEN** `allowedUsergroups=Customers:2:7`, форма прислала `Customers:99:99`
- **THEN** назначается `Customers` с ролью и рангом из конфига (`2`/`7`) (tests/security-hardening.php)

### Requirement: Служебные ключи extended задаёт только сервер
`extended` из формы SHALL сохранять пользовательские ключи, но SHALL NOT задавать служебные
(`autologin`, `authenticateContexts`, `activate_before`, `activate_pass_before`, `temp_password`,
`reset_token`, `reset_before`, `activate_token`); автовход добавляет только сервер по `autoLogin`.

#### Scenario: Подмена автовхода через extended
- **WHEN** форма прислала `extended` с `autologin`/`authenticateContexts`
- **THEN** эти ключи отбрасываются, пользовательские ключи сохраняются (tests/security-hardening.php)

### Requirement: Пароль не попадает в сохранение формы и письма
`register()` SHALL убирать поля пароля из набора полей формы, чтобы хук сохранения формы, письма и
чанки не получали пароль открытым текстом. Порядок хуков SHALL нормализоваться так, чтобы сохранение
формы и письма шли после хуков аутентификации.

#### Scenario: Порядок хуков в пресете
- **WHEN** пресет перечисляет `FormItSaveForm` раньше `Identification`
- **THEN** фактический порядок — аутентификация раньше сохранения (tests/security-hardening.php)
