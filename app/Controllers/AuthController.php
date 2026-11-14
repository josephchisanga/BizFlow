<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\LoginThrottle;
use App\Mailer;
use App\Sms;
use App\Validator;
use App\Models\User;

/**
 * Handles registration, login and logout.
 */
final class AuthController
{
    /* --------------------------- Registration --------------------------- */
    /*
     * Sign-up has three steps, and the account is only made at the end:
     *   1. /register          name and password (twice), then "Next".
     *   2. /register/contact  email and phone number, and which one gets the code.
     *   3. /register/verify   the 4-digit code sent there.
     * Until then everything is kept in the session (the password only as a
     * hash). The code works for 10 minutes and stops after 5 wrong tries; a new
     * one can be sent once a minute, at most 5 times per sign-up.
     */
    public const SIGNUP_MINUTES = 30;
    public const CODE_MINUTES = 10;
    public const MAX_TRIES = 5;
    public const RESEND_SECONDS = 60;
    public const MAX_SENDS = 5;

    /** GET /register, step 1. */
    public function showRegister(): void
    {
        require_guest();
        clear_old();
        view('auth/register', [
            'title'  => 'Create account, BizFlow',
            'errors' => [],
            'fullName' => (string) ($this->signup()['name'] ?? ''),
            'terms'  => !empty($this->signup()['terms_at']),
        ]);
    }

    /** POST /register, check the name and password, then go to step 2. */
    public function register(): void
    {
        require_guest();
        require_csrf('register');

        $v = new Validator($_POST);
        $v->required('name', 'Full name')->max('name', 120, 'Full name');
        // The business name is added later on the Profile page.
        $v->required('password', 'Password')->min('password', 8, 'Password')->max('password', 200, 'Password');
        $v->required('password_confirm', 'Confirm password');
        if (!isset($v->errors()['password_confirm']) && (string) ($_POST['password_confirm'] ?? '') !== (string) ($_POST['password'] ?? '')) {
            $v->addError('password_confirm', 'The two passwords do not match. Please type the same password in both boxes.');
        }
        // No account without agreeing to the Terms and Conditions.
        $agreed = (string) ($_POST['terms'] ?? '') === '1';
        if (!$agreed) {
            $v->addError('terms', 'Please tick the box to agree to the Terms and Conditions before you continue.');
        }

        if ($v->fails()) {
            set_old($_POST);
            view('auth/register', [
                'title'  => 'Create account, BizFlow',
                'errors' => $v->errors(),
                'fullName' => old('name'),
                'terms'  => $agreed,
            ], 422);
            return;
        }

        clear_old();
        // Keep the email, phone and choice if the trader came back to change the name.
        $_SESSION['signup'] = array_merge($this->signup() ?? [], [
            'name'    => trim($v->value('name')),
            'hash'    => password_hash((string) $_POST['password'], PASSWORD_DEFAULT),
            'started' => time(),
            'terms_at' => time(),
        ]);
        unset($_SESSION['signup']['code_hash']);
        redirect('register/contact');
    }

    /** GET /register/contact, step 2. */
    public function showContact(): void
    {
        require_guest();
        $s = $this->signupOrRestart();
        $this->contactView($s, []);
    }

