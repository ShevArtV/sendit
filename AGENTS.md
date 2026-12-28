# SendIt (MODX 2) — правила для агентов

Пакет MODX: правка кода — по скиллу `modx-package-release` (версия, changelog, сборка, релиз).
Механика сборки (modxbuilder на dev-стенде xorek, не локально) и история версий — в карточке пакета
`kb-tako-innovations/external-modx/sendit/README.md`. Линия MODX 3 — отдельный репозиторий `ShevArtV/sendit3`.

Тесты и PHPStan — `composer check` (без БД, заглушки modX в самих тестах); новых ошибок PHPStan против прежнего тега быть не должно.
Адреса и форма заказа — PHPUnit (`tests/unit`, поддельный miniShop2 в `Fakes.php`) и `tests/orderfields.mjs`;
`SENDIT_CORE=<каталог core с components/sendit>` прогоняет их на другой версии. Infection 0.35+ нужен PHP 8.3 с pcov из ini:
`infection.phar run --git-diff-lines --git-diff-base=<SHA прежнего тега>` (настройки — `infection.json5`).

## Спецификации: OpenSpec (spec-driven development)

Требования к поведению лежат в `openspec/specs/<capability>/spec.md`, правка поведения
оформляется как change в `openspec/changes/<change-id>/` (`proposal.md`, `tasks.md`,
при нужде `design.md`, дельты `specs/<capability>/spec.md` с ADDED/MODIFIED/REMOVED).
CLI: `openspec` (`npm i -g @fission-ai/openspec`). Скиллы и команды — `openspec-propose`,
`openspec-apply-change`, `openspec-archive-change` (`.claude/`, `.agents/`, `.opencode/`).

### Что делать со спекой по типу задачи

| Тип задачи | Спека |
|---|---|
| фича, смена поведения | полный change: proposal → apply → archive |
| багфикс, возвращающий поведение, уже описанное в спеке | change не нужен; тест на сценарий спеки |
| багфикс, где спека молчит | change с одним требованием/сценарием ADDED или MODIFIED |
| хотфикс | сначала фикс, требование — change сразу после выкладки |
| ресёрч | спеку не трогать |
| опечатки, конфиги, зависимости, сборка | без спеки |

### Как цикл ложится на стадии доски

| Стадия QW | Что делает агент |
|---|---|
| К запуску (план) | создаёт change (`openspec new change <id>` или скилл propose), пишет proposal, дельты со сценариями и tasks; коммитит в ветку задачи; в комментарии-плане — id change и ссылка на ветку. `openspec validate <id> --strict --no-interactive` зелёный |
| План (ревизор) | читает proposal и дельты: сценарии покрывают цель задачи, каждому сценарию соответствует проверка в tasks |
| В работе | реализует по `tasks.md`, отмечает пункты `- [x]`; тест на каждый сценарий дельты; перед мержем — `openspec archive <id> --yes` (дельты вливаются в `openspec/specs/`) и `openspec validate --all --strict --no-interactive` |
| Проверка (ревизор) | `openspec validate --all --strict --no-interactive`; change в `openspec/changes/archive/`, спеки обновлены; каждый сценарий дельты закрыт тестом или доказательством |

Сценарий пишется так, чтобы по нему можно было написать тест: WHEN — конкретное
состояние и действие, THEN — наблюдаемый результат. Расплывчатый сценарий («работает
корректно») — повод вернуть план.
