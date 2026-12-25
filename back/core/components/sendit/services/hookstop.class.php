<?php

/**
 * Хук, который вернул не true и не назвал ошибку.
 *
 * FormIt в этом случае прерывает цепочку: письмо и сохранение, стоящие после хука, не выполняются,
 * а в плейсхолдер ошибки попадает пустая строка — по ответу формы этого не видно.
 */
class SiHookStop
{
    /**
     * @param array<string, mixed> $placeholders плейсхолдеры MODX после запуска FormIt
     * @param string $prefix начало имени плейсхолдера ошибки, например «fi.error.»
     * @param array<int, string> $hooks хуки в порядке выполнения
     * @return array{hook: string, skipped: array<int, string>}|null
     */
    public static function find(array $placeholders, string $prefix, array $hooks): ?array
    {
        foreach (array_values($hooks) as $i => $hook) {
            if (!array_key_exists($prefix . $hook, $placeholders)) {
                continue;
            }
            if (trim(strip_tags((string)$placeholders[$prefix . $hook])) === '') {
                return ['hook' => $hook, 'skipped' => array_slice(array_values($hooks), $i + 1)];
            }
        }

        return null;
    }

    /**
     * @param array{hook: string, skipped: array<int, string>} $stop
     */
    public static function message(array $stop, string $form, string $preset): string
    {
        $text = '[SendIt] Форма «' . $form . '», пресет «' . $preset . '»: хук ' . $stop['hook']
            . ' не вернул true и не сообщил об ошибке.';
        if ($stop['skipped']) {
            $text .= ' Не выполнены хуки после него: ' . implode(', ', $stop['skipped']) . '.';
        }

        return $text . ' Если хук отработал успешно, завершите его строкой return true; если нет —'
            . ' вызовите $hook->addError(\'поле\', \'текст\') и верните false.';
    }
}
