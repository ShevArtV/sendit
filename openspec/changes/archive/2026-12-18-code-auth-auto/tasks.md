## 1. Код

- [x] 1.1 `siCodeIdentification::auto()` и `auto` в списке методов хука — tests/codeauto.php
- [x] 1.2 `siAuthCode::normalizeCode()` в `hash()` для выдачи и сверки — tests/codemask.php
- [x] 1.3 `Identification::parseUserGroups()` в `register()` — tests/usergroups.php

## 2. Проверка

- [x] 2.1 Новые тесты падают на 2.11.1 и проходят на 2.12.0; прежние tests/*.php зелёные
- [x] 2.2 Стенд xorek: auto для существующей и новой почты, код с маской, регресс code_auth / code_register / login

## 3. Релиз

- [x] 3.1 changelog, readme, версия 2.12.0-pl в modxbuilder/sendit/build/config/config.inc.php
- [x] 3.2 Сборка на стенде, сверка состава zip с 2.11.1, PR и мерж в master, тег v2.12.0-pl, pkg-publish, modstore
- [x] 3.3 `openspec archive code-auth-auto --yes` перед мержем
