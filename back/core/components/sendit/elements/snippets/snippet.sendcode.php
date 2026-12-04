<?php
/**
 * Выпуск и отправка одноразового кода входа: 'snippet' => 'siSendCode' в пресете.
 * codeMode: login — только существующему пользователю, register — только новому, пусто — любому.
 *
 * @var \modX $modx
 * @var array $scriptProperties
 */
$SendIt = $scriptProperties['SendIt'] ?? null;
if (!$SendIt instanceof SendIt) {
    return '';
}
$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/services/auth/codeidentification.class.php';
require_once $corePath . 'components/sendit/services/auth/userfinder.class.php';
unset($scriptProperties['SendIt']);
$modx->lexicon->load('sendit:default');

// loginField — вход одной формой: пользователь ищется по нескольким полям (si_auth_fields)
$multi = !empty($scriptProperties['loginField']);
$field = $multi ? $scriptProperties['loginField'] : ($scriptProperties['codeField'] ?? 'phone');
$recipient = trim((string)($_POST[$field] ?? ''));
$mode = $scriptProperties['codeMode'] ?? ($multi ? 'login' : '');
$deliver = true;
if ($recipient && $mode) {
    $username = $multi
        ? siUserFinder::fromConfig($modx, $scriptProperties)->resolve($recipient)
        : siCodeIdentification::findUsername($modx, $field, $recipient);
    if ($mode === 'login' && $username === '') {
        if (!Identification::hideUser($modx, $scriptProperties)) {
            return $SendIt->error('', ['errors' => [$field => $modx->lexicon('si_msg_code_user_nf')]]);
        }
        // ответ как существующему пользователю, код никуда не уходит
        $deliver = false;
    }
    if ($mode === 'register' && $username !== '') {
        return $SendIt->error('', ['errors' => [$field => $modx->lexicon('si_msg_code_user_exists_err')]]);
    }
    $scriptProperties['codeUsername'] = $username;
}

$codes = new siAuthCode($modx, $scriptProperties);
if (!$codes->issue($recipient, $deliver)) {
    return $SendIt->error($codes->getError());
}
return $SendIt->success($scriptProperties['successMessage'] ?? $modx->lexicon('si_msg_code_sent'), ['codeSent' => 1]);
