<?php
/**
 * Front controller, the single entry point for every request.
 * All web-server rewrites (.htaccess) route here. It bootstraps the app,
 * registers routes and dispatches, with centralised error handling.
 */

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

use App\Router;
use App\Controllers\HomeController;
use App\Controllers\HealthController;
use App\Controllers\AuthController;
use App\Controllers\PasswordResetController;
use App\Controllers\DashboardController;
use App\Controllers\TransactionController;
use App\Controllers\ReportController;
use App\Controllers\StatementController;
use App\Controllers\MarketingController;
use App\Controllers\ProfileController;
use App\Controllers\AdminController;
use App\Controllers\AccountRecoveryController;
use App\Controllers\SecurityNoticeController;
use App\Controllers\TermsController;

$router = new Router();

// ----- Public pages -----
$home = new HomeController();
$router->get('/', [$home, 'landing']);
$router->get('/privacy', [$home, 'privacy']);
$router->get('/terms', [$home, 'terms']);
$router->get('/terms/accept', [new TermsController(), 'show']);
$router->post('/terms/accept', [new TermsController(), 'accept']);

// ----- Health check (JSON) -----
$router->get('/api/health', [new HealthController(), 'index']);

// ----- Authentication -----
$auth = new AuthController();
$router->get('/register', [$auth, 'showRegister']);
$router->post('/register', [$auth, 'register']);
$router->get('/register/contact', [$auth, 'showContact']);
$router->post('/register/contact', [$auth, 'sendSignupCode']);
$router->get('/register/verify', [$auth, 'showVerify']);
$router->post('/register/verify', [$auth, 'verifySignup']);
$router->post('/register/resend', [$auth, 'resendSignupCode']);
$router->get('/login', [$auth, 'showLogin']);
$router->post('/login', [$auth, 'login']);
$router->post('/logout', [$auth, 'logout']);
$recovery = new AccountRecoveryController();
$router->get('/account-recovery', [$recovery, 'show']);
$router->post('/account-recovery', [$recovery, 'request']);

// ----- Administrator area (separate identity and restricted DB access) -----
$admin = new AdminController();
$router->get('/admin/login', [$admin, 'showLogin']);
$router->post('/admin/login', [$admin, 'login']);
$router->post('/admin/logout', [$admin, 'logout']);
$router->get('/admin', [$admin, 'dashboard']);
$router->get('/admin/settings', [$admin, 'settings']);
$router->post('/admin/settings/profile', [$admin, 'updateSettingsProfile']);
$router->post('/admin/settings/password', [$admin, 'changeSettingsPassword']);
$router->post('/admin/settings/co-admins', [$admin, 'createCoAdmin']);
$router->post('/admin/settings/co-admins/{id}/deactivate', [$admin, 'deactivateCoAdmin']);
$router->post('/admin/settings/co-admins/{id}/reactivate', [$admin, 'reactivateCoAdmin']);
$router->get('/admin/users', [$admin, 'users']);
$router->post('/admin/users/{id}/status', [$admin, 'setStatus']);
$router->post('/admin/users/{id}/reset-password', [$admin, 'resetPassword']);
$router->get('/admin/recovery', [$admin, 'recovery']);
$router->post('/admin/recovery/{id}/resolve', [$admin, 'resolveRecovery']);
$router->get('/admin/audit', [$admin, 'audit']);
$router->get('/admin/incidents', [$admin, 'incidents']);
$router->post('/admin/incidents', [$admin, 'recordIncident']);
$router->get('/admin/incidents/{id}', [$admin, 'showIncident']);
$router->post('/admin/incidents/{id}/update', [$admin, 'updateIncident']);
$router->post('/admin/incidents/{id}/traders', [$admin, 'addIncidentTraders']);
$router->post('/admin/incidents/{id}/commissioner', [$admin, 'recordCommissioner']);
$router->post('/admin/incidents/{id}/notify', [$admin, 'notifyIncidentTraders']);
$router->get('/api/admin/dashboard', [$admin, 'dashboardApi']);
$router->get('/api/admin/users', [$admin, 'usersApi']);
$router->post('/api/admin/users/{id}/status', [$admin, 'setStatusApi']);
$router->post('/api/admin/users/{id}/reset-password', [$admin, 'resetPasswordApi']);
$router->get('/api/admin/recovery', [$admin, 'recoveryApi']);
$router->post('/api/admin/recovery/{id}/resolve', [$admin, 'resolveRecoveryApi']);

