<?php
/**
 * Удаление пакета убирает его записи, а обновление и режим «восстановить» — нет. Резолвер на подставном сайте.
 *   php tests/uninstall.php
 */
class xPDOTransport
{
    const PACKAGE_ACTION = 'package_action';
    const PREEXISTING_MODE = 'preexisting_mode';
    const PRESERVE_PREEXISTING = 0;
    const RESTORE_PREEXISTING = 2;
    const ACTION_UPGRADE = 1;
    const ACTION_UNINSTALL = 2;
    public $xpdo;
    public $vehicles = [['class' => 'modEvent', 'native_key' => 'onTestEvent'], ['class' => 'modNamespace', 'native_key' => 'sendit']];
}

class Site
{
    public $asked = [];
    public $removed = 0;
    public function getCollection($class, array $where) { $this->asked[$class] = $where; return [$this]; }
    public function remove() { $this->removed++; return true; }
}

function run(array $options, $vehicles = null)
{
    $transport = new xPDOTransport();
    $transport->xpdo = new Site();
    $transport->vehicles = $vehicles ?? $transport->vehicles;
    include __DIR__ . '/../back/modxbuilder/sendit/build/resolvers/resolver.uninstall.php';
    return $transport->xpdo;
}

function check($name, $ok)
{
    global $failed;
    echo $ok ? 'PASS ' : 'FAIL ', $name, "\n";
    $failed = $failed || !$ok;
}

$failed = false;
$un = [xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UNINSTALL];
$site = run($un);
check('удаление убирает все записи пакета', $site->removed === count($site->asked) && $site->asked === [
    'modPlugin' => ['name:IN' => ['sendit']],
    'modSnippet' => ['name:IN' => ['ActivateUser', 'Identification', 'Pagination', 'PasswordReset', 'checkPassLength', 'passwordConfirm', 'renderForm', 'requiredIf', 'siCabinetAction', 'siCheckCode', 'siCodeIdentification', 'siLogin', 'siSendCode', 'siUserAddresses', 'siUserOrders', 'userExists', 'userNotExists']],
    'modChunk' => ['name:IN' => ['siAccountExistsEmail', 'siActivateEmail', 'siCodeEmail', 'siDefaultEmail', 'siExampleAddressForm', 'siExampleAuthForm', 'siExampleCodeAuthForm', 'siExampleDargFileForm', 'siExampleFileForm', 'siExampleForgotForm', 'siExampleForm', 'siExampleOrdersList', 'siExampleProfileForm', 'siExampleQuizForm', 'siExampleRegisterForm', 'siPageListItem', 'siPageListWrapper', 'siResetPassEmail', 'siUserAddressTpl', 'siUserOrderProductTpl', 'siUserOrderTpl']],
    'modMenu' => ['namespace' => 'sendit'],
    'modSystemSetting' => ['namespace' => 'sendit'],
    'modContextSetting' => ['namespace' => 'sendit'],
    'modCategory' => ['category' => 'SendIt'],
    'modNamespace' => ['name' => 'sendit'],
    'modEvent' => ['name:IN' => ['onTestEvent']],
]);
check('без событий в пакете события сайта не ищутся', !isset(run($un, [])->asked['modEvent']));
check('обновление записи не трогает', run([xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE])->removed === 0);
check('режим «восстановить» записи не трогает', run($un + [xPDOTransport::PREEXISTING_MODE => xPDOTransport::RESTORE_PREEXISTING])->removed === 0);
exit($failed ? 1 : 0);
