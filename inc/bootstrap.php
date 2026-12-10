<?php
// Loaded by every page: sets paths, opens the database, loads helpers.
error_reporting(E_ALL);
ini_set('display_errors', '0');          // errors go to the server error log, not the browser

define('ROOT', dirname(__DIR__));
define('DATA_DIR', ROOT . '/data');
define('UPLOAD_DIR', ROOT . '/uploads');

// BASE_URL = folder the site lives in ('' when it is at the domain root)
$__doc  = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$__root = realpath(ROOT);
$__base = '';
if ($__doc && $__root && strpos($__root, $__doc) === 0) {
    $__base = str_replace('\\', '/', substr($__root, strlen($__doc)));
}
define('BASE_URL', rtrim($__base, '/'));

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/image.php';
require __DIR__ . '/layout.php';
