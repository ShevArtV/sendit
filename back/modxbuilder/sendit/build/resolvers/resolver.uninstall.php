<?php
/**
 * После обновления MODX считает записи пакета существовавшими до него и при удалении оставляет.
 * Режим «восстановить прежнюю версию» не трогаем. Таблицы с данными сайта этот резолвер не удаляет.
 *
 * @var xPDOTransport $transport
 * @var array $options
 */
if (!$transport->xpdo || $options[xPDOTransport::PACKAGE_ACTION] !== xPDOTransport::ACTION_UNINSTALL) {
    return true;
}
$mode = isset($options[xPDOTransport::PREEXISTING_MODE]) ? (int)$options[xPDOTransport::PREEXISTING_MODE] : 0;
if ($mode === xPDOTransport::RESTORE_PREEXISTING) {
    return true;
}
$events = [];
foreach ($transport->vehicles as $vehicle) {
    if ($vehicle['class'] === 'modEvent') {
        $events[] = $vehicle['native_key'];
    }
}
$records = [
    'modPlugin' => ['name:IN' => ['sendit']],
    'modSnippet' => ['name:IN' => ['ActivateUser', 'Identification', 'Pagination', 'PasswordReset', 'checkPassLength', 'passwordConfirm', 'renderForm', 'requiredIf', 'siCabinetAction', 'siCheckCode', 'siCodeIdentification', 'siLogin', 'siSendCode', 'siUserAddresses', 'siUserOrders', 'userExists', 'userNotExists']],
    'modChunk' => ['name:IN' => ['siAccountExistsEmail', 'siActivateEmail', 'siCodeEmail', 'siDefaultEmail', 'siExampleAddressForm', 'siExampleAuthForm', 'siExampleCodeAuthForm', 'siExampleDargFileForm', 'siExampleFileForm', 'siExampleForgotForm', 'siExampleForm', 'siExampleOrdersList', 'siExampleProfileForm', 'siExampleQuizForm', 'siExampleRegisterForm', 'siPageListItem', 'siPageListWrapper', 'siResetPassEmail', 'siUserAddressTpl', 'siUserOrderProductTpl', 'siUserOrderTpl']],
    'modMenu' => ['namespace' => 'sendit'],
    'modSystemSetting' => ['namespace' => 'sendit'],
    'modContextSetting' => ['namespace' => 'sendit'],
    'modCategory' => ['category' => 'SendIt'],
    'modNamespace' => ['name' => 'sendit'],
];
if ($events) {
    $records['modEvent'] = ['name:IN' => $events];
}
foreach ($records as $class => $where) {
    foreach ($transport->xpdo->getCollection($class, $where) as $record) {
        $record->remove();
    }
}

return true;
