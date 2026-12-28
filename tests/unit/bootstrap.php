<?php

// SENDIT_CORE — ядро другой версии пакета: проверить, что тест на ней падает.
define('MODX_CORE_PATH', rtrim(getenv('SENDIT_CORE') ?: dirname(__DIR__, 2) . '/back/core', '/') . '/');
define('MODX_BASE_PATH', sys_get_temp_dir() . '/');
define('MODX_ASSETS_PATH', sys_get_temp_dir() . '/assets/');

require_once __DIR__ . '/Fakes.php';
require_once MODX_CORE_PATH . 'components/sendit/services/sendit.class.php';
require_once MODX_CORE_PATH . 'components/sendit/services/minishop/addresses.class.php';
require_once MODX_CORE_PATH . 'components/sendit/services/minishop/orders.class.php';
