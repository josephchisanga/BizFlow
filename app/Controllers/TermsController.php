<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Models\User;

/**
 * Agreeing to the Terms and Conditions after signing in. Accounts made before
 * sign-up asked for agreement (or before the Terms last changed) land here
 * from require_auth() and cannot use BizFlow until they agree.
 */
final class TermsController
{
    /** GET /terms/accept */
    public function show(): void
    {
        $user = require_auth_without_terms();
        if (($user['terms_version'] ?? null) === User::TERMS_VERSION) {
            redirect('dashboard');
        }
        view('auth/terms-accept', [
            'title'   => 'Agree to the Terms and Conditions, BizFlow',
            'updated' => $user['terms_version'] !== null,
            'errors'  => [],
        ]);
    }

    /** POST /terms/accept */
    public function accept(): void
    {
        $user = require_auth_without_terms();
        require_csrf('terms/accept');
        if (($user['terms_version'] ?? null) === User::TERMS_VERSION) {
            redirect('dashboard');
        }
        if ((string) ($_POST['terms'] ?? '') !== '1') {
            view('auth/terms-accept', [
                'title'   => 'Agree to the Terms and Conditions, BizFlow',
                'updated' => $user['terms_version'] !== null,
                'errors'  => ['terms' => 'Please tick the box to agree to the Terms and Conditions before you continue.'],
            ], 422);
            return;
        }
        User::acceptTerms((int) $user['id']);
        Auth::refresh();
        flash('success', 'Thank you. You have agreed to the Terms and Conditions.');
        redirect(pull_intended('user', 'dashboard'));
    }
}
