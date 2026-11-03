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

$router = new Router();

// ----- Public pages -----
$home = new HomeController();
$router->get('/', [$home, 'landing']);
$router->get('/privacy', [$home, 'privacy']);
$router->get('/terms', [$home, 'terms']);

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

// ----- Forgot password: a 4-digit code by email -----
$reset = new PasswordResetController();
$router->get('/forgot-password', [$reset, 'showForgot']);
$router->post('/forgot-password', [$reset, 'sendCode']);
$router->get('/reset-password', [$reset, 'showCode']);
$router->post('/reset-password', [$reset, 'verifyCode']);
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
