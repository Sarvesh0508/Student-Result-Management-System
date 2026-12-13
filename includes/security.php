<?php
/**
 * Core Security Helpers for ScoreHive
 *
 * Provides:
 * - HTTP security headers
 * - Output escaping & URL redirect validation
 * - CSRF token generation & verification
 * - Secure session initialization, timeout, regeneration & logout
 * - Role-based access control (RBAC) backed by DB verification
 * - Password & security-answer hashing with seamless legacy migration
 */

if (!function_exists('is_https_request')) {
    function is_https_request(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        $appUrl = env_val('APP_URL', '');
        return $appUrl !== null && str_starts_with(strtolower($appUrl), 'https://');
    }
}

if (!function_exists('apply_security_headers')) {
    function apply_security_headers(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header(
            "Content-Security-Policy: default-src 'self'; " .
            "script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; " .
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
            "font-src 'self' https://fonts.gstatic.com data:; " .
            "img-src 'self' data:; " .
            "connect-src 'self'; " .
            "frame-ancestors 'self';"
        );
        if (is_https_request()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('safe_redirect')) {
    function safe_redirect(string $path): void
    {
        // Only allow relative paths within the application (no scheme, no protocol-relative //)
        $clean = str_replace(["\r", "\n"], '', trim($path));
        if ($clean === '' || str_starts_with($clean, '//') || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $clean)) {
            $clean = 'index.php';
        }
        header('Location: ' . $clean);
        exit();
    }
}

if (!function_exists('init_secure_session')) {
    function init_secure_session(?mysqli $conn = null): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        apply_security_headers();

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $ttl = (int)(env_val('SESSION_TIMEOUT', '1800') ?? 1800);
        if ($ttl < 300) {
            $ttl = 300;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string)max($ttl, 3600));

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => is_https_request(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        // Use database-backed sessions on production/container deployments when table exists
        $driver = strtolower(env_val('SESSION_DRIVER', 'auto') ?? 'auto');
        if ($conn instanceof mysqli && $driver !== 'files') {
            try {
                $check = $conn->query("SHOW TABLES LIKE 'user_sessions'");
                if ($check && $check->num_rows > 0) {
                    $handler = new ScoreHiveSessionHandler($conn, max($ttl, 3600));
                    session_set_save_handler($handler, true);
                }
            } catch (Throwable $e) {
                error_log('Database session handler fallback to files: ' . $e->getMessage());
            }
        }

        session_start();

        // Enforce idle timeout for authenticated sessions
        if (!empty($_SESSION['user_id']) && isset($_SESSION['last_activity'])) {
            if ((time() - (int)$_SESSION['last_activity']) > $ttl) {
                $role = $_SESSION['role'] ?? '';
                logout_user_session();
                // Re-start clean session so login page can show CSRF token
                session_start();
                $_SESSION['flash_timeout'] = true;
                if ($role === 'teacher' || $role === 'admin') {
                    // Only redirect if we are currently inside a protected teacher page
                    $script = $_SERVER['SCRIPT_NAME'] ?? '';
                    if (str_contains($script, '/teacher/') && !str_ends_with($script, '/teacher/login.php')) {
                        $depth = substr_count(trim(dirname($script), '/'), '/');
                        // Caller require_role will handle exact redirect cleanly
                    }
                }
                return;
            }
        }

        if (!empty($_SESSION['user_id'])) {
            $_SESSION['last_activity'] = time();
        }
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('verify_csrf_token')) {
    function verify_csrf_token(?string $token): bool
    {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('require_csrf_post')) {
    function require_csrf_post(): bool
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return true;
        }
        return verify_csrf_token($_POST['csrf_token'] ?? null);
    }
}

if (!function_exists('hash_password_secure')) {
    function hash_password_secure(string $plain): string
    {
        return password_hash($plain, PASSWORD_DEFAULT);
    }
}

if (!function_exists('is_hashed_password')) {
    function is_hashed_password(string $stored): bool
    {
        $info = password_get_info($stored);
        return ($info['algo'] ?? null) !== null;
    }
}

