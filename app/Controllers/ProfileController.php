<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\LoginThrottle;
use App\Sms;
use App\Validator;
use App\Models\User;

/**
 * Account profile, lets a signed-in trader set the details that appear on
 * their financial statement (name, business name) and a mobile number, which
 * can receive a password-reset code by SMS.
 */
final class ProfileController
{
    public function edit(): void
    {
        require_auth();
        clear_old();
        view_app('profile/index', [
            'title'  => 'Profile, BizFlow',
            'user'   => Auth::user(),
            'errors' => [],
        ]);
    }

    public function update(): void
    {
        require_auth();
        require_csrf('profile');

        $v = new Validator($_POST);
        $v->required('name', 'Full name')->max('name', 120, 'Full name');
        $v->max('phone', 30, 'Mobile number');
        $v->max('business_name', 160, 'Business name');
        // Saved as +260..., so "Forgot your password?" can find the account by it.
        $typed = trim((string) ($_POST['phone'] ?? ''));
        $phone = $typed === '' ? null : Sms::normalise($typed);
        if (!isset($v->errors()['phone']) && $typed !== '') {
            if ($phone === null) {
                $v->addError('phone', 'Enter a mobile number, for example 0971234567. Numbers outside Zambia start with + and the country code.');
            } elseif (User::phoneTaken($phone, (int) Auth::id())) {
                $v->addError('phone', 'Another account already uses this mobile number.');
            }
        }

        if ($v->fails()) {
            set_old($_POST);
            view_app('profile/index', [
                'title'  => 'Profile, BizFlow',
                'user'   => Auth::user(),
                'errors' => $v->errors(),
            ], 422);
            return;
        }

        User::updateProfile(
            (int) Auth::id(),
            $v->value('name'),
            $phone,
            $v->value('business_name')
        );
        Auth::refresh();

        clear_old();
        flash('success', 'Your profile has been updated.');
        redirect('profile');
    }

    /** GET /profile/password, the Change password page (opened from Profile). */
    public function passwordForm(): void
    {
        require_auth();
        view_app('profile/password', ['title' => 'Change password, BizFlow', 'user' => Auth::user(), 'errors' => []]);
    }

    /** GET /profile/delete, the Delete my account page (opened from Profile). */
    public function deleteForm(): void
    {
        require_auth();
        view_app('profile/delete', ['title' => 'Delete my account, BizFlow', 'user' => Auth::user(), 'errors' => []]);
    }

    /**
     * POST /profile/password, change the password. Needs the current password
     * (wrong guesses count towards the same pause as signing in), and the new
     * one must be at least 8 characters and different from the current one.
     */
    public function changePassword(): void
    {
        require_auth();
        require_csrf('profile/password');
        $user = Auth::user();
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');

        $errors = [];
        $wait = LoginThrottle::minutesLeft($user['email']);
        if ($wait > 0) {
            $errors['current_password'] = "Too many wrong passwords. Please try again in {$wait} minute" . ($wait === 1 ? '' : 's') . '.';
        } elseif (!User::verifyPassword($user, $current)) {
            LoginThrottle::fail($user['email']);
            $errors['current_password'] = 'That is not your current password.';
        }
        if (mb_strlen($new) < 8) {
            $errors['new_password'] = 'The new password must be at least 8 characters.';
        } elseif (mb_strlen($new) > 200) {
            $errors['new_password'] = 'The new password must be at most 200 characters.';
        } elseif ($new === $current) {
            $errors['new_password'] = 'Choose a password different from your current one.';
        }
        if ($errors) {
            clear_old();
            view_app('profile/password', [
                'title'  => 'Change password, BizFlow',
                'user'   => $user,
                'errors' => $errors,
            ], 422);
            return;
        }

        LoginThrottle::clear($user['email']);
        User::updatePassword((int) $user['id'], $new);
        session_regenerate_id(true); // a new session id after a password change
        flash('success', 'Your password has been changed. Use the new password next time you sign in.');
        redirect('profile');
    }

    /**
     * POST /profile/delete, permanently delete the account and every
     * transaction in it. Needs the password and a ticked confirmation box.
     */
    public function destroy(): void
    {
        require_auth();
        require_csrf('profile/delete');
        $user = Auth::user();

        $errors = [];
        if (empty($_POST['confirm_delete'])) {
            $errors['confirm_delete'] = 'Please tick the box to confirm.';
        }
        if (!User::verifyPassword($user, (string) ($_POST['delete_password'] ?? ''))) {
            $errors['delete_password'] = 'That password is not correct.';
        }
        if ($errors) {
            clear_old();
            view_app('profile/delete', [
                'title'  => 'Delete my account, BizFlow',
                'user'   => $user,
                'errors' => $errors,
            ], 422);
            return;
        }

        User::delete((int) $user['id']);
        Auth::logout();
        redirect('login?account=deleted');
    }
}
