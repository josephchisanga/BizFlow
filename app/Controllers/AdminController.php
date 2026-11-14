<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AdminAuth;
use App\AdminDatabase;
use App\AdminTotp;
use App\Auth;
use App\Mailer;
use App\Models\AdminData;
use App\Sms;
use App\Validator;

final class AdminController
{
    public function showLogin(): void
    {
        if (AdminAuth::check() && AdminAuth::user() !== null) {
            redirect('admin');
        }
        $pending = $this->pendingAdminId();
        if ($pending !== null) {
            view('admin/mfa', ['title' => 'Administrator verification, BizFlow', 'errors' => []], 200, 'layout-admin');
            return;
        }
        view('admin/login', ['title' => 'Administrator sign in, BizFlow', 'errors' => []], 200, 'layout-admin');
    }

    public function login(): void
    {
        require_csrf('admin/login');
        $pendingId = $this->pendingAdminId();
        if ($pendingId !== null) {
            $email = (string) ($_SESSION['admin_mfa_email'] ?? '');
            if (AdminData::failedLoginCount($email) >= 5) {
                unset($_SESSION['admin_mfa_pending'], $_SESSION['admin_mfa_email'], $_SESSION['admin_mfa_until']);
                AdminData::logEvent(null, 'admin_login_failed', null, $email);
                view('admin/login', [
                    'title' => 'Administrator sign in, BizFlow',
                    'errors' => ['_general' => 'Sign in is temporarily paused. Please try again later.'],
                ], 429, 'layout-admin');
                return;
            }
            $code = preg_replace('/\s+/', '', (string) ($_POST['code'] ?? ''));
            $account = AdminData::loginAccount($email);
            if ($account === null || (int) $account['id'] !== $pendingId
                || (int) $account['active'] !== 1
                || !AdminTotp::verify((string) $account['mfa_secret'], $code)) {
                AdminData::recordFailedLogin($email);
                AdminData::logEvent(null, 'admin_mfa_failed', null, $email);
                view('admin/mfa', [
                    'title' => 'Administrator verification, BizFlow',
                    'errors' => ['_general' => 'The verification code was not accepted. Try again or sign in again.'],
                ], 422, 'layout-admin');
                return;
            }

            AdminData::recordSuccessfulLogin($pendingId);
            $identity = AdminData::identity($pendingId);
            if ($identity === null || (int) $identity['active'] !== 1) {
                unset($_SESSION['admin_mfa_pending'], $_SESSION['admin_mfa_email'], $_SESSION['admin_mfa_until']);
                view('admin/login', [
                    'title' => 'Administrator sign in, BizFlow',
                    'errors' => ['_general' => 'Administrator sign in is unavailable.'],
                ], 403, 'layout-admin');
                return;
            }
            unset($_SESSION['admin_mfa_pending'], $_SESSION['admin_mfa_email'], $_SESSION['admin_mfa_until']);
            AdminAuth::login($identity);
            redirect(pull_intended('admin', 'admin'));
        }

        $validator = new Validator($_POST);
        $validator->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        $validator->required('password', 'Password');
        if ($validator->fails()) {
            view('admin/login', [
                'title' => 'Administrator sign in, BizFlow',
                'errors' => $validator->errors(),
            ], 422, 'layout-admin');
            return;
        }

        $email = strtolower(trim($validator->value('email')));
        if (AdminData::failedLoginCount($email) >= 5) {
            AdminData::logEvent(null, 'admin_login_failed', null, $email);
            view('admin/login', [
                'title' => 'Administrator sign in, BizFlow',
                'errors' => ['_general' => 'Sign in is temporarily paused. Please try again later.'],
            ], 429, 'layout-admin');
            return;
        }

        $account = AdminData::loginAccount($email);
        if ($account === null || (int) $account['active'] !== 1
            || !password_verify((string) $_POST['password'], (string) $account['password_hash'])) {
            AdminData::recordFailedLogin($email);
            view('admin/login', [
                'title' => 'Administrator sign in, BizFlow',
                'errors' => ['_general' => 'Incorrect email or password.'],
            ], 422, 'layout-admin');
            return;
        }

        session_regenerate_id(true);
        unset($_SESSION['user_id'], $_SESSION['admin_id']);
        $_SESSION['admin_mfa_pending'] = (int) $account['id'];
        $_SESSION['admin_mfa_email'] = $email;
        $_SESSION['admin_mfa_until'] = time() + 300;
        view('admin/mfa', ['title' => 'Administrator verification, BizFlow', 'errors' => []], 200, 'layout-admin');
    }

