<?php
/**
 * Global helper functions used across controllers and views.
 */

declare(strict_types=1);

/** Escape a value for safe HTML output. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format an amount as Zambian Kwacha, e.g. 1420.5 => "K 1,420.50". */
function money($amount): string
{
    // Negative amounts read "- K 251.10" (not "K -251.10"), the same as the
    // rest of BizFlow. Rounding first stops a tiny "-0.00" from appearing.
    $value = round((float) $amount, 2);
    return ($value < 0 ? '- ' : '') . 'K ' . number_format(abs($value), 2);
}

/** Return " is-active" when $path matches the current request path (for nav). */
function nav_active(string $path): string
{
    $current = '/' . trim(str_replace(BASE_PATH, '', parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');
    $target = '/' . trim($path, '/');
    // Sub-pages (e.g. /reports/profit-loss) keep their section highlighted.
    return ($current === $target || str_starts_with($current, $target . '/')) ? ' is-active' : '';
}

/** Build an absolute URL/path within the app, honouring the base path. */
function url(string $path = ''): string
{
    $path = '/' . ltrim($path, '/');
    return (BASE_PATH === '' ? '' : BASE_PATH) . ($path === '/' ? '/' : rtrim($path, '/'));
}

/**
 * URL for a static asset with a version stamp (file modified time), so
 * browsers fetch the new copy whenever the file changes instead of a stale
 * cached one.
 */
function asset(string $path): string
{
    $file = BASE_DIR . '/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;
    return url($path) . ($v ? '?v=' . $v : '');
}

/**
 * srcset for an image that also has a smaller phone-sized copy saved next to
 * it as "<name>-<width>.<ext>" (e.g. hero-1.jpg + hero-1-900.jpg), so phones
 * download the small one. Returns '' when there is no small copy.
 */
function asset_srcset(string $path, int $smallWidth): string
{
    $ext = pathinfo($path, PATHINFO_EXTENSION);
    $small = substr($path, 0, -strlen($ext) - 1) . '-' . $smallWidth . '.' . $ext;
    $size = @getimagesize(BASE_DIR . '/' . $path);
    if (!is_file(BASE_DIR . '/' . $small) || !$size) {
        return '';
    }
    return asset($small) . ' ' . $smallWidth . 'w, ' . asset($path) . ' ' . (int) $size[0] . 'w';
}

/** Send a redirect to an in-app path and stop execution. */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Render a view file with data, wrapped in a layout.
 * $layout defaults to the public 'layout'; pass 'layout-app' for the
 * authenticated (sidebar) shell.
 */
function view(string $name, array $data = [], int $status = 200, string $layout = 'layout'): void
{
    http_response_code($status);
    $data['__view'] = $name;
    extract($data, EXTR_SKIP);
    $contentFile = BASE_DIR . '/views/' . $name . '.php';
    if (!is_file($contentFile)) {
        throw new RuntimeException("View not found: {$name}");
    }
    // Capture the view into $content, then render the layout around it.
    ob_start();
    require $contentFile;
    $content = ob_get_clean();
    require BASE_DIR . '/views/' . $layout . '.php';
}

/** Render an authenticated page inside the app (sidebar) layout. */
function view_app(string $name, array $data = [], int $status = 200): void
{
    view($name, $data, $status, 'layout-app');
}

/** Render a JSON response and stop. */
function json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/* ----------------------------------------------------------------------- */
/* CSRF protection                                                          */
/* ----------------------------------------------------------------------- */

/** Get (or lazily create) the CSRF token for this session. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Hidden input field carrying the CSRF token, for use inside <form>. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Verify a submitted CSRF token in constant time. */
function csrf_verify(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

/* ----------------------------------------------------------------------- */
/* Flash messages & old input (survive one redirect)                        */
/* ----------------------------------------------------------------------- */

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    $val = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $val;
}

function old(string $key, string $default = ''): string
{
    return (string) ($_SESSION['_old'][$key] ?? $default);
}

function set_old(array $input): void
{
    // Never echo passwords back into the form.
    unset($input['password'], $input['password_confirm'], $input['_csrf']);
    $_SESSION['_old'] = $input;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

/* ----------------------------------------------------------------------- */
/* Misc                                                                     */
/* ----------------------------------------------------------------------- */

/** True when the current request expects JSON (API call). */
function wants_json(): bool
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return str_contains($uri, '/api/') || str_contains($accept, 'application/json');
}

/* ----------------------------------------------------------------------- */
/* Authentication guards                                                    */
/* ----------------------------------------------------------------------- */

/** The currently logged-in user record, or null. */
function current_user(): ?array
{
    return \App\Auth::user();
}

/** Redirect guests to the login page. Use at the top of protected routes. */
function require_auth(): void
{
    if (!\App\Auth::check()) {
        flash('error', 'Please sign in to continue.');
        redirect('login');
    }
    // Touch user() so a stale session (deleted account) is cleared early.
    if (current_user() === null) {
        redirect('login');
    }
}

/** Redirect already-authenticated users away from guest-only pages. */
function require_guest(): void
{
    if (\App\Auth::check()) {
        redirect('dashboard');
    }
}

/**
 * Verify the submitted CSRF token; on failure, flash an error and redirect back
 * to $backTo (an in-app path). Returns normally when the token is valid.
 */
function require_csrf(string $backTo): void
{
    if (!csrf_verify($_POST['_csrf'] ?? null)) {
        flash('error', 'Your session expired. Please try again.');
        redirect($backTo);
    }
}
