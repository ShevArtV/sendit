<?php

$time_start = microtime(true);
define('MODX_API_MODE', true);
require_once dirname(__FILE__, 4) . '/index.php';
require_once MODX_CORE_PATH . 'components/sendit/services/sendit.class.php';
require_once MODX_CORE_PATH . 'components/sendit/services/sitokenttl.class.php';

$modx->getService('error', 'error.modError');
$modx->setLogLevel(modX::LOG_LEVEL_ERROR);

$headers = array_change_key_case(getallheaders());
$token = $headers['x-sitoken'] ?? '';
$cookie = $_COOKIE['SendIt'] ? json_decode($_COOKIE['SendIt'], 1) : [];

$preset = $headers['x-sipreset'] ?? '';
$formName = $headers['x-siform'] ?? '';
$action = $headers['x-siaction'] ?? '';

$res = [
    'success' => false,
    'msg' => '',
    'data' => []
];

$session = SendIt::getSession($modx);
$modx->lexicon->load('sendit:default');

// Отказ по токену: лёгкий ответ без тяжёлой инициализации SendIt (фронт смотрит data.tokenError).
$tokenError = static function () use ($modx) {
    return json_encode([
        'success' => false,
        'message' => $modx->lexicon('si_msg_token_err'),
        'data' => ['tokenError' => true],
    ]);
};

// Свежий токен без загрузки страницы: JS зовёт перед истечением текущего и после отказа по токену
if ($action === 'token') {
    $data = SiTokenTtl::refresh($modx);
    die($data ? json_encode(['success' => true, 'message' => '', 'data' => $data]) : $tokenError());
}

// Токен проверяем ДО создания SendIt: санитизация, события и attachFiles не запускаются без токена.
if (!SiTokenTtl::isValid($modx, $session, (string)$token)) {
    die($tokenError());
}

$sendit = new SendIt($modx, (string)$preset, (string)$formName);

switch ($action) {
    case 'validate_files':
        $filesData = isset($_POST['filesData']) ? json_decode($_POST['filesData'], JSON_UNESCAPED_UNICODE) : [];
        $fileList = !empty($_POST['fileList']) ? explode(',', $_POST['fileList']) : [];
        $res = $sendit->validateFiles($filesData, count($fileList));
        break;

    case 'uploadChunk':
        $content = file_get_contents('php://input');
        $res = $sendit->uploadChunk($content, $headers);
        break;

    case 'send':
        $res = $sendit->process();
        break;

    case 'removeFile':
        // путь не склеиваем с базой: SendIt сам резолвит его внутри каталога загрузок сессии
        $path = (string)($_POST['path'] ?? '');
        $nomsg = (bool)($_POST['nomsg'] ?? false);
        $res = $sendit->removeFile($path, $nomsg);
        break;
}

if (is_array($res)) {
    $res = json_encode($res);
} else {
    $res = json_encode(['result' => $res]);
}
$time_end = microtime(true);
$duration = sprintf('TOTAL TIME %f sec.', $time_end - $time_start);
//$modx->log(1, print_r($duration, 1));
die($res);
