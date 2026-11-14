<?php

declare(strict_types=1);

namespace App\Controllers;

use App\LoginThrottle;
use App\Mailer;
use App\Models\PasswordReset;
use App\Models\User;
use App\Sms;
use App\Validator;

/**
 * "Forgot your password?": the trader chooses email or SMS, types the
 * account's email or mobile number, and a 4-digit code is sent to it.
 *
 * Rules (all checked on the server):
 * - The code goes only to the email or number that was typed, and only when
 *   it belongs to an account. A number used by more than one account is
 *   treated as no account (sign-up and Profile no longer allow that).
 * - The code is random (random_int) and only its hash is stored.
 * - It works once, for 10 minutes, and stops after 5 wrong tries.
 * - At most 3 codes an hour per account, and one a minute; after 15 wrong
 *   tries in a day no new codes are sent for that account.
 * - The pages never say whether an email or number has an account: the same
 *   messages are shown either way.
 * - After the right code, the new password must be set within 10 minutes, in
 *   the same browser. The password change ends all codes, lifts any sign-in
 *   pause, and a "your password was changed" email is sent.
 */
final class PasswordResetController
{
    public const CODE_MINUTES = 10;
    public const MAX_TRIES = 5;
    public const CODES_PER_HOUR = 3;
    public const RESEND_SECONDS = 60;
    public const WRONG_TRIES_PER_DAY = 15;
    public const NEW_PASSWORD_SECONDS = 600;

    /* -------------------- 1. Your email or mobile number ------------------- */

    /** GET /forgot-password */
    public function showForgot(): void
    {
        require_guest();
        $this->forgotView([], (string) ($_SESSION['reset_via'] ?? ''));
    }

    /** POST /forgot-password, send a code (or say the same thing when there is no account). */
    public function sendCode(): void
    {
        require_guest();
        require_csrf('forgot-password');
        $available = self::channels();
        if (!$available['email'] && !$available['phone']) {
            flash('error', 'Resetting your password is not available right now. Please ask the BizFlow administrator.');
            redirect('forgot-password');
        }

        $via = (string) ($_POST['method'] ?? '');
        $v = new Validator($_POST);
        $to = null;
        if (!in_array($via, ['email', 'phone'], true)) {
            $v->addError('method', 'Choose how we should send your code.');
        } elseif (!$available[$via]) {
            $v->addError('method', $via === 'email'
                ? 'Sending codes by email is not available right now. Please choose SMS.'
                : 'Sending codes by SMS is not available right now. Please choose email.');
        } elseif ($via === 'email') {
            $v->required('email', 'Email')->email('email');
            $to = $v->fails() ? null : strtolower(trim($v->value('email')));
        } else {
            $v->required('phone', 'Mobile number');
            $to = Sms::normalise((string) ($_POST['phone'] ?? ''));
            if (!isset($v->errors()['phone']) && $to === null) {
                $v->addError('phone', 'Enter a mobile number, for example 0971234567. Numbers outside Zambia start with + and the country code.');
            }
        }
        if ($v->fails() || $to === null) {
            set_old($_POST);
            $this->forgotView($v->errors(), $via, 422);
            return;
        }

        // One request a minute from this browser, whatever the email or number.
        $since = time() - (int) ($_SESSION['reset_sent_at'] ?? 0);
        if ($since < self::RESEND_SECONDS) {
            $_SESSION['reset_via'] = $via;
            $_SESSION['reset_to'] = $to;
            flash('error', 'Please wait ' . (self::RESEND_SECONDS - $since) . ' seconds before asking for another code.');
            redirect('reset-password');
        }

        PasswordReset::purgeOld();
        $user = self::account($via, $to);
        if ($user !== null) {
            $uid = (int) $user['id'];
            $recentOk = PasswordReset::countRecent($uid, 60) < self::CODES_PER_HOUR
                && (PasswordReset::secondsSinceLast($uid) ?? PHP_INT_MAX) >= self::RESEND_SECONDS
                && PasswordReset::wrongTriesSince($uid, 24) < self::WRONG_TRIES_PER_DAY;
            if ($recentOk) {
                PasswordReset::invalidateAll($uid);   // only the newest code works
                $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                $id = PasswordReset::create($uid, password_hash($code, PASSWORD_DEFAULT), self::CODE_MINUTES);
                $sent = $via === 'email'
                    ? Mailer::fromConfig()->send($to, 'Your BizFlow password reset code', ...$this->codeEmail($user, $code))
                    : Sms::fromConfig()->send($to, "Your BizFlow password reset code is {$code}. It works for "
                        . self::CODE_MINUTES . ' minutes. Do not share it with anyone.');
                if (!$sent) {
                    PasswordReset::markUsed($id);
                    flash('error', 'We could not send the ' . ($via === 'email' ? 'email' : 'text message')
                        . ' just now. Please try again in a few minutes, or choose the other way.');
                    redirect('forgot-password');
                }
            }
        } else {
            // No account: do similar work so the answer takes about as long.
            password_hash((string) random_int(0, 9999), PASSWORD_DEFAULT);
            usleep(random_int(300000, 900000));
        }

        $_SESSION['reset_via'] = $via;
        $_SESSION['reset_to'] = $to;
        $_SESSION['reset_sent_at'] = time();
        $_SESSION['reset_fake_tries'] = 0;
        unset($_SESSION['reset_ok']);
        flash('success', $via === 'email'
            ? 'If an account uses that email, we have sent it a 4-digit code. It works for ' . self::CODE_MINUTES . ' minutes. Check your spam folder too.'
            : 'If an account uses that number, we have texted it a 4-digit code. It works for ' . self::CODE_MINUTES . ' minutes.');
        redirect('reset-password');
    }

