<?php
/**
 * BizFlow, application configuration.
 *
 * Defaults match a standard XAMPP install (MySQL on 127.0.0.1:3306, user "root",
 * empty password). Override any value with an environment variable of the same
 * name, or by editing this file, so the same code runs locally and on the
 * school server.
 */

declare(strict_types=1);

/** Small helper: read an environment variable with a fallback. */
if (!function_exists('env')) {
    function env(string $key, ?string $default = null): ?string
    {
        $val = getenv($key);
        if ($val === false || $val === '') {
            return $default;
        }
        return $val;
    }
}

$config = [
    // ----- Application -----
    'app' => [
        'name'  => 'BizFlow',
        'env'   => env('APP_ENV', 'development'),      // development | production
        // Show detailed errors? APP_DEBUG=true/false decides; when it is not set,
        // details are shown only on this computer (localhost) and hidden on any
        // real server, so visitors never see file paths or database errors.
        'debug' => env('APP_DEBUG') !== null
            ? env('APP_DEBUG') === 'true'
            : (PHP_SAPI === 'cli' || in_array(
                strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]),
                ['localhost', '127.0.0.1', '[::1]'],
                true
            )),
        // Timezone used for created_at timestamps etc.
        'timezone' => env('APP_TZ', 'Africa/Lusaka'),
    ],

    // ----- Database (MySQL / MariaDB via PDO) -----
    'db' => [
        'host'    => env('DB_HOST', '127.0.0.1'),
        'port'    => env('DB_PORT', '3306'),
        'name'    => env('DB_NAME', 'bizflow'),
        'user'    => env('DB_USER', 'root'),
        'pass'    => env('DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],
    // The admin panel uses a separate database identity with access only to
    // account-management views and approved stored procedures.
    'admin_db' => [
        'host'    => env('DB_ADMIN_HOST', env('DB_HOST', '127.0.0.1')),
        'port'    => env('DB_ADMIN_PORT', env('DB_PORT', '3306')),
        'name'    => env('DB_ADMIN_NAME', env('DB_NAME', 'bizflow')),
        'user'    => env('DB_ADMIN_USER', ''),
        'pass'    => env('DB_ADMIN_PASS', ''),
        'charset' => 'utf8mb4',
    ],

    // ----- Sessions / security -----
    'security' => [
        // Cookie name for the login session.
        'session_name' => 'bizflow_session',
        // Set true only when serving over HTTPS.
        'cookie_secure' => env('COOKIE_SECURE', 'false') === 'true',
    ],

    // ----- Email (password-reset codes) -----
    // "smtp" sends through any standard mail server (for example a Gmail
    // account with an app password, or the school's own mail server).
    // "log" writes emails to storage/mail.log instead; it only works on this
    // computer (localhost), for development. Put real values in
    // config/secrets.php or in environment variables, never in this file.
    'mail' => [
        'driver'       => env('MAIL_DRIVER', 'log'),          // smtp | log
        'host'         => env('MAIL_HOST', ''),               // e.g. smtp.gmail.com
        'port'         => (int) env('MAIL_PORT', '587'),      // 587 with tls, 465 with ssl
        'encryption'   => env('MAIL_ENCRYPTION', 'tls'),      // tls (STARTTLS) | ssl | none (local tests only)
        'username'     => env('MAIL_USERNAME', ''),
        'password'     => env('MAIL_PASSWORD', ''),
        'from_address' => env('MAIL_FROM_ADDRESS', ''),       // usually the same as username
        'from_name'    => env('MAIL_FROM_NAME', 'BizFlow'),
        'timeout'      => (int) env('MAIL_TIMEOUT', '15'),    // seconds
        // Check the mail server's certificate. Leave true on a real server.
        'verify_peer'  => env('MAIL_VERIFY_PEER', 'true') === 'true',
        'log_file'     => dirname(__DIR__) . '/storage/mail.log',
    ],

    // ----- Text messages (sign-up codes by SMS) -----
    // "bluepeak" (Bluepeak SMS, Zambia), "africastalking" (Africa's Talking)
    // or "twilio" send real messages. "log" writes them to storage/sms.log
    // instead; it only works on this computer (localhost), for development.
    // Put real values in config/secrets.php or environment variables.
    'sms' => [
        'driver'      => env('SMS_DRIVER', 'log'),            // bluepeak | africastalking | twilio | log
        'api_key'     => env('SMS_API_KEY', ''),              // Bluepeak key (bp_live_...) or Africa's Talking API key
        'base_url'    => env('SMS_BASE_URL', 'https://sms.bluepeacktechnologies.com'), // Bluepeak only
        'username'    => env('SMS_USERNAME', ''),             // Africa's Talking app username ("sandbox" for tests)
        'account_sid' => env('SMS_ACCOUNT_SID', ''),          // Twilio account SID
        'auth_token'  => env('SMS_AUTH_TOKEN', ''),           // Twilio auth token
        'from'        => env('SMS_FROM', ''),                 // sender ID or number (Twilio: required)
        'timeout'     => (int) env('SMS_TIMEOUT', '30'),      // seconds
        'log_file'    => dirname(__DIR__) . '/storage/sms.log',
    ],
];

// Settings for this server only (passwords, mail account), kept out of the
// code: copy config/secrets.example.php to config/secrets.php and fill it in.
// config/ is blocked from the web and secrets.php is not committed.
$__defaults = $config;
if (is_file(__DIR__ . '/secrets.php')) {
    $secrets = require __DIR__ . '/secrets.php';
    if (is_array($secrets)) {
        $config = array_replace_recursive($config, $secrets);
    }
}

// ----- Test database (automated tests only) -----
// The end-to-end tests never touch real traders' data. They use a separate
// database, bizflow_test, and reach it only from this computer:
//   - in XAMPP at http://localhost/bizflow-test (a second link to this folder),
//   - or on PHP's built-in test server / test scripts started with BIZFLOW_TEST=1.
// Nothing else can switch the database, and the name is fixed.
// Tests also never use the real mail account or SMS key from secrets.php:
// emails and texts go to storage/mail.log and storage/sms.log, unless the
// test itself sets MAIL_* or SMS_* (for example its own local mail server).
$__script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$__local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$__testRun = getenv('BIZFLOW_TEST') === '1' && in_array(PHP_SAPI, ['cli', 'cli-server'], true);
if ($__testRun || ($__local && str_starts_with($__script, '/bizflow-test/'))) {
    $config['db']['name'] = 'bizflow_test';
    $config['admin_db']['name'] = 'bizflow_test';
    $config['mail'] = $__defaults['mail'];
    $config['sms'] = $__defaults['sms'];
}
if ($__testRun) {
    $config['admin_db']['host'] = $config['db']['host'];
    $config['admin_db']['port'] = $config['db']['port'];
    $testAdminUser = getenv('DB_ADMIN_USER');
    $testAdminPass = getenv('DB_ADMIN_PASS');
    if ($testAdminUser !== false) {
        $config['admin_db']['user'] = $testAdminUser;
        $config['admin_db']['pass'] = $testAdminPass !== false
            ? $testAdminPass
            : $config['db']['pass'];
    }
}
unset($__script, $__local, $__testRun, $__defaults, $testAdminUser, $testAdminPass);

return $config;
