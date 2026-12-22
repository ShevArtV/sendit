## 1. Код

- [x] 1.1 `updateFields`, `allowedValues()`, служебные поля — tests/updatefields.php
- [x] 1.2 `uid` только при mgr + `save_user`, ошибка без входа — tests/updatefields.php

## 2. Проверка

- [x] 2.1 Новый тест падает на 2.12.0 и проходит на 2.13.0; прежние tests/*.php зелёные
- [x] 2.2 Проверка на стенде: dataedit, editpass, чужой uid

## 3. Релиз

- [x] 3.1 changelog, версия 2.13.0-pl
- [x] 3.2 Сборка на стенде, сверка состава zip, PR, тег v2.13.0-pl, pkg-publish, modstore