    /* ---------------------------- 2. The code ---------------------------- */

    /** GET /reset-password */
    public function showCode(): void
    {
        require_guest();
        if (empty($_SESSION['reset_to'])) {
            redirect('forgot-password');
        }
        $this->codeView([]);
    }

    /** GET /reset-password/support, for a code issued by administrator support. */
    public function showSupportCode(): void
    {
        require_guest();
        view('auth/reset-support', [
            'title' => 'Use your support code, BizFlow',
            'errors' => [],
        ]);
    }

    /** POST /reset-password/support; start the existing code-verification flow without sending another code. */
    public function beginSupportCode(): void
    {
        require_guest();
        require_csrf('reset-password/support');
        $validator = new Validator($_POST);
        $validator->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        if ($validator->fails()) {
            set_old($_POST);
            view('auth/reset-support', [
                'title' => 'Use your support code, BizFlow',
                'errors' => $validator->errors(),
            ], 422);
            return;
        }

        session_regenerate_id(true);
        $_SESSION['reset_via'] = 'email';
        $_SESSION['reset_to'] = strtolower(trim($validator->value('email')));
        $_SESSION['reset_sent_at'] = time();
        $_SESSION['reset_fake_tries'] = 0;
        unset($_SESSION['reset_ok']);
        flash('success', 'If an active support code was issued for that email, enter it here. The code can be used once before it expires.');
        redirect('reset-password');
    }

