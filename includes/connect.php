<?php
/**
 * ScoreHive Database Connection & Bootstrap
 *
 * Reads credentials strictly from environment variables (or local .env file).
 * Supports SSL/TLS connections for cloud MySQL providers (e.g. TiDB Cloud).
 */

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/session_handler.php';
require_once __DIR__ . '/security.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$db_host = env_val('DB_HOST', 'localhost');
$db_user = env_val('DB_USER', 'root');
$db_pass = env_val('DB_PASSWORD', env_val('DB_PASS', ''));
$db_name = env_val('DB_NAME', 'student_result_db');
$db_port = (int)(env_val('DB_PORT', '3306') ?? 3306);

// Optional DATABASE_URL / MYSQL_URL support
$dbUrl = env_val('DATABASE_URL', env_val('MYSQL_URL', ''));
if ($dbUrl && ($parsed = parse_url($dbUrl)) !== false && isset($parsed['host'])) {
    $db_host = $parsed['host'];
    $db_user = isset($parsed['user']) ? urldecode($parsed['user']) : $db_user;
    $db_pass = isset($parsed['pass']) ? urldecode($parsed['pass']) : $db_pass;
    $db_name = isset($parsed['path']) ? ltrim($parsed['path'], '/') : $db_name;
    $db_port = isset($parsed['port']) ? (int)$parsed['port'] : $db_port;
}

$useSsl = in_array(strtolower((string)env_val('DB_SSL', 'false')), ['1', 'true', 'yes', 'required'], true);
$sslCa  = env_val('DB_SSL_CA', '');

// Auto-detect common system CA bundle on Linux/Alpine containers when DB_SSL=true
if ($useSsl && ($sslCa === null || $sslCa === '')) {
    foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $candidate) {
        if (is_file($candidate)) {
            $sslCa = $candidate;
            break;
        }
    }
}

$conn = mysqli_init();
if (!$conn) {
    error_log('mysqli_init failed');
    http_response_code(503);
    die('Database service is temporarily unavailable.');
}

$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 6);

$flags = 0;
if ($useSsl) {
    $conn->ssl_set(null, null, ($sslCa !== '' ? $sslCa : null), null, null);
    $flags = MYSQLI_CLIENT_SSL;
}

try {
    $conn->real_connect($db_host, $db_user, $db_pass, $db_name, $db_port, null, $flags);
    $conn->set_charset('utf8mb4');
} catch (Throwable $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Database connection failed: " . $e->getMessage() . "\n");
        exit(1);
    }
    http_response_code(503);
    die('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ScoreHive - Service Unavailable</title></head><body style="font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#0f2027;color:#fff;"><div style="max-width:460px;padding:32px;background:rgba(255,255,255,0.08);border-radius:16px;text-align:center;"><h2 style="margin-top:0;color:#ff8c00;">Database Unavailable</h2><p>ScoreHive could not connect to the database. Please check environment configuration and try again.</p></div></body></html>');
}

init_secure_session($conn);
