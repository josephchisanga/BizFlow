<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\LoginThrottle;
use App\Validator;
use App\Models\User;

/**
 * Handles registration, login and logout.
 */
final class AuthController
{
    /* --------------------------- Registration --------------------------- */

    public function showRegister(): void
    {
        require_guest();
        clear_old();
        view('auth/register', [
            'title'  => 'Create account, BizFlow',
            'errors' => [],
        ]);
    }

    public function register(): void
    {
        require_guest();
        require_csrf('register');

        $v = new Validator($_POST);
        $v->required('name', 'Full name')->max('name', 120, 'Full name');
        $v->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        // Sign-up asks for name, email and the password twice; the business name
        // is added later on the Profile page.
        $v->required('password', 'Password')->min('password', 8, 'Password')->max('password', 200, 'Password');
        $v->required('password_confirm', 'Confirm password');
        if (!isset($v->errors()['password_confirm']) && (string) ($_POST['password_confirm'] ?? '') !== (string) ($_POST['password'] ?? '')) {
            $v->addError('password_confirm', 'The two passwords do not match. Please type the same password in both boxes.');
        }

        // Unique email check (only if the email itself is valid so far).
        if (!isset($v->errors()['email']) && User::emailExists($v->value('email'))) {
            $v->addError('email', 'An account with this email already exists.');
        }

        if ($v->fails()) {
            set_old($_POST);
            view('auth/register', [
                'title'  => 'Create account, BizFlow',
                'errors' => $v->errors(),
            ], 422);
            return;
        }

        $userId = User::create(
            $v->value('name'),
            $v->value('email'),
            (string) $_POST['password']
        );

        clear_old();
        $user = User::findById($userId);
        Auth::login($user);
        // Go straight to recording the first transaction.
        flash('success', 'Welcome to BizFlow, ' . explode(' ', $user['name'])[0]
            . "! Your account is ready. Let's record your first transaction. It takes less than a minute.");
        redirect('transactions/create');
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

        LoginThrottle::clear($v->value('email'));
        clear_old();
        Auth::login($user);
        redirect('dashboard');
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
