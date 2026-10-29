<?php
/**
 * Server-only settings. Copy this file to config/secrets.php on the server
 * and fill in the real values. secrets.php is never committed (see
 * .gitignore) and config/ is blocked from the web. Anything set here replaces
 * the default in config/config.php.
 *
 * Email for password-reset codes, using a free Gmail account:
 *   1. Turn on 2-Step Verification for the Google account.
 *   2. Create an app password: Google Account > Security > App passwords.
 *   3. Put the account and the 16-letter app password below.
 * Any other standard mail server works the same way (host, port, login).
 *
 * Check it with:  php bin/send-test-email.php you@example.com
 */

return [
    // 'app' => ['debug' => false],

    // 'db' => ['user' => 'bizflow', 'pass' => 'database-password'],

    'mail' => [
        'driver'       => 'smtp',
        'host'         => 'smtp.gmail.com',
        'port'         => 587,
        'encryption'   => 'tls',
        'username'     => 'your-account@gmail.com',
        'password'     => 'the-16-letter-app-password',
        'from_address' => 'your-account@gmail.com',
        'from_name'    => 'BizFlow',
    ],
];