    /** POST /reset-password, check the code. */
    public function verifyCode(): void
    {
        require_guest();
        require_csrf('reset-password');
        $to = (string) ($_SESSION['reset_to'] ?? '');
        if ($to === '') {
            redirect('forgot-password');
        }
        $code = preg_replace('/\s+/', '', (string) ($_POST['code'] ?? ''));
        if (!preg_match('/^\d{4}$/', $code)) {
            $this->codeError('Enter the 4-digit code we sent you.');
            return;
        }

        $expired = 'This code has expired or has already been used. Ask for a new code.';
        $tooMany = 'Too many wrong codes. This code no longer works. Ask for a new code.';
        $user = self::account((string) ($_SESSION['reset_via'] ?? ''), $to);

        if ($user === null) {
            // No account: behave like a real code that is never right.
            $tries = ++$_SESSION['reset_fake_tries'];
            if (time() - (int) ($_SESSION['reset_sent_at'] ?? 0) > self::CODE_MINUTES * 60 || $tries > self::MAX_TRIES) {
                $this->codeError($expired);
            } elseif ($tries === self::MAX_TRIES) {
                $this->codeError($tooMany);
            } else {
                $this->codeError(self::triesLeft(self::MAX_TRIES - $tries));
            }
            return;
        }

        $row = PasswordReset::active((int) $user['id']);
        if ($row === null) {
            $this->codeError($expired);
            return;
        }
        if (!password_verify($code, $row['code_hash'])) {
            PasswordReset::addAttempt((int) $row['id']);
            $left = self::MAX_TRIES - ((int) $row['attempts'] + 1);
            if ($left <= 0) {
                PasswordReset::markUsed((int) $row['id']);
                $this->codeError($tooMany);
            } else {
                $this->codeError(self::triesLeft($left));
            }
            return;
        }

        // Right code: it is used up now; allow a new password for 10 minutes.
        PasswordReset::markUsed((int) $row['id']);
        session_regenerate_id(true);
        $_SESSION['reset_ok'] = ['user_id' => (int) $user['id'], 'until' => time() + self::NEW_PASSWORD_SECONDS];
        unset($_SESSION['reset_via'], $_SESSION['reset_to'], $_SESSION['reset_sent_at'], $_SESSION['reset_fake_tries']);
        redirect('reset-password/new');
    }

    /* ------------------------- 3. A new password ------------------------- */

    /** GET /reset-password/new */
    public function showNew(): void
    {
        require_guest();
        if ($this->allowedUser() === null) {
            flash('error', 'Your reset time has run out. Please ask for a new code.');
            redirect('forgot-password');
        }
        view('auth/reset-new', ['title' => 'Choose a new password, BizFlow', 'errors' => []]);
    }

    /** POST /reset-password/new, save the new password. */
    public function saveNew(): void
    {
        require_guest();
        require_csrf('reset-password/new');
        $user = $this->allowedUser();
        if ($user === null) {
            flash('error', 'Your reset time has run out. Please ask for a new code.');
            redirect('forgot-password');
        }

        $v = new Validator($_POST);
        $v->required('password', 'New password')->min('password', 8, 'New password')->max('password', 200, 'New password');
        $v->required('password_confirm', 'Confirm password');
        if (!isset($v->errors()['password_confirm']) && (string) ($_POST['password_confirm'] ?? '') !== (string) ($_POST['password'] ?? '')) {
            $v->addError('password_confirm', 'The two passwords do not match. Please type the same password in both boxes.');
        }
        if ($v->fails()) {
            view('auth/reset-new', ['title' => 'Choose a new password, BizFlow', 'errors' => $v->errors()], 422);
            return;
        }

        User::updatePassword((int) $user['id'], (string) $_POST['password']);
        User::recordActivity((int) $user['id'], 'password_reset');
        PasswordReset::invalidateAll((int) $user['id']);
        LoginThrottle::clear($user['email']);
        unset($_SESSION['reset_ok']);
        session_regenerate_id(true);

        // Tell the owner, in case it was not them. A failure here does not undo the change.
        Mailer::fromConfig()->send($user['email'], 'Your BizFlow password was changed', ...$this->changedEmail($user));

        flash('success', 'Your password has been changed. Sign in with your new password.');
        redirect('login');
    }

    /* ----------------------------- Helpers ------------------------------- */

    /** The account whose code was just confirmed, while the 10 minutes last. */
    private function allowedUser(): ?array
    {
        $ok = $_SESSION['reset_ok'] ?? null;
        if (!is_array($ok) || (int) ($ok['until'] ?? 0) < time()) {
            unset($_SESSION['reset_ok']);
            return null;
        }
        return User::findById((int) $ok['user_id']);
    }

    /** Which ways of sending a code work with the current settings. */
    private static function channels(): array
    {
        return ['email' => Mailer::fromConfig()->isConfigured(), 'phone' => Sms::fromConfig()->isConfigured()];
    }

