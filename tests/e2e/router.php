<?php
// Router for PHP's built-in server, used only by tests/e2e/offline.mjs so the
// test can switch the server off and on (a real network outage).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(getcwd() . $path)) { return false; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
require getcwd() . '/index.php';
