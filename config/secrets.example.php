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

    // Text messages for sign-up codes, using Bluepeak SMS
    // (sms.bluepeacktechnologies.com):
    //   1. Create an account; the API key (bp_live_...) is on the dashboard.
    //   2. Top up by MTN MoMo or Airtel Money (K0.70 per message beyond the
    //      plan) and wait until the top-up shows as confirmed.
    // Check it with:  php bin/send-test-sms.php 0971234567
    // Africa's Talking or Twilio work too: see the 'sms' settings in config.php.
    'sms' => [
        'driver'  => 'bluepeak',
        'api_key' => 'bp_live_your_key',
    ],
];
