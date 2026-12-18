# code-auth Specification

## Purpose
Вход и регистрация по одноразовому коду: хук siCodeIdentification (login, register, auto), выдача и сверка кода siAuthCode, регистрация через Identification.

## Requirements

### Requirement: Вход или регистрация по наличию получателя
Хук siCodeIdentification SHALL принимать `method` из списка `login`, `register`, `auto` и отказывать
при любом другом значении. При `method=auto` хук SHALL вызывать `login()`, если получатель из поля
`codeField` найден среди пользователей, и `register()` в остальных случаях.

#### Scenario: Хук пропускает auto
- **WHEN** хук вызван с `method=auto`
- **THEN** вызывается `siCodeIdentification::auto()` и хук возвращает его результат (tests/codeauto.php)

#### Scenario: Неизвестный метод
- **WHEN** хук вызван с `method=delete` или пустым `method`
- **THEN** хук возвращает false, методы класса не вызываются (tests/codeauto.php)

#### Scenario: Получатель найден
- **WHEN** `auto()` вызван для почты существующего пользователя
- **THEN** выполняется `login()`, `register()` не вызывается (tests/codeauto.php)

#### Scenario: Получатель не найден
- **WHEN** `auto()` вызван для почты, которой нет у пользователей
- **THEN** выполняется `register()` (tests/codeauto.php)

### Requirement: Код сравнивается без разделителей
siAuthCode SHALL сравнивать выданный и введённый код после удаления пробелов и дефисов; прочие
символы кода SHALL сохраняться. Неверный ввод SHALL тратить ровно одну попытку.

#### Scenario: Ввод с маской
- **WHEN** выдан код `123456`, а введено `123-456`, `123 456` или ` 12-34 56 `
- **THEN** `verify()` возвращает true и счётчик попыток не растёт (tests/codemask.php)

#### Scenario: Неверный код с маской
- **WHEN** выдан код `123456`, а введено `123-457`
- **THEN** `verify()` возвращает false и `attempts` увеличивается ровно на 1 (tests/codemask.php)

#### Scenario: Буквенный код
- **WHEN** код из siOnBeforeSendCode — `AB12`, введено `AB-12`
- **THEN** `verify()` возвращает true, а ввод `12` — false (tests/codemask.php)

#### Scenario: Исчерпание попыток
- **WHEN** пять раз подряд введён неверный код
- **THEN** код гаснет и верный ввод после этого не проходит (tests/codemask.php)

### Requirement: Пустые группы при регистрации отбрасываются
`Identification::register()` SHALL отбрасывать пустые элементы списка групп из `usergroups` и из
поля `usergroupsField`; пустой список SHALL регистрировать пользователя без групп.

#### Scenario: Пустой usergroups
- **WHEN** регистрация идёт с `usergroups=''` или без `usergroups`
- **THEN** процессор создания пользователя не получает ни одной группы (tests/usergroups.php)

#### Scenario: Список с пустыми элементами
- **WHEN** `usergroups='Users, ,Buyers,'`
- **THEN** пользователь добавляется в группы `Users` и `Buyers` (tests/usergroups.php)
