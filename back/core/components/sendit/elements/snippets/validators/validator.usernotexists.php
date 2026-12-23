<?php

$param = $param ?: 'email';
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
$q->where([$keyName => $value]);
$userId = [];
if ($q->prepare() && $q->stmt->execute()) {
    $userId = $q->stmt->fetchAll(PDO::FETCH_COLUMN);
}

// В режиме «не раскрывать учётку» отсутствие пользователя не сообщаем: иначе forgot/подобные
// формы позволяют перечислять зарегистрированные адреса. Единый ответ даёт сам хук (forgot).
$hide = isset($scriptProperties['authHideUser']) && $scriptProperties['authHideUser'] !== ''
    ? (bool)$scriptProperties['authHideUser']
    : (bool)$modx->getOption('si_auth_hide_user', null, true);

if (empty($userId) && !$hide) {
    $msg = ($scriptProperties[$key . '.vTextUserNotExists'] ?? '') ?: 'Пользователь с такими данными не найден.';
    $validator->addError($key, $msg);
}
return true;