    /** POST /register/contact, check the email and phone, and send the code the chosen way. */
    public function sendSignupCode(): void
    {
        require_guest();
        require_csrf('register/contact');
        $s = $this->signupOrRestart();

        $v = new Validator($_POST);
        $v->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        $v->required('phone', 'Phone number');
        $phone = Sms::normalise((string) ($_POST['phone'] ?? ''));
        if (!isset($v->errors()['phone']) && $phone === null) {
            $v->addError('phone', 'Enter a mobile number, for example 0971234567. Numbers outside Zambia start with + and the country code.');
        }
        $method = (string) ($_POST['method'] ?? '');
        $available = $this->channels();
        if (!in_array($method, ['email', 'phone'], true)) {
            $v->addError('method', 'Choose where we should send your code.');
        } elseif (!$available[$method]) {
            $v->addError('method', $method === 'email'
                ? 'Sending codes by email is not available right now. Please choose SMS.'
                : 'Sending codes by SMS is not available right now. Please choose email.');
        }
        if (!isset($v->errors()['email']) && User::emailExists($v->value('email'))) {
            $v->addError('email', 'An account with this email already exists.');
        }
        // One account per number, so a password-reset text reaches the right account.
        if (!isset($v->errors()['phone']) && User::phoneTaken($phone)) {
            $v->addError('phone', 'An account with this phone number already exists.');
        }

        $s['email'] = strtolower(trim($v->value('email')));
        $s['phone_typed'] = trim((string) ($_POST['phone'] ?? ''));
        $s['method'] = $method;
        if ($v->fails()) {
            $_SESSION['signup'] = $s;
            $this->contactView($s, $v->errors(), 422);
            return;
        }
        $s['phone'] = $phone;
        $_SESSION['signup'] = $s;

        $error = $this->sendCode();
        if ($error !== null) {
            $this->contactView($_SESSION['signup'], ['_general' => $error], 422);
            return;
        }
        redirect('register/verify');
    }

    /** GET /register/verify, step 3. */
    public function showVerify(): void
    {
        require_guest();
        $s = $this->signupOrRestart();
        if (empty($s['code_hash'])) {
            redirect('register/contact');
        }
        $this->verifyView($s, []);
    }

    /** POST /register/resend, a new code to the same place. */
    public function resendSignupCode(): void
    {
        require_guest();
        require_csrf('register/verify');
        $s = $this->signupOrRestart();
        if (empty($s['code_hash'])) {
            redirect('register/contact');
        }
        $error = $this->sendCode();
        flash($error === null ? 'success' : 'error', $error ?? 'We have sent you a new code.');
        redirect('register/verify');
    }

    /** POST /register/verify, check the code and make the account. */
    public function verifySignup(): void
    {
        require_guest();
        require_csrf('register/verify');
        $s = $this->signupOrRestart();
        if (empty($s['code_hash'])) {
            redirect('register/contact');
        }
        if (empty($s['terms_at'])) {
            unset($_SESSION['signup']);
            flash('error', 'Please agree to the Terms and Conditions to create your account.');
            redirect('register');
        }

        $code = preg_replace('/\s+/', '', (string) ($_POST['code'] ?? ''));
        if (!preg_match('/^\d{4}$/', $code)) {
            $this->verifyView($s, ['code' => 'Enter the 4-digit code we sent you.'], 422);
            return;
        }
        if ((int) $s['code_until'] < time() || (int) $s['tries'] >= self::MAX_TRIES) {
            $this->verifyView($s, ['code' => 'This code has expired. Ask for a new code.'], 422);
            return;
        }
        if (!password_verify($code, $s['code_hash'])) {
            $left = self::MAX_TRIES - (++$_SESSION['signup']['tries']);
            $this->verifyView($_SESSION['signup'], ['code' => $left > 0
                ? 'That code is not right. You have ' . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.'
                : 'Too many wrong codes. This code no longer works. Ask for a new code.'], 422);
            return;
        }

        // Someone may have used the email or number while this code was on its way.
        $taken = User::emailExists($s['email']) ? 'email' : (User::phoneTaken($s['phone']) ? 'phone number' : null);
        if ($taken !== null) {
            unset($_SESSION['signup']['code_hash']);
            $_SESSION['signup']['method'] = '';
            flash('error', "An account with this {$taken} already exists. Sign in, or use a different {$taken}.");
            redirect('register/contact');
        }

        $userId = User::createVerified($s['name'], $s['email'], $s['phone'], $s['hash'], $s['method'], (int) $s['terms_at']);
        unset($_SESSION['signup']);
        $user = User::findById($userId);
        Auth::login($user);
        // Go straight to recording the first transaction.
        flash('success', 'Welcome to BizFlow, ' . explode(' ', $user['name'])[0]
            . "! Your account is ready. Let's record your first transaction. It takes less than a minute.");
        redirect('transactions/create');
    }