if (!function_exists('verify_and_upgrade_password')) {
    function verify_and_upgrade_password(mysqli $conn, int $userId, string $plain, string $stored): bool
    {
        if ($stored === '' || $plain === '') {
            return false;
        }

        if (is_hashed_password($stored)) {
            if (!password_verify($plain, $stored)) {
                return false;
            }
            if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                $newHash = hash_password_secure($plain);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param('si', $newHash, $userId);
                $stmt->execute();
                $stmt->close();
            }
            return true;
        }

        // Legacy plaintext comparison for safe in-place migration
        if (!hash_equals($stored, $plain)) {
            return false;
        }

        $newHash = hash_password_secure($plain);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param('si', $newHash, $userId);
        $stmt->execute();
        $stmt->close();
        return true;
    }
}

if (!function_exists('normalize_security_answer')) {
    function normalize_security_answer(string $answer): string
    {
        return mb_strtolower(trim($answer), 'UTF-8');
    }
}

if (!function_exists('hash_security_answer')) {
    function hash_security_answer(string $answer): string
    {
        return password_hash(normalize_security_answer($answer), PASSWORD_DEFAULT);
    }
}

if (!function_exists('verify_and_upgrade_security_answer')) {
    function verify_and_upgrade_security_answer(mysqli $conn, int $userId, string $input, string $stored): bool
    {
        $norm = normalize_security_answer($input);
        if ($norm === '' || $stored === '') {
            return false;
        }

        if (is_hashed_password($stored)) {
            return password_verify($norm, $stored);
        }

        if (!hash_equals(normalize_security_answer($stored), $norm)) {
            return false;
        }

        $newHash = hash_security_answer($input);
        $stmt = $conn->prepare("UPDATE users SET answer = ? WHERE id = ?");
        $stmt->bind_param('si', $newHash, $userId);
        $stmt->execute();
        $stmt->close();
        return true;
    }
}

if (!function_exists('login_user_session')) {
    function login_user_session(array $payload): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION = $payload;
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

if (!function_exists('logout_user_session')) {
    function logout_user_session(): void
    {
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
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

if (!function_exists('require_role')) {
    /**
     * Server-side authorization guard.
     * Validates session role, user existence in DB, and student binding when applicable.
     */
    function require_role(mysqli $conn, string|array $allowedRoles, string $loginUrl, bool $jsonResponse = false): array
    {
        $allowed = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];
        $role    = $_SESSION['role'] ?? '';
        $userId  = (int)($_SESSION['user_id'] ?? 0);

        $fail = function () use ($loginUrl, $jsonResponse): void {
            if ($jsonResponse) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Unauthorized']);
                exit();
            }
            $sep = str_contains($loginUrl, '?') ? '&' : '?';
            $suffix = !empty($_SESSION['flash_timeout']) ? ($sep . 'timeout=1') : '';
            unset($_SESSION['flash_timeout']);
            safe_redirect($loginUrl . $suffix);
        };

        if ($userId <= 0 || !in_array($role, $allowed, true)) {
            $fail();
        }

        // Re-verify user against database (never trust raw session blindly)
        $stmt = $conn->prepare("SELECT id, email, role, name, is_active FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || $user['role'] !== $role || (int)($user['is_active'] ?? 1) !== 1) {
            logout_user_session();
            $fail();
        }

        if ($role === 'student') {
            $sid = (int)($_SESSION['student_id'] ?? 0);
            $sStmt = $conn->prepare("SELECT student_id, name, email, department, register_number, batch, is_detained FROM student WHERE student_id = ? AND email = ? LIMIT 1");
            $sStmt->bind_param('is', $sid, $user['email']);
            $sStmt->execute();
            $student = $sStmt->get_result()->fetch_assoc();
            $sStmt->close();

            if (!$student) {
                logout_user_session();
                $fail();
            }
            $user['student'] = $student;
        }

        return $user;
    }
}
