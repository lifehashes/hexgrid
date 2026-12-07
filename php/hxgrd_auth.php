<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Adjust relative depth if hxgrd_auth.php sits one level deeper or shallower than the shared login script
$dbConfPath = __DIR__ . '/../../../priv/db_conf_laniakea.php';
require_once $dbConfPath;

function hxgrd_sanitize_return_path(?string $candidate, string $fallback = '../hexgrid.php'): string {
    if (!$candidate) {
        return $fallback;
    }

    $path = trim($candidate);
    if (
        $path === '' ||
        str_starts_with($path, 'http://') ||
        str_starts_with($path, 'https://') ||
        str_starts_with($path, '//') ||
        str_contains($path, "\r") ||
        str_contains($path, "\n")
    ) {
        return $fallback;
    }

    // If a bare relative page name (e.g. "hexgrid.php") is passed for a redirect issued from /php/,
    // step up one directory unless it already starts with "/", ".", or "php/".
    if (
        !str_starts_with($path, '/') &&
        !str_starts_with($path, '.') &&
        !str_starts_with($path, 'php/')
    ) {
        $path = '../' . $path;
    }

    return $path;
}

function hxgrd_login_page_url(string $returnTarget = 'hexgrid_wired.php'): string {
    $safeReturn = hxgrd_sanitize_return_path($returnTarget, 'hexgrid_wired.php');
    // Adjust if index.php is at a different relative depth from ChronoHex's root
    return 'index.php?return=' . rawurlencode($safeReturn);
}

function hxgrd_get_auth_state(string $defaultReturn = 'hexgrid_wired.php'): array {
    $authenticated = !empty($_SESSION['user_id']) && !empty($_SESSION['username']);
    $returnTarget = hxgrd_sanitize_return_path($_GET['return'] ?? null, $defaultReturn);

    if (!$authenticated) {
        $_SESSION['hxgrd_return_to'] = $returnTarget;
    }

    return [
        'authenticated' => $authenticated,
        'user_id'       => $authenticated ? (int) $_SESSION['user_id'] : null,
        'username'      => $authenticated ? (string) $_SESSION['username'] : null,
        'login_url'     => hxgrd_login_page_url($returnTarget),
        'return_to'     => $returnTarget
    ];
}

function hxgrd_require_session_json(): array {
    if (empty($_SESSION['user_id']) || empty($_SESSION['username'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'    => false,
            'error' => 'AUTHENTICATION_REQUIRED'
        ]);
        exit;
    }

    return [
        'id'       => (int) $_SESSION['user_id'],
        'username' => (string) $_SESSION['username']
    ];
}

function hxgrd_log_visit_if_authenticated(PDO $pdo, string $siteToken = 'CHRONOHEX'): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['username'])) {
        return;
    }

    $token = strtoupper(substr(preg_replace('/[^A-Za-z0-9_-]/', '', $siteToken), 0, 8));
    if ($token === '') {
        $token = 'CHRONOHEX';
    }

    $sessionKey = 'has_logged_' . $token;
    if (!empty($_SESSION[$sessionKey])) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO page_visits (site_token, operator_id, username) VALUES (?, ?, ?)'
        );
        $stmt->execute([
            $token,
            $_SESSION['user_id'],
            $_SESSION['username']
        ]);
        $_SESSION[$sessionKey] = true;
    } catch (Throwable $e) {
        // Fail silently
    }
}

function hxgrd_handle_login_post(PDO $pdo, string $fallbackRedirect = '../hexgrid.php', string $loginRedirect = '../index.php'): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . $loginRedirect);
        exit;
    }

    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';
    $relayTo    = hxgrd_sanitize_return_path(
        $_POST['return'] ?? $_SESSION['hxgrd_return_to'] ?? null,
        ''
    );

    $loginErrorTarget = $loginRedirect;
    if ($relayTo !== '') {
        $sep = str_contains($loginRedirect, '?') ? '&' : '?';
        $loginErrorTarget = $loginRedirect . $sep . 'return=' . rawurlencode($relayTo);
    }

    if ($identifier === '' || $password === '') {
        $_SESSION['auth_error'] = 'IDENTITY_AND_PASSKEY_REQUIRED';
        header('Location: ' . $loginErrorTarget);
        exit;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, username, password_hash, is_active FROM users WHERE username = ? OR email = ?'
        );
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ((int) $user['is_active'] !== 1) {
                $_SESSION['auth_error'] = 'IDENTITY_PENDING_ACTIVATION // CHECK_COMM_INBOX';
                header('Location: ' . $loginErrorTarget);
                exit;
            }

            session_regenerate_id(true);
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['username'] = $user['username'];

            unset($_SESSION['hxgrd_return_to']);

            if ($relayTo !== '') {
                header('Location: ' . $relayTo);
                exit;
            }

            header('Location: ' . $fallbackRedirect);
            exit;
        }

        $_SESSION['auth_error'] = 'INVALID_OPERATOR_CREDENTIALS';
        header('Location: ' . $loginErrorTarget);
        exit;
    } catch (\PDOException $e) {
        $_SESSION['auth_error'] = 'SECURE_GATEWAY_TIMEOUT';
        header('Location: ' . $loginErrorTarget);
        exit;
    }
}

function hxgrd_handle_logout(string $redirectTo = '../hexgrid.php'): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
    header('Location: ' . $redirectTo);
    exit;
}

// If this file is invoked directly as a POST endpoint (e.g. form action="php/hxgrd_auth.php")
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    if (($_GET['action'] ?? $_POST['action'] ?? '') === 'logout') {
        hxgrd_handle_logout('../hexgrid.php');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        hxgrd_handle_login_post($pdo);
    }
}