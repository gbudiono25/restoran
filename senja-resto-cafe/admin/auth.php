<?php
/**
 * ============================================================================
 * Senja Resto & Café - Admin Authentication & CSRF Protection
 * ============================================================================
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/backend-php/bootstrap.php';

if (!function_exists('senja_admin_start_session')) {
    function senja_admin_start_session(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        session_name('SENJA_ADMIN_SESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        session_start();
    }
}

if (!function_exists('senja_admin_is_configured')) {
    function senja_admin_is_configured(array $config): bool {
        $hash = trim((string)($config['admin']['password_hash'] ?? ''));
        $user = trim((string)($config['admin']['username'] ?? ''));
        return $user !== '' && strlen($hash) >= 20 && strpos($hash, '$') === 0;
    }
}

if (!function_exists('senja_admin_is_logged_in')) {
    function senja_admin_is_logged_in(): bool {
        senja_admin_start_session();
        return !empty($_SESSION['senja_admin_logged_in']) && !empty($_SESSION['senja_admin_user']);
    }
}

if (!function_exists('senja_admin_current_user')) {
    function senja_admin_current_user(): string {
        senja_admin_start_session();
        return (string)($_SESSION['senja_admin_user'] ?? '');
    }
}

if (!function_exists('senja_admin_sanitize_next_url')) {
    function senja_admin_sanitize_next_url(string $rawNext): string {
        $next = trim($rawNext);
        if ($next === '') {
            return 'index.php';
        }
        // Hanya izinkan target relatif di dalam folder admin (cegah open redirect)
        if (preg_match('/^(index\.php|order-detail\.php)(\?[a-zA-Z0-9_\-=&%]+)?$/', $next)) {
            return $next;
        }
        return 'index.php';
    }
}

if (!function_exists('senja_admin_require_login')) {
    function senja_admin_require_login(): void {
        if (senja_admin_is_logged_in()) {
            return;
        }

        $scriptName = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        $queryString = (string)($_SERVER['QUERY_STRING'] ?? '');
        $nextTarget = $scriptName . ($queryString !== '' ? '?' . $queryString : '');
        $safeNext = senja_admin_sanitize_next_url($nextTarget);

        header('Location: login.php?next=' . rawurlencode($safeNext));
        exit;
    }
}

if (!function_exists('senja_admin_attempt_login')) {
    function senja_admin_attempt_login(array $config, string $username, string $password): bool {
        if (!senja_admin_is_configured($config)) {
            return false;
        }

        $expectedUser = (string)$config['admin']['username'];
        $expectedHash = (string)$config['admin']['password_hash'];

        if (!hash_equals($expectedUser, trim($username))) {
            return false;
        }

        if (!password_verify($password, $expectedHash)) {
            return false;
        }

        senja_admin_start_session();
        session_regenerate_id(true);
        $_SESSION['senja_admin_logged_in'] = true;
        $_SESSION['senja_admin_user'] = $expectedUser;
        $_SESSION['senja_admin_csrf'] = bin2hex(random_bytes(32));
        return true;
    }
}

if (!function_exists('senja_admin_logout')) {
    function senja_admin_logout(): void {
        senja_admin_start_session();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}

if (!function_exists('senja_admin_csrf_token')) {
    function senja_admin_csrf_token(): string {
        senja_admin_start_session();
        if (empty($_SESSION['senja_admin_csrf'])) {
            $_SESSION['senja_admin_csrf'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['senja_admin_csrf'];
    }
}

if (!function_exists('senja_admin_verify_csrf')) {
    function senja_admin_verify_csrf(?string $submittedToken): bool {
        senja_admin_start_session();
        $sessionToken = (string)($_SESSION['senja_admin_csrf'] ?? '');
        if ($sessionToken === '' || !$submittedToken) {
            return false;
        }
        return hash_equals($sessionToken, $submittedToken);
    }
}
