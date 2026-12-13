<?php
/**
 * Clean CLI Database Installer for ScoreHive
 *
 * Usage:
 *   php database/install.php
 *
 * Reads DB_* credentials from environment variables or `.env`,
 * creates the target database if missing, and executes `database/schema.sql`.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/includes/env.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$dbHost = env_val('DB_HOST', 'localhost');
$dbUser = env_val('DB_USER', 'root');
$dbPass = env_val('DB_PASSWORD', env_val('DB_PASS', ''));
$dbName = env_val('DB_NAME', 'student_result_db');
$dbPort = (int)(env_val('DB_PORT', '3306') ?? 3306);

$dbUrl = env_val('DATABASE_URL', env_val('MYSQL_URL', ''));
if ($dbUrl && ($parsed = parse_url($dbUrl)) !== false && isset($parsed['host'])) {
    $dbHost = $parsed['host'];
    $dbUser = isset($parsed['user']) ? urldecode($parsed['user']) : $dbUser;
    $dbPass = isset($parsed['pass']) ? urldecode($parsed['pass']) : $dbPass;
    $dbName = isset($parsed['path']) ? ltrim($parsed['path'], '/') : $dbName;
    $dbPort = isset($parsed['port']) ? (int)$parsed['port'] : $dbPort;
}

$useSsl = in_array(strtolower((string)env_val('DB_SSL', 'false')), ['1', 'true', 'yes', 'required'], true);
$sslCa  = env_val('DB_SSL_CA', '');
if ($useSsl && ($sslCa === null || $sslCa === '')) {
    foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $candidate) {
        if (is_file($candidate)) {
            $sslCa = $candidate;
            break;
        }
    }
}

$conn = mysqli_init();
$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 8);
$flags = 0;
if ($useSsl) {
    $conn->ssl_set(null, null, ($sslCa !== '' ? $sslCa : null), null, null);
    $flags = MYSQLI_CLIENT_SSL;
}

$conn->real_connect($dbHost, $dbUser, $dbPass, null, $dbPort, null, $flags);
$conn->set_charset('utf8mb4');

$safeDb = str_replace('`', '``', (string)$dbName);
$conn->query("CREATE DATABASE IF NOT EXISTS `$safeDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($dbName);

$schemaPath = __DIR__ . '/schema.sql';
$sql = file_get_contents($schemaPath);
if ($sql === false) {
    fwrite(STDERR, "Could not read $schemaPath\n");
    exit(1);
}

// Execute statements cleanly (multi_query)
$conn->multi_query($sql);
do {
    if ($res = $conn->store_result()) {
        $res->free();
    }
} while ($conn->more_results() && $conn->next_result());

echo "ScoreHive database '$dbName' installed successfully from schema.sql.\n";
