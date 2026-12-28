<?php
/**
 * Сохранённые адреса текущего покупателя: список в кабинете и выбор на странице оформления.
 * applyDefault=1 — подставить адрес по умолчанию в пустой заказ; ставить только на странице оформления
 * и вызывать до msOrder: он читает поля заказа в начале своей работы.
 *
 * @var \modX $modx
 * @var array $scriptProperties
 */
$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
require_once $corePath . 'components/sendit/services/sendit.class.php';
require_once $corePath . 'components/sendit/services/minishop/addresses.class.php';

$tpl = $modx->getOption('tpl', $scriptProperties, 'siUserAddressTpl');
$tplEmpty = $modx->getOption('tplEmpty', $scriptProperties, '');
$tplWrapper = $modx->getOption('tplWrapper', $scriptProperties, '');
$outputSeparator = $modx->getOption('outputSeparator', $scriptProperties, "\n");

if (!in_array('addresses', siCabinet::getEnabledActions($modx), true)
    || !$modx->user->isAuthenticated($modx->context->get('key'))) {
    return '';
}

if ($modx->getOption('applyDefault', $scriptProperties, 0)) {
    $ms2 = $modx->getService('miniShop2');
    // initialize повторно не вызывается: свой обработчик заказа мог бы потерять уже поднятый заказ
    if ($ms2 && empty($ms2->initialized[$modx->context->get('key')])) {
        $ms2 = siCabinet::loadMiniShop($modx);
    }
    if ($ms2) {
        siOrderFields::applyDefault($modx, $ms2);
    }
}

$parser = $modx->getService('pdoTools') ?: $modx;
$selected = siOrderFields::get($modx);
$items = [];
foreach (siUserAddresses::getList($modx, (int)$modx->user->get('id')) as $address) {
    // поле, исправленное покупателем, из выбора удалено — даже если в самом адресе оно пустое
    $address['selected'] = !array_diff_assoc(siOrderFields::fillAddress($modx, $address['fields']), $selected);
    $items[] = $parser->getChunk($tpl, array_merge($scriptProperties, $address));
}
if (!$items) {
    return $tplEmpty ? $parser->getChunk($tplEmpty, $scriptProperties) : '';
}
$output = implode($outputSeparator, $items);
return $tplWrapper ? $parser->getChunk($tplWrapper, array_merge($scriptProperties, ['output' => $output])) : $output;
