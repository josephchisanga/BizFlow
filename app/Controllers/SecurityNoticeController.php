<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Models\SecurityNotice;

final class SecurityNoticeController
{
    /** POST /security-notices/{id}/read, the trader has read a security notice. */
    public function markRead(array $params): void
    {
        require_auth();
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            redirect('dashboard');
        }
        $id = (string) ($params['id'] ?? '');
        if (preg_match('/^[1-9]\d{0,9}$/', $id)) {
            SecurityNotice::markRead((int) Auth::user()['id'], (int) $id);
        }
        redirect('dashboard');
    }
}
