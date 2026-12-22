## Why

QW tako 2612-240 (ЛК Ayris Silk, профиль покупателя): сайту нужен список полей, которые форма
профиля вправе менять (почта — только для чтения). Правка чужого профиля требует права `save_user`.

## What Changes

- Параметр пресета `updateFields` — белый список полей; без него служебные поля не пишутся.
- **BREAKING**: чужой `uid` — только сессия mgr с правом `save_user`, иначе ошибка.
- Без входа — ошибка `si_msg_not_authenticated` вместо молчаливого успеха.
- `siOnUserUpdate` получает только записанные поля.
- Версия 2.13.0-pl, changelog.

Не входит: линия MODX 3 (`sendit3`), установка на сайты. Пакетные пресеты `dataedit` и `editpass`
без `updateFields`: список полей у каждого сайта свой, иначе поля сайта молча перестали бы сохраняться.

## Capabilities

### New Capabilities
- `profile-update`: правка профиля хуком Identification.

### Modified Capabilities

## Impact

`services/identification.class.php`, `lexicon/ru/default.inc.php`, `tests/updatefields.php`.
