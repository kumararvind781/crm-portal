<?php

if (PHP_SAPI !== 'cli') {
    session_start();
}

/* Base URL */
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

if (in_array($host, ['localhost', '127.0.0.1', '192.168.1.60'])) {

    define('BASE_URL', '/crm-portal/');

    // Local Database
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'crm_portal');
    define('DB_USER', 'root');
    define('DB_PASS', '');

} else {

    define('BASE_URL', '/');

    // Live Database
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'Unire_crm_portal');
    define('DB_USER', 'Unire_crm_portal');
    define('DB_PASS', '%~t6@$kDQtLfuS=S');

}

define('APP_NAME', 'CRM Portal');


