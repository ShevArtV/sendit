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

if(!empty($userId)){
    $default = $hide ? 'Проверьте правильность введённых данных.' : 'Пользователь уже существует.';
    $msg = ($scriptProperties[$key.'.vTextUserExists'] ?? '') ?: $default;
    $validator->addError($key, $msg);
}
return true;