    /* ------------------------ Registration helpers ----------------------- */

    /** The sign-up in progress, or null when there is none (or it is too old). */
    private function signup(): ?array
    {
        $s = $_SESSION['signup'] ?? null;
        if (!is_array($s) || (int) ($s['started'] ?? 0) < time() - self::SIGNUP_MINUTES * 60) {
            unset($_SESSION['signup']);
            return null;
        }
        return $s;
    }

    private function signupOrRestart(): array
    {
        $s = $this->signup();
        if ($s === null) {
            flash('error', 'Please start again with your name and password.');
            redirect('register');
        }
        return $s;
    }

    /** Which ways of sending a code work right now. */
    private function channels(): array
    {
        return ['email' => Mailer::fromConfig()->isConfigured(), 'phone' => Sms::fromConfig()->isConfigured()];
    }

    /** Send a new code to the chosen email or phone. Returns an error message, or null when it was sent. */
    private function sendCode(): ?string
    {
        $s = $_SESSION['signup'];
        $since = time() - (int) ($s['sent_at'] ?? 0);
        if ($since < self::RESEND_SECONDS) {
            return 'Please wait ' . (self::RESEND_SECONDS - $since) . ' seconds before asking for another code.';
        }
        // Per sign-up, and per email or phone number across browsers (so nobody
        // can flood one number with texts). The sends are noted in login_attempts.
        $dest = 'signup-code:' . ($s['method'] === 'email' ? $s['email'] : $s['phone']);
        $recent = (int) (Database::first(
            'SELECT COUNT(*) AS c FROM login_attempts WHERE email = ? AND attempted_at > NOW() - INTERVAL 1 HOUR',
            [$dest]
        )['c'] ?? 0);
        if ((int) ($s['sends'] ?? 0) >= self::MAX_SENDS || $recent >= self::MAX_SENDS) {
            return 'We have sent too many codes. Please wait an hour and try again, or choose the other way.';
        }
        Database::run('INSERT INTO login_attempts (email) VALUES (?)', [substr($dest, 0, 190)]);

        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $first = explode(' ', $s['name'])[0] ?: 'there';
        $mins = self::CODE_MINUTES;
        if ($s['method'] === 'email') {
            $h = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
            $sent = Mailer::fromConfig()->send($s['email'], 'Your BizFlow sign-up code',
                "Hello {$first},\n\nYour BizFlow sign-up code is:\n\n    {$code}\n\n"
                . "Enter it on the BizFlow page within {$mins} minutes to finish making your account.\n\n"
                . "If you did not sign up for BizFlow, you can ignore this email.\n",
                '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1b1a17;max-width:480px">'
                . '<p>Hello ' . $h($first) . ',</p><p>Your BizFlow sign-up code is:</p>'
                . '<p style="font-size:30px;font-weight:bold;letter-spacing:8px;margin:12px 0">' . $h($code) . '</p>'
                . "<p>Enter it on the BizFlow page within {$mins} minutes to finish making your account.</p>"
                . '<p style="color:#655f54;font-size:13px">If you did not sign up for BizFlow, you can ignore this email.</p></div>');
        } else {
            $sent = Sms::fromConfig()->send($s['phone'],
                "Your BizFlow sign-up code is {$code}. It works for {$mins} minutes. Do not share it with anyone.");
        }
        if (!$sent) {
            return 'We could not send the ' . ($s['method'] === 'email' ? 'email' : 'text message')
                . ' just now. Please try again in a few minutes, or choose the other way.';
        }

        $_SESSION['signup'] = array_merge($s, [
            'code_hash'  => password_hash($code, PASSWORD_DEFAULT),
            'code_until' => time() + self::CODE_MINUTES * 60,
            'tries'      => 0,
            'sent_at'    => time(),
            'sends'      => (int) ($s['sends'] ?? 0) + 1,
        ]);
        return null;
    }

