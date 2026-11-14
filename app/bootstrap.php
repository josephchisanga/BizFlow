<?php
/**
 * Application bootstrap.
 * Loaded by the front controller before any routing. Sets up configuration,
 * autoloading, error handling, sessions and the base URL used for links.
 */

declare(strict_types=1);

define('BASE_DIR', dirname(__DIR__));

// ---- Configuration ----
$GLOBALS['config'] = require BASE_DIR . '/config/config.php';
$appCfg = $GLOBALS['config']['app'];

date_default_timezone_set($appCfg['timezone'] ?? 'UTC');

// ---- Error handling ----
if ($appCfg['debug']) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

// ---- Compress pages (HTML/JSON) for slow mobile data ----
// Cuts each page to roughly a quarter of its size. Skipped when PHP compression
// is already switched on, or for the CLI scripts in bin/.
if (PHP_SAPI !== 'cli' && extension_loaded('zlib') && !ini_get('zlib.output_compression')
    && !headers_sent()) {
    ini_set('zlib.output_compression', '1');
}

// ---- PSR-4-ish autoloader for the App\ namespace ----
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = BASE_DIR . '/app/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_DIR . '/app/helpers.php';

// ---- Odd input ----
// Addresses and forms carry plain text values. A list sent instead (e.g.
// ?from[]=x) becomes an empty value, so it can never crash a page. Only the
// import rows, the imported statement's balances, the posting days and the
// kinds of data ticked on an admin security incident are
// real lists.
$_GET = array_map(static fn ($v) => is_array($v) ? '' : $v, $_GET);
foreach ($_POST as $k => $v) {
    if (is_array($v) && !in_array($k, ['rows', 'statement', 'days', 'data'], true)) {
        $_POST[$k] = '';
    }
}

// ---- Security headers (sent by PHP too, in case the server has no mod_headers) ----
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    // Scripts, styles, pictures and data load only from BizFlow itself.
    // 'unsafe-inline' is needed for the small scripts inside some pages;
    // 'wasm-unsafe-eval' and blob: let the screenshot reader (Tesseract) run.
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' blob:; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self' data: blob:; "
        . "worker-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    // .htaccess sends these when Apache has mod_headers; otherwise PHP does.
    if (!function_exists('apache_get_modules') || !in_array('mod_headers', apache_get_modules(), true)) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
    }
}

// ---- Base URL / path detection (works in any subfolder, e.g. /bizflow) ----
// Directory of the front controller relative to the web root, e.g. "/bizflow".
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$scriptDir = rtrim($scriptDir, '/');
define('BASE_PATH', $scriptDir === '' ? '' : $scriptDir);

// ---- Sessions ----
/** Sign out automatically after this long without using BizFlow (a phone left behind). */
const IDLE_SIGN_OUT_SECONDS = 2 * 60 * 60;
$sec = $GLOBALS['config']['security'];
// Mark the sign-in cookie "secure" (sent over HTTPS only) whenever this request
// arrived over HTTPS, or when COOKIE_SECURE=true forces it.
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
ini_set('session.use_strict_mode', '1'); // never accept a session id the server did not create
// Keep sessions on the server at least as long as the idle limit.
ini_set('session.gc_maxlifetime', (string) IDLE_SIGN_OUT_SECONDS);
session_name($sec['session_name']);
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => BASE_PATH === '' ? '/' : BASE_PATH,
    'httponly' => true,
    'secure'   => (bool) $sec['cookie_secure'] || $isHttps,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
// Signed in but not used for 2 hours: sign out. (Entries waiting in the
// offline queue stay on the phone; it asks the trader to sign in to send them.)
if (isset($_SESSION['user_id']) || isset($_SESSION['admin_id'])) {
    if (time() - (int) ($_SESSION['last_seen'] ?? time()) > IDLE_SIGN_OUT_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_flash']['error'] = 'You were signed out because BizFlow was not used for 2 hours. Please sign in again.';
    } else {
        $_SESSION['last_seen'] = time();
    }
}