// ----- Forgot password: a 4-digit code by email -----
$reset = new PasswordResetController();
$router->get('/forgot-password', [$reset, 'showForgot']);
$router->post('/forgot-password', [$reset, 'sendCode']);
$router->get('/reset-password', [$reset, 'showCode']);
$router->post('/reset-password', [$reset, 'verifyCode']);
$router->get('/reset-password/support', [$reset, 'showSupportCode']);
$router->post('/reset-password/support', [$reset, 'beginSupportCode']);
$router->get('/reset-password/new', [$reset, 'showNew']);
$router->post('/reset-password/new', [$reset, 'saveNew']);

// ----- Protected area -----
$dash = new DashboardController();
$router->get('/dashboard', [$dash, 'index']);
$router->post('/dashboard/unlock', [$dash, 'unlock']);
$router->get('/dashboard/amounts', [$dash, 'amounts']);

// ----- Transactions (Phase 4, full CRUD) -----
$txn = new TransactionController();
$router->get('/transactions', [$txn, 'index']);
$router->get('/transactions/create', [$txn, 'create']);
$router->get('/transactions/import', [$txn, 'importForm']);          // old address -> photos
$router->get('/transactions/upload-photos', [$txn, 'uploadPhotos']);
$router->get('/transactions/upload-pdf', [$txn, 'uploadPdf']);
$router->post('/transactions', [$txn, 'store']);
$router->post('/transactions/import', [$txn, 'importSave']);
$router->post('/transactions/sync', [$txn, 'sync']);
$router->get('/api/csrf', [$txn, 'csrfToken']);
$router->get('/transactions/{id}/edit', [$txn, 'edit']);
$router->post('/transactions/{id}/update', [$txn, 'update']);
$router->post('/transactions/{id}/delete', [$txn, 'destroy']);

// ----- Old Statement address: now the Statement tab of Reports -----
$router->get('/statement', static function (): void {
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    redirect('reports/statement' . ($qs !== '' ? '?' . $qs : ''));
});

// ----- Financial reports (Phase 5) -----
$reports = new ReportController();
$router->get('/reports', [$reports, 'index']);
$router->get('/reports/profit-loss', [$reports, 'profitLoss']);
$router->get('/reports/statement', [new StatementController(), 'index']);
// PDF downloads of each Reports tab (same period / month as the tab).
$router->get('/reports/pdf', [$reports, 'summaryPdf']);
$router->get('/reports/statement/pdf', [new StatementController(), 'pdf']);
$router->get('/reports/profit-loss/pdf', [$reports, 'profitLossPdf']);

// ----- Marketing guidance (Phase 6) -----
$marketing = new MarketingController();
$router->get('/marketing', [$marketing, 'index']);

// ----- Account profile -----
$profile = new ProfileController();
$router->get('/profile', [$profile, 'edit']);
$router->post('/profile/update', [$profile, 'update']);
$router->get('/profile/password', [$profile, 'passwordForm']);
$router->post('/profile/password', [$profile, 'changePassword']);
$router->get('/profile/delete', [$profile, 'deleteForm']);
$router->post('/profile/delete', [$profile, 'destroy']);

// ----- Security notices (trader marks a breach notice as read) -----
$router->post('/security-notices/{id}/read', [new SecurityNoticeController(), 'markRead']);

// ----- 404 -----
$router->setNotFound(function (): void {
    if (wants_json()) {
        json(['error' => 'Not found'], 404);
    }
    view('errors/404', ['title' => 'Page not found'], 404);
});

// ----- Dispatch with top-level error handling -----
try {
    $router->dispatch(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_SERVER['REQUEST_URI'] ?? '/'
    );
} catch (\Throwable $ex) {
    error_log('[BizFlow] ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());

    $debug = (bool) ($GLOBALS['config']['app']['debug'] ?? false);
    if (wants_json()) {
        json([
            'error' => 'Internal server error',
            'detail' => $debug ? $ex->getMessage() : null,
        ], 500);
    }
    view('errors/500', [
        'title'   => 'Something went wrong',
        'message' => $debug ? $ex->getMessage() : 'An unexpected error occurred.',
        'trace'   => $debug ? $ex->getTraceAsString() : null,
    ], 500);
}
