<?php
require_once __DIR__ . '/includes/connect.php';

header('Content-Type: application/json; charset=UTF-8');

$dbOk = false;
try {
    $res = $conn->query('SELECT 1');
    $dbOk = ($res !== false);
} catch (Throwable $e) {
    $dbOk = false;
}

http_response_code($dbOk ? 200 : 503);
echo json_encode([
    'status'   => $dbOk ? 'ok' : 'degraded',
    'database' => $dbOk ? 'connected' : 'unavailable',
    'php'      => PHP_VERSION,
]);