    public function logout(): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin');
        }
        AdminAuth::logout();
        redirect('admin/login');
    }

    public function dashboard(): void
    {
        $this->guard();
        $data = $this->dashboardData();
        view('admin/dashboard', [
            'title' => 'Admin dashboard, BizFlow',
            'dashboard' => $data,
        ], 200, 'layout-admin');
    }

    public function settings(): void
    {
        $this->guard();
        $this->renderSettings();
    }

    public function updateSettingsProfile(): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/settings');
        }

        $admin = AdminAuth::user();
        $validator = new Validator($_POST);
        $validator->required('name', 'Name')->max('name', 120, 'Name');
        $validator->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        $email = strtolower($validator->value('email'));
        if (!$validator->fails()
            && !$this->verifySettingsCredentials(
                $admin,
                (string) ($_POST['current_password'] ?? ''),
                (string) ($_POST['code'] ?? '')
            )) {
            $validator->addError('security', 'The current password or authenticator code was not accepted.');
        }
        if ($validator->fails()) {
            $this->renderSettings($validator->errors(), null, 422);
            return;
        }

        try {
            AdminData::updateOwnProfile((int) $admin['id'], $validator->value('name'), $email);
        } catch (\PDOException $exception) {
            if (!$this->isAdminEmailConflict($exception)) {
                throw $exception;
            }
            $validator->addError('email', 'That email address is already associated with an administrator.');
            $this->renderSettings($validator->errors(), null, 422);
            return;
        }

        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        flash('success', 'Your administrator profile has been updated.');
        redirect('admin/settings');
    }

    public function changeSettingsPassword(): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/settings');
        }

        $admin = AdminAuth::user();
        $currentAccount = AdminData::loginAccount((string) $admin['email']);
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmation = (string) ($_POST['password_confirm'] ?? '');
        $errors = [];
        if (!$this->verifySettingsCredentials(
            $admin,
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['code'] ?? '')
        )) {
            $errors['security'] = 'The current password or authenticator code was not accepted.';
        }
        if (mb_strlen($newPassword) < 14) {
            $errors['new_password'] = 'Use a new password with at least 14 characters.';
        } elseif (strlen($newPassword) > 200) {
            $errors['new_password'] = 'The new password must be no more than 200 bytes.';
        } elseif ($newPassword !== $confirmation) {
            $errors['password_confirm'] = 'The password confirmation does not match.';
        }
        if ($currentAccount !== null && password_verify($newPassword, (string) $currentAccount['password_hash'])) {
            $errors['new_password'] = 'Choose a password different from your current password.';
        }
        if ($errors) {
            $this->renderSettings($errors, null, 422);
            return;
        }

        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new \RuntimeException('The administrator password could not be secured.');
        }
        AdminData::changeOwnPassword((int) $admin['id'], $passwordHash);
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        flash('success', 'Your administrator password has been changed.');
        redirect('admin/settings');
    }

    public function createCoAdmin(): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/settings');
        }
        $this->requireOwner();

        $admin = AdminAuth::user();
        $validator = new Validator($_POST);
        $validator->required('name', 'Name')->max('name', 120, 'Name');
        $validator->required('email', 'Email')->email('email')->max('email', 190, 'Email');
        if (!$validator->fails()
            && !$this->verifySettingsCredentials(
                $admin,
                (string) ($_POST['current_password'] ?? ''),
                (string) ($_POST['code'] ?? '')
            )) {
            $validator->addError('security', 'The current password or authenticator code was not accepted.');
        }
        if ($validator->fails()) {
            $this->renderSettings($validator->errors(), null, 422);
            return;
        }

        $email = strtolower($validator->value('email'));
        $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=') . 'A9!';
        $passwordHash = password_hash($temporaryPassword, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new \RuntimeException('The co-admin password could not be secured.');
        }
        $secret = AdminTotp::generateSecret();
        try {
            AdminData::createCoAdmin(
                (int) $admin['id'],
                $validator->value('name'),
                $email,
                $passwordHash,
                $secret
            );
        } catch (\PDOException $exception) {
            if (!$this->isAdminEmailConflict($exception)) {
                throw $exception;
            }
            $validator->addError('email', 'That email address is already associated with an administrator.');
            $this->renderSettings($validator->errors(), null, 422);
            return;
        }

        $this->renderSettings([], [
            'name' => $validator->value('name'),
            'email' => $email,
            'password' => $temporaryPassword,
            'provisioning_uri' => AdminTotp::provisioningUri($email, $secret),
        ]);
    }

    public function deactivateCoAdmin(array $params): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/settings');
        }

        $this->requireOwner();
        $targetId = $this->routeId($params);
        $adminId = (int) AdminAuth::id();
        if ($targetId === null || $targetId === $adminId) {
            flash('error', 'You cannot deactivate your own administrator account.');
            redirect('admin/settings');
        }

        try {
            AdminData::deactivateCoAdmin($adminId, $targetId);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '45000') {
                throw $exception;
            }
            flash('error', 'That co-admin could not be deactivated. The account may already be inactive.');
            redirect('admin/settings');
        }

        flash('success', 'The co-admin has been deactivated.');
        redirect('admin/settings');
    }

    public function reactivateCoAdmin(array $params): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/settings');
        }
        $this->requireOwner();
        $targetId = $this->routeId($params);
        if ($targetId === null) {
            flash('error', 'That co-admin could not be reactivated.');
            redirect('admin/settings');
        }
        try {
            AdminData::reactivateCoAdmin((int) AdminAuth::id(), $targetId);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '45000') {
                throw $exception;
            }
            flash('error', 'That co-admin could not be reactivated.');
            redirect('admin/settings');
        }
        flash('success', 'The co-admin has been reactivated with their existing password and authenticator.');
        redirect('admin/settings');
    }

    public function users(): void
    {
        $this->guard();
        $contact = in_array($_GET['contact'] ?? '', ['none', 'never'], true) ? (string) $_GET['contact'] : '';
        $data = AdminData::users(
            trim((string) ($_GET['q'] ?? '')),
            (string) ($_GET['status'] ?? ''),
            max(1, (int) ($_GET['page'] ?? 1)),
            $contact
        );
        $data['search'] = trim((string) ($_GET['q'] ?? ''));
        $data['status'] = (string) ($_GET['status'] ?? '');
        $data['contact'] = $contact;
        view('admin/users', ['title' => 'Traders, BizFlow'] + $data, 200, 'layout-admin');
    }

    public function setStatus(array $params): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/users');
        }
        $userId = $this->routeId($params);
        $status = (string) ($_POST['status'] ?? '');
        if ($userId === null || AdminData::user($userId) === null
            || !in_array($status, ['active', 'suspended', 'deactivated'], true)) {
            flash('error', 'The account could not be updated. Check the selected account and status.');
            redirect('admin/users');
        }
        AdminData::setStatus((int) AdminAuth::id(), $userId, $status);
        flash('success', 'The account status has been updated.');
        redirect('admin/users');
    }

    public function resetPassword(array $params): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/users');
        }
        $userId = $this->routeId($params);
        $result = $userId === null ? 'not_found' : $this->sendResetCode((int) AdminAuth::id(), $userId);
        $messages = [
            'sent' => ['success', "A one-time password reset code was sent to the account's verified contact."],
            'rate_limited' => ['error', 'A reset code was issued recently. Wait one minute and stay within three codes per hour.'],
            'no_verified_contact' => ['error', 'This account has no verified email or phone available for a secure reset.'],
            'not_found' => ['error', 'The account could not be found.'],
            'delivery_failed' => ['error', 'We could not deliver a reset code. Check email or SMS delivery settings and try again later.'],
        ];
        [$type, $message] = $messages[$result];
        flash($type, $message);
        redirect('admin/users');
    }

    public function recovery(): void
    {
        $this->guard();
        $status = (string) ($_GET['status'] ?? 'pending');
        view('admin/recovery', [
            'title' => 'Account recovery, BizFlow',
            'requests' => AdminData::recovery($status),
            'status' => in_array($status, ['pending', 'resolved'], true) ? $status : 'pending',
        ], 200, 'layout-admin');
    }

    public function resolveRecovery(array $params): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/recovery');
        }
        $requestId = $this->routeId($params);
        if ($requestId === null) {
            flash('error', 'The support request could not be found.');
            redirect('admin/recovery');
        }
        AdminData::resolveRecovery((int) AdminAuth::id(), $requestId);
        flash('success', 'The support request has been marked resolved.');
        redirect('admin/recovery');
    }

    public function audit(): void
    {
        $this->guard();
        $group = (string) ($_GET['group'] ?? '');
        $group = isset(AdminData::AUDIT_EVENTS[$group]) ? $group : '';
        view('admin/audit', [
            'title' => 'Admin audit log, BizFlow',
            'events' => AdminData::auditLog($group),
            'group' => $group,
        ], 200, 'layout-admin');
    }

    // ----- Security incidents (breach register) -----

    public function incidents(): void
    {
        $this->guard();
        $this->renderIncidents();
    }

    public function recordIncident(): void
    {
        $this->guard();
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect('admin/incidents');
        }
        $input = [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'what_happened' => trim((string) ($_POST['what_happened'] ?? '')),
            'discovered_at' => (string) ($_POST['discovered_at'] ?? ''),
            'data' => array_values(array_intersect(array_keys(AdminData::INCIDENT_DATA), array_filter((array) ($_POST['data'] ?? []), 'is_string'))),
            'risk' => (string) ($_POST['risk'] ?? ''),
            'actions_taken' => trim((string) ($_POST['actions_taken'] ?? '')),
            'affected' => (string) ($_POST['affected'] ?? ''),
        ];
        $errors = [];
        if ($input['title'] === '' || mb_strlen($input['title']) > 160) {
            $errors['title'] = 'Give the incident a short title (up to 160 characters).';
        }
        if ($input['what_happened'] === '' || mb_strlen($input['what_happened']) > 5000) {
            $errors['what_happened'] = 'Describe what happened (up to 5,000 characters).';
        }
        $discovered = $this->parseDateTime($input['discovered_at']);
        if ($discovered === null) {
            $errors['discovered_at'] = 'Enter when the incident was found. It cannot be in the future.';
        }
        if (!$input['data']) {
            $errors['data'] = 'Tick the kinds of data involved, or "Not yet known".';
        }
        if (!in_array($input['risk'], ['low', 'high', 'unknown'], true)) {
            $errors['risk'] = 'Choose whether the incident is likely to harm traders.';
        }
        if (mb_strlen($input['actions_taken']) > 5000) {
            $errors['actions_taken'] = 'Keep this under 5,000 characters.';
        }
        if (!in_array($input['affected'], ['all', 'none'], true)) {
            $errors['affected'] = 'Choose who is affected. You can add single traders afterwards.';
        }
        if ($errors) {
            $this->renderIncidents($errors, $input, 422);
            return;
        }

        $adminId = (int) AdminAuth::id();
        $id = AdminData::recordIncident(
            $adminId,
            $input['title'],
            $input['what_happened'],
            $discovered,
            implode(',', $input['data']),
            $input['risk'],
            $input['actions_taken'],
            ''
        );
        if ($input['affected'] === 'all') {
            AdminData::addIncidentTraders($adminId, $id, null);
        }
        flash('success', 'The incident has been recorded. Work through the steps below.');
        redirect('admin/incidents/' . $id);
    }

    public function showIncident(array $params): void
    {
        $this->guard();
        $id = $this->routeId($params);
        $incident = $id === null ? null : AdminData::incident($id);
        if ($incident === null) {
            flash('error', 'That incident could not be found.');
            redirect('admin/incidents');
        }
        $this->renderIncident($incident);
    }

    public function updateIncident(array $params): void
    {
        $incident = $this->incidentForPost($params);
        $status = (string) ($_POST['status'] ?? '');
        $actions = trim((string) ($_POST['actions_taken'] ?? ''));
        $message = trim((string) ($_POST['trader_message'] ?? ($incident['trader_message'] ?? '')));
        if (!in_array($status, ['open', 'contained', 'closed'], true)
            || mb_strlen($actions) > 5000 || mb_strlen($message) > 2000) {
            flash('error', 'Check the status, and keep the notes under 5,000 and the trader message under 2,000 characters.');
            redirect('admin/incidents/' . (int) $incident['id']);
        }
        if ($status === 'closed' && !$this->isOwner()) {
            flash('error', 'Only the owner administrator can close an incident.');
            redirect('admin/incidents/' . (int) $incident['id']);
        }
        try {
            AdminData::updateIncident((int) AdminAuth::id(), (int) $incident['id'], $status, $actions, $message);
        } catch (\PDOException $exception) {
            flash('error', $this->procedureMessage($exception));
            redirect('admin/incidents/' . (int) $incident['id']);
        }
        flash('success', $status === 'closed' ? 'The incident has been closed.' : 'The incident has been updated.');
        redirect('admin/incidents/' . (int) $incident['id']);
    }

    public function addIncidentTraders(array $params): void
    {
        $incident = $this->incidentForPost($params);
        $id = (int) $incident['id'];
        $adminId = (int) AdminAuth::id();
        try {
            if (($_POST['all'] ?? '') === '1') {
                AdminData::addIncidentTraders($adminId, $id, null);
                flash('success', 'Every trader account has been added as affected.');
                redirect('admin/incidents/' . $id);
            }
            $emails = preg_split('/[\s,;]+/', strtolower((string) ($_POST['emails'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $emails = array_slice(array_unique($emails), 0, 200);
            $added = 0;
            $missing = [];
            foreach ($emails as $email) {
                $userId = AdminData::userIdByEmail($email);
                if ($userId === null) {
                    $missing[] = $email;
                    continue;
                }
                AdminData::addIncidentTraders($adminId, $id, $userId);
                $added++;
            }
        } catch (\PDOException $exception) {
            flash('error', $this->procedureMessage($exception));
            redirect('admin/incidents/' . $id);
        }
        if ($missing) {
            flash('error', 'No trader account uses: ' . implode(', ', array_slice($missing, 0, 5)) . (count($missing) > 5 ? ' and others' : '') . '.');
        }
        if ($added > 0) {
            flash('success', $added . ' trader account(s) added as affected.');
        } elseif (!$missing) {
            flash('error', 'Enter at least one trader email address.');
        }
        redirect('admin/incidents/' . $id);
    }

    public function recordCommissioner(array $params): void
    {
        $incident = $this->incidentForPost($params);
        $id = (int) $incident['id'];
        if (!$this->isOwner()) {
            flash('error', 'Only the owner administrator can record that the Commissioner was told.');
            redirect('admin/incidents/' . $id);
        }
        $when = $this->parseDateTime((string) ($_POST['notified_at'] ?? ''));
        $reference = trim((string) ($_POST['reference'] ?? ''));
        if ($when === null || mb_strlen($reference) > 120) {
            flash('error', 'Enter when the Commissioner was told (not in the future), and a reference of up to 120 characters.');
            redirect('admin/incidents/' . $id);
        }
        try {
            AdminData::recordCommissioner((int) AdminAuth::id(), $id, $when, $reference);
        } catch (\PDOException $exception) {
            flash('error', $this->procedureMessage($exception));
            redirect('admin/incidents/' . $id);
        }
        flash('success', 'The Commissioner notification has been recorded.');
        redirect('admin/incidents/' . $id);
    }

    /**
     * Tells every affected trader who has not been told yet. Each one gets the
     * notice in BizFlow when they next sign in, and also by email (verified
     * email) or SMS (verified phone). Owner only, with password and
     * authenticator code, because it messages traders.
     */
    public function notifyIncidentTraders(array $params): void
    {
        $incident = $this->incidentForPost($params);
        $id = (int) $incident['id'];
        if (!$this->isOwner()) {
            flash('error', 'Only the owner administrator can tell traders about an incident.');
            redirect('admin/incidents/' . $id);
        }
        if (trim((string) $incident['trader_message']) === '') {
            flash('error', 'Write the message for traders and save it first.');
            redirect('admin/incidents/' . $id);
        }
        if (!$this->verifySettingsCredentials(
            AdminAuth::user(),
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['code'] ?? '')
        )) {
            flash('error', 'The current password or authenticator code was not accepted. No trader was told.');
            redirect('admin/incidents/' . $id);
        }

        $adminId = (int) AdminAuth::id();
        $mailer = Mailer::fromConfig();
        $sms = Sms::fromConfig();
        $counts = ['email' => 0, 'sms' => 0, 'in_app' => 0];
        foreach (AdminData::incidentTraders($id) as $trader) {
            if ($trader['notified_at'] !== null) {
                continue;
            }
            $userId = (int) $trader['user_id'];
            $contact = AdminData::resetContact($userId);
            $channel = 'in_app';
            if ($contact !== null && !empty($contact['email_verified_at'])
                && $mailer->send(
                    (string) $contact['email'],
                    'BizFlow security notice: ' . $incident['title'],
                    $this->incidentEmail($incident, (string) $trader['name'])
                )) {
                $channel = 'email';
            } elseif ($contact !== null && !empty($contact['phone_verified_at']) && !empty($contact['phone'])
                && $sms->send(
                    (string) $contact['phone'],
                    'BizFlow security notice: ' . mb_substr((string) $incident['title'], 0, 60)
                        . '. Sign in to BizFlow to read what happened and what to do. We will never ask for your PIN or password.'
                )) {
                $channel = 'sms';
            }
            try {
                AdminData::markTraderNotified($adminId, $id, $userId, $channel);
                $counts[$channel]++;
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() !== '45000') {
                    throw $exception;
                }
            }
        }
        $total = array_sum($counts);
        flash('success', $total === 0
            ? 'Every affected trader had already been told.'
            : "{$total} trader(s) told: {$counts['email']} by email, {$counts['sms']} by SMS and "
                . "{$counts['in_app']} in BizFlow only. Every one of them sees the notice when they sign in.");
        redirect('admin/incidents/' . $id);
    }

    public function dashboardApi(): void
    {
        $this->guard(true);
        json($this->dashboardData());
    }

    public function usersApi(): void
    {
        $this->guard(true);
        json(AdminData::users(
            trim((string) ($_GET['q'] ?? '')),
            (string) ($_GET['status'] ?? ''),
            max(1, (int) ($_GET['page'] ?? 1))
        ));
    }

    public function setStatusApi(array $params): void
    {
        $this->guard(true);
        $this->requireApiCsrf();
        $userId = $this->routeId($params);
        $status = (string) ($_POST['status'] ?? '');
        if ($userId === null || AdminData::user($userId) === null
            || !in_array($status, ['active', 'suspended', 'deactivated'], true)) {
            json(['error' => 'Invalid account or status.'], 422);
        }
        AdminData::setStatus((int) AdminAuth::id(), $userId, $status);
        json(['ok' => true, 'status' => $status]);
    }

    public function resetPasswordApi(array $params): void
    {
        $this->guard(true);
        $this->requireApiCsrf();
        $userId = $this->routeId($params);
        if ($userId === null || AdminData::user($userId) === null) {
            json(['error' => 'Account not found.'], 404);
        }
        $result = $this->sendResetCode((int) AdminAuth::id(), $userId);
        if ($result === 'rate_limited') {
            json(['error' => 'A reset code was issued recently. Try again after one minute.'], 429);
        }
        if ($result === 'not_found') {
            json(['error' => 'Account not found.'], 404);
        }
        if ($result === 'no_verified_contact') {
            json(['error' => 'No verified reset contact is available.'], 409);
        }
        if ($result !== 'sent') {
            json(['error' => 'Reset code could not be delivered.'], 503);
        }
        json(['ok' => true]);
    }

    public function recoveryApi(): void
    {
        $this->guard(true);
        json(['requests' => AdminData::recovery((string) ($_GET['status'] ?? 'pending'))]);
    }

    public function resolveRecoveryApi(array $params): void
    {
        $this->guard(true);
        $this->requireApiCsrf();
        $requestId = $this->routeId($params);
        if ($requestId === null) {
            json(['error' => 'Invalid recovery request.'], 422);
        }
        AdminData::resolveRecovery((int) AdminAuth::id(), $requestId);
        json(['ok' => true]);
    }

    private function dashboardData(): array
    {
        return AdminData::dashboard() + [
            'incidents' => AdminData::incidentSummary(),
            'system' => [
                'database' => 'operational',
                'email' => Mailer::fromConfig()->isConfigured() ? 'configured' : 'not configured',
                'sms' => Sms::fromConfig()->isConfigured() ? 'configured' : 'not configured',
                'multi_factor_authentication' => 'required',
                'backup' => $this->lastBackup(),
            ],
        ];
    }

    /**
     * When bin/backup-db.php last saved a copy of the database. Reads only the
     * file names and dates in storage/backups, never the backup contents.
     *
     * @return array{at: ?string, days: ?int}
     */
    private function lastBackup(): array
    {
        $files = glob(BASE_DIR . '/storage/backups/bizflow-*.sql') ?: [];
        $latest = 0;
        foreach ($files as $file) {
            $latest = max($latest, (int) filemtime($file));
        }
        if ($latest === 0) {
            return ['at' => null, 'days' => null];
        }
        return [
            'at' => date('Y-m-d H:i', $latest),
            'days' => (int) floor((time() - $latest) / 86400),
        ];
    }

    private function renderIncidents(array $errors = [], array $old = [], int $status = 200): void
    {
        $tab = (string) ($_GET['tab'] ?? 'active');
        $tab = in_array($tab, ['active', 'closed', 'all'], true) ? $tab : 'active';
        view('admin/incidents', [
            'title' => 'Security incidents, BizFlow',
            'incidents' => AdminData::incidents($tab === 'all' ? '' : $tab),
            'tab' => $tab,
            'errors' => $errors,
            'old' => $old,
        ], $status, 'layout-admin');
    }

    private function renderIncident(array $incident): void
    {
        header('Cache-Control: private, no-store');
        view('admin/incident', [
            'title' => 'Incident #' . (int) $incident['id'] . ', BizFlow',
            'incident' => $incident,
            'traders' => AdminData::incidentTraders((int) $incident['id']),
            'is_owner' => $this->isOwner(),
        ], 200, 'layout-admin');
    }

    /** Guard, CSRF and route checks shared by every incident form. */
    private function incidentForPost(array $params): array
    {
        $this->guard();
        $id = $this->routeId($params);
        if (!$this->csrfValid()) {
            flash('error', 'Your session expired. Please try again.');
            redirect($id === null ? 'admin/incidents' : 'admin/incidents/' . $id);
        }
        $incident = $id === null ? null : AdminData::incident($id);
        if ($incident === null) {
            flash('error', 'That incident could not be found.');
            redirect('admin/incidents');
        }
        if ($incident['status'] === 'closed') {
            flash('error', 'This incident is closed and can no longer be changed.');
            redirect('admin/incidents/' . $id);
        }
        return $incident;
    }

    /** A date and time from a datetime-local field, as Y-m-d H:i:s, or null if invalid or in the future. */
    private function parseDateTime(string $value): ?string
    {
        $date = \DateTime::createFromFormat('Y-m-d\TH:i', $value);
        if ($date === false || $date->format('Y-m-d\TH:i') !== $value || $date->getTimestamp() > time() + 300) {
            return null;
        }
        return $date->format('Y-m-d H:i:s');
    }

    /** The reason a database procedure refused an action, for an error message. */
    private function procedureMessage(\PDOException $exception): string
    {
        if ((string) $exception->getCode() !== '45000') {
            throw $exception;
        }
        $text = preg_match('/1644 (.+)$/', $exception->getMessage(), $m) ? $m[1] : 'The change was refused.';
        return rtrim($text, '.') . '.';
    }

    private function incidentEmail(array $incident, string $name): string
    {
        return "Dear {$name},\n\n"
            . "We are writing to tell you about a security incident at BizFlow that affects your account.\n\n"
            . trim((string) $incident['trader_message']) . "\n\n"
            . 'We found the problem on ' . date('j F Y', strtotime((string) $incident['discovered_at'])) . ".\n"
            . "You will also see this notice in BizFlow when you next sign in.\n\n"
            . "BizFlow will never ask for your mobile money PIN or your password. If anyone asks for them in BizFlow's name, do not give them.\n\n"
            . 'Read how BizFlow protects your information: ' . url('privacy');
    }

    private function renderSettings(array $errors = [], ?array $createdCoAdmin = null, int $status = 200): void
    {
        header('Cache-Control: private, no-store');
        view('admin/settings', [
            'title' => 'Administrator settings, BizFlow',
            'admin' => AdminAuth::user(),
            'is_owner' => $this->isOwner(),
            'administrators' => AdminData::administrators(),
            'errors' => $errors,
            'created_coadmin' => $createdCoAdmin,
        ], $status, 'layout-admin');
    }

    private function verifySettingsCredentials(?array $admin, string $password, string $code): bool
    {
        if ($admin === null) {
            return false;
        }
        $email = (string) $admin['email'];
        if (AdminData::failedLoginCount($email) >= 5) {
            return false;
        }
        $account = AdminData::loginAccount($email);
        $code = preg_replace('/\s+/', '', $code);
        if ($account === null || (int) $account['id'] !== (int) $admin['id']
            || (int) $account['active'] !== 1
            || !password_verify($password, (string) $account['password_hash'])
            || !is_string($code)
            || !AdminTotp::verify((string) $account['mfa_secret'], $code)) {
            AdminData::recordFailedLogin($email);
            return false;
        }
        AdminData::clearFailedLoginAttempts($email);
        return true;
    }

    private function isAdminEmailConflict(\PDOException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            || ((string) $exception->getCode() === '45000'
                && str_contains($exception->getMessage(), 'Administrator email already in use'));
    }

    private function sendResetCode(int $adminId, int $userId): string
    {
        $user = AdminData::user($userId);
        if ($user === null) {
            return 'not_found';
        }
        $contact = AdminData::resetContact($userId);
        if ($contact === null) {
            return 'not_found';
        }
        $viaEmail = !empty($contact['email_verified_at']);
        $viaPhone = !$viaEmail && !empty($contact['phone_verified_at']) && !empty($contact['phone']);
        if (!$viaEmail && !$viaPhone) {
            return 'no_verified_contact';
        }
        $mailer = Mailer::fromConfig();
        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        try {
            AdminData::issuePasswordReset($adminId, $userId, password_hash($code, PASSWORD_DEFAULT));
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '45000'
                && str_contains($exception->getMessage(), 'Password reset limit reached')) {
                return 'rate_limited';
            }
            throw $exception;
        }
        $message = "A BizFlow administrator requested a password reset for your account.\n\n"
                . "Your one-time code is {$code}. It expires in 10 minutes and can be used once.\n"
                . "Open " . url('reset-password/support') . " and enter your account email to use the code.\n"
                . "If you did not request this, do not share the code and contact support.";
        $sent = $viaEmail
            ? $mailer->send((string) $contact['email'], 'Your BizFlow password reset code', $message)
            : Sms::fromConfig()->send((string) $contact['phone'], $message);
        if (!$sent) {
            AdminData::revokePasswordResets($adminId, $userId);
        }
        return $sent ? 'sent' : 'delivery_failed';
    }

    private function pendingAdminId(): ?int
    {
        $id = (int) ($_SESSION['admin_mfa_pending'] ?? 0);
        if ($id < 1 || (int) ($_SESSION['admin_mfa_until'] ?? 0) < time()) {
            unset($_SESSION['admin_mfa_pending'], $_SESSION['admin_mfa_email'], $_SESSION['admin_mfa_until']);
            return null;
        }
        return $id;
    }

    private function routeId(array $params): ?int
    {
        $value = (string) ($params['id'] ?? '');
        if (!preg_match('/^[1-9]\d{0,9}$/', $value)) {
            return null;
        }
        return (int) $value;
    }

    private function isOwner(): bool
    {
        return (AdminAuth::user()['role'] ?? '') === 'owner';
    }

    /** Adding, deactivating and reactivating administrators is for the owner only. */
    private function requireOwner(): void
    {
        if (!$this->isOwner()) {
            flash('error', 'Only the owner administrator can add or change co-admins.');
            redirect('admin/settings');
        }
    }

    private function csrfValid(): bool
    {
        return csrf_verify($_POST['_csrf'] ?? null);
    }

    private function requireApiCsrf(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null))) {
            json(['error' => 'Invalid CSRF token.'], 419);
        }
    }

    private function guard(bool $api = false): void
    {
        if (AdminAuth::check() && AdminAuth::user() !== null) {
            return;
        }
        if ($api) {
            json(['error' => 'Administrator access required.'], Auth::check() ? 403 : 401);
        }
        if (Auth::check()) {
            http_response_code(403);
            view('admin/forbidden', ['title' => 'Access denied, BizFlow'], 403, 'layout-admin');
            exit;
        }
        remember_intended('admin');
        redirect('admin/login');
    }
}