    private function contactView(array $s, array $errors, int $status = 200): void
    {
        view('auth/register-contact', [
            'title'     => 'Your email and phone, BizFlow',
            'errors'    => $errors,
            'email'     => (string) ($s['email'] ?? ''),
            'phone'     => (string) ($s['phone_typed'] ?? ''),
            'method'    => (string) ($s['method'] ?? ''),
            'available' => $this->channels(),
        ], $status);
    }

    private function verifyView(array $s, array $errors, int $status = 200): void
    {
        view('auth/register-verify', [
            'title'  => 'Enter your code, BizFlow',
            'errors' => $errors,
            'method' => $s['method'],
            'to'     => $s['method'] === 'email' ? PasswordResetController::mask($s['email']) : Sms::mask($s['phone']),
            'wait'   => max(0, self::RESEND_SECONDS - (time() - (int) ($s['sent_at'] ?? 0))),
        ], $status);
    }

    /* ------------------------------ Login ------------------------------- */

    public function showLogin(): void
    {
        require_guest();
        clear_old();
        view('auth/login', [
            'title'   => 'Sign in, BizFlow',
            'errors'  => [],
            'deleted' => ($_GET['account'] ?? '') === 'deleted',
        ]);
    }

    public function login(): void
    {
        require_guest();
        require_csrf('login');

        $v = new Validator($_POST);
        $v->required('email', 'Email')->email('email');
        $v->required('password', 'Password');

        if ($v->fails()) {
            set_old($_POST);
            view('auth/login', [
                'title'  => 'Sign in, BizFlow',
                'errors' => $v->errors(),
            ], 422);
            return;
        }

        // Too many wrong passwords for this email recently: pause before checking.
        $wait = LoginThrottle::minutesLeft($v->value('email'));
        if ($wait > 0) {
            set_old(['email' => $v->value('email')]);
            view('auth/login', [
                'title'  => 'Sign in, BizFlow',
                'errors' => ['_general' => 'Too many wrong passwords. For your safety, signing in to this account is paused. '
                    . "Please try again in {$wait} minute" . ($wait === 1 ? '' : 's') . '.'],
            ], 429);
            return;
        }

        $user = User::findByEmail($v->value('email'));

        // Same generic message whether the email or password is wrong.
        if ($user === null || !User::verifyPassword($user, (string) $_POST['password'])) {
            LoginThrottle::fail($v->value('email'));
            set_old(['email' => $v->value('email')]);
            view('auth/login', [
                'title'  => 'Sign in, BizFlow',
                'errors' => ['email' => 'Incorrect email or password.'],
            ], 422);
            return;
        }

        if (($user['account_status'] ?? 'active') !== 'active') {
            set_old(['email' => $v->value('email')]);
            view('auth/login', [
                'title'  => 'Sign in, BizFlow',
                'errors' => ['_general' => 'This account is currently unavailable. Please contact BizFlow support.'],
            ], 403);
            return;
        }

        LoginThrottle::clear($v->value('email'));
        clear_old();
        Auth::login($user);
        User::recordActivity((int) $user['id'], 'login');
        // Back to the page they asked for. A trader who still has to agree to
        // the Terms goes there first; the page is kept until they agree.
        if (($user['terms_version'] ?? null) !== User::TERMS_VERSION) {
            redirect('terms/accept');
        }
        redirect(pull_intended('user', 'dashboard'));
    }

    /* ------------------------------ Logout ------------------------------ */

    public function logout(): void
    {
        require_csrf('dashboard');
        Auth::logout();
        flash('success', 'You have been signed out.');
        redirect('/');
    }
}
