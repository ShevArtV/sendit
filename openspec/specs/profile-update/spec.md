# profile-update Specification

## Purpose
Правка профиля покупателя хуком Identification (`method=update`, пакетный пресет `dataedit`): какие поля формы
попадают в modUser/modUserProfile, чей профиль правится и что отвечает форма без входа.

## Requirements

### Requirement: Пишутся только поля из updateFields
Пресет MAY задавать `updateFields` — список полей через запятую. Если он задан, `Identification::update()`
SHALL записывать в modUser/modUserProfile только эти поля; остальные значения формы (в том числе `email`,
`username`, `sudo`, `active`, `extended`) SHALL игнорироваться.

#### Scenario: Подмена почты и прав
- **WHEN** форма с `updateFields=fullname,phone` прислала ещё `email`, `username`, `sudo=1`, `active=0`
- **THEN** меняются только `fullname` и `phone` (tests/updatefields.php)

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

### Requirement: Чужой профиль — только менеджер
Чужой `uid` SHALL приниматься, только если у текущего пользователя есть сессия контекста `mgr` и право
`save_user` в нём. Иначе `update()` SHALL вернуть ошибку `si_msg_uid_denied` и ничего не записать.
Собственный `uid` допустим. `uid` SHALL NOT попадать ни в запись, ни в `siOnUserUpdate`.
Несуществующий `uid` у менеджера — ошибка `si_msg_user_not_found`.

#### Scenario: Правка чужого профиля без прав менеджера
- **WHEN** вошедший покупатель без сессии mgr прислал `uid` другого пользователя
- **THEN** ошибка, не меняется ни чужой профиль, ни его собственный (tests/updatefields.php)

#### Scenario: Сотрудник без права save_user
- **WHEN** пользователь с сессией mgr, но без `save_user`, прислал чужой `uid` и `password`
- **THEN** ошибка, пароль чужого пользователя не меняется (tests/updatefields.php)

#### Scenario: Менеджер правит по uid
- **WHEN** пользователь с сессией mgr и правом `save_user` прислал `uid`
- **THEN** правится профиль пользователя `uid` (tests/updatefields.php)

### Requirement: Без входа — ошибка
Если текущий пользователь не авторизован в контексте формы, `update()` SHALL вернуть false и добавить
ошибку `si_msg_not_authenticated` в поле `errorFieldName`; ничего не записывается.

#### Scenario: Запрос без сессии
- **WHEN** форма отправлена без входа
- **THEN** хук возвращает false с ошибкой «Войдите в личный кабинет.», профиль не меняется (tests/updatefields.php)
