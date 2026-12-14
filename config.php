<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Bani Database Configuration
|--------------------------------------------------------------------------
| Keep this file in GitHub with safe placeholder values.
| Put your real cPanel database credentials in config.local.php on the server.
*/

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

defined('BANI_DB_HOST') || define('BANI_DB_HOST', 'localhost');
defined('BANI_DB_PORT') || define('BANI_DB_PORT', '3306');
defined('BANI_DB_NAME') || define('BANI_DB_NAME', '');
defined('BANI_DB_USER') || define('BANI_DB_USER', '');
defined('BANI_DB_PASS') || define('BANI_DB_PASS', '');
defined('BANI_API_BASE') || define('BANI_API_BASE', '');
defined('BANI_API_SYNC_SHIPMENTS') || define('BANI_API_SYNC_SHIPMENTS', false);

/* Direct carrier tracking credentials: keep the real values in config.local.php only. */
defined('BANI_DHL_API_KEY') || define('BANI_DHL_API_KEY', '');
defined('BANI_FEDEX_CLIENT_ID') || define('BANI_FEDEX_CLIENT_ID', '');
defined('BANI_FEDEX_CLIENT_SECRET') || define('BANI_FEDEX_CLIENT_SECRET', '');
defined('BANI_UPS_CLIENT_ID') || define('BANI_UPS_CLIENT_ID', '');
defined('BANI_UPS_CLIENT_SECRET') || define('BANI_UPS_CLIENT_SECRET', '');
defined('BANI_ARAMEX_USERNAME') || define('BANI_ARAMEX_USERNAME', '');
defined('BANI_ARAMEX_PASSWORD') || define('BANI_ARAMEX_PASSWORD', '');
defined('BANI_ARAMEX_ACCOUNT_NUMBER') || define('BANI_ARAMEX_ACCOUNT_NUMBER', '');
defined('BANI_ARAMEX_ACCOUNT_PIN') || define('BANI_ARAMEX_ACCOUNT_PIN', '');
defined('BANI_ARAMEX_ACCOUNT_ENTITY') || define('BANI_ARAMEX_ACCOUNT_ENTITY', '');
defined('BANI_ARAMEX_ACCOUNT_COUNTRY') || define('BANI_ARAMEX_ACCOUNT_COUNTRY', '');
