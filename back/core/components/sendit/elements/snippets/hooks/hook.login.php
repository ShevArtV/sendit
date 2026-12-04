<?php
/**
 * Хук FormIt siLogin: вход одной формой — логин (email, телефон, username) и код или пароль в одном поле.
 *
 * @var \modX $modx
 * @var fiHooks $hook
 * @var array $scriptProperties
 */
$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/services/auth/login.class.php';

return (new siLogin($modx, $hook, $scriptProperties))->login();
