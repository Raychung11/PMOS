<?php
// ============================================================
// BuildingOps — Session & Auth Helper
// ============================================================
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Require user to be logged in. Redirect to login if not.
 * Optionally restrict to specific roles.
 */
function requireLogin(array $allowedRoles = []): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . getLoginUrl());
        exit;
    }
    if (!empty($allowedRoles) && !in_array($_SESSION['role'], $allowedRoles)) {
        header('Location: ' . getDashboardUrl());
        exit;
    }
    // Session expiry check
    if (!empty($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_LIFETIME) {
        session_unset();
        session_destroy();
        header('Location: ' . getLoginUrl() . '?expired=1');
        exit;
    }
    $_SESSION['last_activity'] = time();
}

function getLoginUrl(): string {
    $base = rtrim(APP_URL, '/');
    return $base . '/login.php';
}

function getDashboardUrl(): string {
    $role = $_SESSION['role'] ?? '';
    $base = rtrim(APP_URL, '/');
    return match($role) {
        'resident'   => $base . '/resident/dashboard.php',
        'guard'      => $base . '/guard/dashboard.php',
        'manager'    => $base . '/manager/dashboard.php',
        'jmb'        => $base . '/jmb/dashboard.php',
        'superadmin' => $base . '/manager/dashboard.php',
        default      => $base . '/login.php',
    };
}

function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function currentUserId(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

function currentUserRole(): string {
    return $_SESSION['role'] ?? '';
}

function currentPropertyId(): int {
    return (int)($_SESSION['property_id'] ?? 0);
}

function currentUnitId(): ?int {
    return isset($_SESSION['unit_id']) ? (int)$_SESSION['unit_id'] : null;
}

function currentUserName(): string {
    return $_SESSION['full_name'] ?? 'User';
}

function isManager(): bool {
    return in_array(currentUserRole(), ['manager', 'superadmin']);
}

function isGuard(): bool {
    return currentUserRole() === 'guard';
}

function isResident(): bool {
    return currentUserRole() === 'resident';
}

/**
 * Flash message helpers
 */
function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * CSRF token
 */
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token = null): void {
    // Pass an explicit token for JSON/API requests where $_POST is empty.
    $token = $token ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

/**
 * Sanitise input
 */
function clean(string $val): string {
    return htmlspecialchars(trim($val), ENT_QUOTES, 'UTF-8');
}

function cleanInt(?string $val): int {
    return (int) preg_replace('/[^0-9]/', '', $val ?? '');
}
