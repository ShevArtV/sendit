## Why

Основание — слово оператора 18.12.2026 «запускай в инфре доработку» и задача QW tako 2612-241
«ЛК Ayris Silk: вход и регистрация по одноразовому коду из письма»: сайт собран на пресетах
`sendit.code_send` и `sendit.code_auth` с `method => 'auto'` и ждёт SendIt 2.12.0-pl.

Требования автора задачи и оператора (дословно по смыслу):

- «Если в пакете чего-то нет, доработка в пакет, а не в код сайта».
- Хук `siCodeIdentification` принимает только `['login','register']`. Нужен метод `auto`: если почта
  найдена — `login()`, иначе — `register()`; `'auto'` — в список допустимых.
- Перед сверкой код нормализовать: убрать пробелы и дефисы, чтобы ввод с маской `123-456` совпадал
  с отправленным и не сжигал попытку.
- При пустом `usergroups` explode даёт `['']`, и регистрация ломается. Пустые значения отбрасывать.
- Тесты на каждый пункт: на 2.11.1 падают, на новой версии проходят; прежние сценарии не ломаются.

## What Changes

- `siCodeIdentification::auto()` и `method=auto` в хуке `hook.codeidentification.php`.
- `siAuthCode`: выданный и введённый код хэшируются без пробелов и дефисов (`normalizeCode()`).
- `Identification::register()`: группы разбираются `parseUserGroups()` без пустых элементов.
- Версия 2.12.0-pl, changelog, readme.

Не входит: перенос в линию MODX 3 (`sendit3`); установка пакета на сайты (stage AS обновляет
исполнитель 2612-241); прод.

## Capabilities

### New Capabilities
- `code-auth`: вход и регистрация по одноразовому коду (хук siCodeIdentification, siAuthCode).

### Modified Capabilities

## Impact

`services/auth/codeidentification.class.php`, `services/auth/authcode.class.php`,
`services/identification.class.php`, `elements/snippets/hooks/hook.codeidentification.php`.
Обратная совместимость: `login`/`register` без изменений; код без разделителей сверяется как раньше.
