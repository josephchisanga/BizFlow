<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Models\User;
use App\Validator;

final class AccountRecoveryController
{
    public function show(): void
    {
        view('auth/account-recovery', [
            'title' => 'Account support, BizFlow',
            'errors' => [],
        ]);
    }

    public function request(): void
    {
        require_csrf('account-recovery');
        $validator = new Validator($_POST);
        $validator->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        $type = (string) ($_POST['request_type'] ?? '');
        if (!in_array($type, ['password_reset', 'sign_in'], true)) {
            $validator->addError('request_type', 'Choose the type of account support you need.');
        }
        if ($validator->fails()) {
            set_old($_POST);
            view('auth/account-recovery', [
                'title' => 'Account support, BizFlow',
                'errors' => $validator->errors(),
            ], 422);
            return;
        }

        $account = User::findByEmail($validator->value('email'));
        if ($account !== null) {
            $recent = Database::first(
                'SELECT id FROM recovery_requests
                 WHERE user_id = ? AND created_at > NOW() - INTERVAL 15 MINUTE LIMIT 1',
                [(int) $account['id']]
            );
            if ($recent === null) {
                Database::run(
                    'INSERT INTO recovery_requests (user_id, request_type) VALUES (?, ?)',
                    [(int) $account['id'], $type]
                );
            }
        }

        usleep(random_int(150000, 350000));
        clear_old();
        flash('success', 'If an account uses that email, the support request has been recorded. For password help, check your inbox for instructions.');
        redirect('account-recovery');
    }
}
