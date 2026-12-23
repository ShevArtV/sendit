# profile-update Specification

## MODIFIED Requirements

### Requirement: Служебные поля закрыты без updateFields
Служебные поля (`Identification::PROTECTED_FIELDS`: `id`, `internalKey`, `sudo`, `primary_group`,
`class_key`, `hash_class`, `salt`, `cachepwd`, `remote_key`, `remote_data`, `session_stale`, `sessionid`,
`createdon`, `active`, `blocked`, `blockeduntil`, `groups`, `context_key`) SHALL NOT записываться из формы
НИКОГДА — ни без `updateFields`, ни будучи явно перечисленными в нём. Без `updateFields` SHALL писаться
все прочие поля формы, как до 3.2.2.

#### Scenario: Пресет без updateFields
- **WHEN** `updateFields` не задан
- **THEN** записываются все поля формы, кроме служебных (tests/updatefields.php)

#### Scenario: Служебное поле названо явно
- **WHEN** `updateFields=primary_group,fullname` и форма прислала `primary_group` и `fullname`
- **THEN** `fullname` записывается, `primary_group` не записывается (tests/updatefields.php)