    /** The account with this email or mobile number ($via "email" or "phone"), or null. */
    private static function account(string $via, string $to): ?array
    {
        $user = match ($via) {
            'email' => User::findByEmail($to),
            'phone' => User::findByPhone($to),
            default => null,
        };
        if ($user === null) {
            return null;
        }
        $verifiedAt = $via === 'email' ? ($user['email_verified_at'] ?? null) : ($user['phone_verified_at'] ?? null);
        return $verifiedAt !== null ? $user : null;
    }

    private function forgotView(array $errors, string $via, int $status = 200): void
    {
        view('auth/forgot', [
            'title'     => 'Forgot password, BizFlow',
            'errors'    => $errors,
            'method'    => $via,
            'available' => self::channels(),
        ], $status);
    }

    private function codeView(array $errors, int $status = 200): void
    {
        $via = (string) ($_SESSION['reset_via'] ?? 'email');
        $to = (string) ($_SESSION['reset_to'] ?? '');
        view('auth/reset-code', [
            'title'  => 'Enter your code, BizFlow',
            'errors' => $errors,
            'via'    => $via,
            'to'     => $to,
            'masked' => $via === 'phone' ? Sms::mask($to) : self::mask($to),
            'wait'   => max(0, self::RESEND_SECONDS - (time() - (int) ($_SESSION['reset_sent_at'] ?? 0))),
        ], $status);
    }

    private function codeError(string $message): void
    {
        $this->codeView(['code' => $message], 422);
    }

    private static function triesLeft(int $left): string
    {
        return 'That code is not right. You have ' . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.';
    }

    /** "j•••@gmail.com", so the page shows where the code went without the full address. */
    public static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 1) . '•••' . ($domain !== '' ? '@' . $domain : '');
    }

    /** [text, html] of the code email. */
    private function codeEmail(array $user, string $code): array
    {
        $first = explode(' ', trim((string) $user['name']))[0] ?: 'there';
        $mins = self::CODE_MINUTES;
        $text = "Hello {$first},\n\nYour BizFlow password reset code is:\n\n    {$code}\n\n"
            . "Enter it on the BizFlow page within {$mins} minutes. It works only once.\n\n"
            . "If you did not ask to reset your password, you can ignore this email; your password stays the same.\n"
            . "BizFlow will never ask you for this code by phone or message.\n";
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1b1a17;max-width:480px">'
            . '<p>Hello ' . $h($first) . ',</p><p>Your BizFlow password reset code is:</p>'
            . '<p style="font-size:30px;font-weight:bold;letter-spacing:8px;margin:12px 0">' . $h($code) . '</p>'
            . "<p>Enter it on the BizFlow page within {$mins} minutes. It works only once.</p>"
            . '<p style="color:#655f54;font-size:13px">If you did not ask to reset your password, you can ignore this email; your password stays the same. '
            . 'BizFlow will never ask you for this code by phone or message.</p></div>';
        return [$text, $html];
    }

    /** [text, html] of the "password changed" email. */
    private function changedEmail(array $user): array
    {
        $first = explode(' ', trim((string) $user['name']))[0] ?: 'there';
        $when = date('j M Y, g:i A');
        $text = "Hello {$first},\n\nThe password for your BizFlow account was changed on {$when}.\n\n"
            . "If this was you, there is nothing else to do.\n"
            . "If it was not you, reset your password straight away with \"Forgot your password?\" on the BizFlow sign-in page, "
            . "and tell the BizFlow administrator.\n";
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1b1a17;max-width:480px">'
            . '<p>Hello ' . $h($first) . ',</p><p>The password for your BizFlow account was changed on ' . $h($when) . '.</p>'
            . '<p>If this was you, there is nothing else to do.</p>'
            . '<p>If it was not you, reset your password straight away with <strong>Forgot your password?</strong> on the BizFlow sign-in page, and tell the BizFlow administrator.</p></div>';
        return [$text, $html];
    }
}
