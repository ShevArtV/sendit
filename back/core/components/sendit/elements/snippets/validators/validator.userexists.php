<?php

$param = $param?:'email';
$prefixes = [
    'username' => 'modUser.',
    'email' => 'Profile.',
    'phone' => 'Profile.',
    'mobilephone' => 'Profile.',
];
$keyName = $prefixes[$param] . $param;
$q = $modx->newQuery('modUser');
$q->leftJoin('modUserProfile', 'Profile');
$q->select('modUser.id as id');
$q->where([$keyName => $value, 'modUser.id:!=' => $modx->user->get('id')]);
$q->prepare();
$userId = [];
if($q->prepare() && $q->stmt->execute()){
    $userId = $q->stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Дубликат при регистрации блокируем всегда, но в режиме «не раскрывать учётку» сообщение
// нейтральное — оно не подтверждает, что такой пользователь уже есть.
$hide = isset($scriptProperties['authHideUser']) && $scriptProperties['authHideUser'] !== ''
    ? (bool)$scriptProperties['authHideUser']
    : (bool)$modx->getOption('si_auth_hide_user', null, true);

// Регистрация с письмом отвечает одинаково для любой почты: занятый адрес обработает хук Identification.
$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/services/identification.class.php';
require_once $corePath . 'components/sendit/services/existingaccount.class.php';
$uniform = $key === 'email' && $param === 'email' && siExistingAccount::applies($modx, $scriptProperties);

if(!empty($userId) && !$uniform){
    $default = $hide ? 'Проверьте правильность введённых данных.' : 'Пользователь уже существует.';
    $msg = ($scriptProperties[$key.'.vTextUserExists'] ?? '') ?: $default;
    $validator->addError($key, $msg);
}
return true;
