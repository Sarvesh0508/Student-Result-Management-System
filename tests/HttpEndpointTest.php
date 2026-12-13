<?php
/**
 * HTTP Endpoint, Security Headers, Authorization & Responsive Asset Verification
 * Starts PHP's built-in server locally, probes public & protected endpoints,
 * verifies security headers, CSRF tokens, viewport meta tags, and CSS assets.
 *
 * Usage:
 *   php -d extension=mysqli tests/HttpEndpointTest.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = dirname(__DIR__);
$host = '127.0.0.1';
$port = 8766;
$base = "http://$host:$port";

$nullDev = (DIRECTORY_SEPARATOR === '\\') ? 'NUL' : '/dev/null';
$descriptors = [
    0 => ['file', $nullDev, 'r'],
    1 => ['file', $nullDev, 'w'],
    2 => ['file', $nullDev, 'w'],
];

$cmd = escapeshellarg(PHP_BINARY) . ' -d extension=mysqli -S ' . escapeshellarg("$host:$port") . ' -t ' . escapeshellarg($root);
$proc = proc_open($cmd, $descriptors, $pipes, $root);
if (!is_resource($proc)) {
    fwrite(STDERR, "Failed to start local PHP built-in server.\n");
    exit(1);
}

// Wait until socket opens
$ready = false;
for ($i = 0; $i < 30; $i++) {
    $fp = @fsockopen($host, $port, $errno, $errstr, 0.2);
    if ($fp) {
        fclose($fp);
        $ready = true;
        break;
    }
    usleep(100000);
}

$passed = 0;
$failed = 0;

function httpAssert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] $label\n");
    }
}

function httpRequest(string $url, string $method = 'GET', array $postData = []): array
{
    $opts = [
        'http' => [
            'method'          => $method,
            'ignore_errors'   => true,
            'follow_location' => 0,
            'timeout'         => 10,
        ],
    ];
    if ($method === 'POST') {
        $opts['http']['header']  = "Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['http']['content'] = http_build_query($postData);
    }
    $ctx  = stream_context_create($opts);
    $body = @file_get_contents($url, false, $ctx);
    $headers = $http_response_header ?? [];
    $status = 0;
    if (!empty($headers[0]) && preg_match('/\s(\d{3})\s/', $headers[0], $m)) {
        $status = (int)$m[1];
    }
    $headerMap = [];
    foreach ($headers as $h) {
        $p = strpos($h, ':');
        if ($p !== false) {
            $k = strtolower(trim(substr($h, 0, $p)));
            $v = trim(substr($h, $p + 1));
            $headerMap[$k] = $v;
        }
    }
    return ['status' => $status, 'headers' => $headerMap, 'body' => (string)$body];
}

try {
    if (!$ready) {
        throw new RuntimeException('Local PHP server did not start in time.');
    }

    // 1. Public index.php: HTTP 200, security headers, responsive viewport
    $idx = httpRequest("$base/index.php");
    httpAssert($idx['status'] === 200, 'GET /index.php returns 200');
    httpAssert(($idx['headers']['x-frame-options'] ?? '') === 'SAMEORIGIN', 'index.php sets X-Frame-Options: SAMEORIGIN');
    httpAssert(($idx['headers']['x-content-type-options'] ?? '') === 'nosniff', 'index.php sets X-Content-Type-Options: nosniff');
    httpAssert(($idx['headers']['referrer-policy'] ?? '') === 'strict-origin-when-cross-origin', 'index.php sets Referrer-Policy');
    httpAssert(str_contains($idx['headers']['content-security-policy'] ?? '', "default-src 'self'"), 'index.php sets CSP');
    httpAssert(str_contains($idx['body'], 'name="viewport"'), 'index.php includes viewport meta tag');
    httpAssert(str_contains($idx['body'], 'Score') && str_contains($idx['body'], 'Hive'), 'index.php renders ScoreHive branding');

    // 2. CSS & image assets load with HTTP 200 and responsive rules
    $cssTeacher = httpRequest("$base/assets/css/layout.css");
    httpAssert($cssTeacher['status'] === 200, 'layout.css returns 200');
    httpAssert(str_contains($cssTeacher['body'], '../img/teacher_bg.png'), 'layout.css fixes teacher_bg.png path');
    httpAssert(str_contains($cssTeacher['body'], 'overflow-x: auto'), 'layout.css makes table-box scrollable on mobile');
    httpAssert(str_contains($cssTeacher['body'], '@media (max-width: 992px)'), 'layout.css includes responsive media query');

    $cssStudent = httpRequest("$base/assets/css/student_layout.css");
    httpAssert($cssStudent['status'] === 200, 'student_layout.css returns 200');
    httpAssert(str_contains($cssStudent['body'], '../img/student_bg.png'), 'student_layout.css fixes student_bg.png path');
    httpAssert(str_contains($cssStudent['body'], '@media (max-width: 640px)'), 'student_layout.css includes mobile breakpoint');

    foreach (['logo.png', 'student_bg.png', 'teacher_bg.png'] as $img) {
        $im = httpRequest("$base/assets/img/$img");
        httpAssert($im['status'] === 200 && strlen($im['body']) > 100, "Asset $img loads with HTTP 200");
    }

    // 3. Removed credential-dumping files return 404
    foreach (['debug_users.php', 'fix_teacher.php', 'get_teacher.php'] as $removed) {
        $rm = httpRequest("$base/$removed");
        httpAssert($rm['status'] === 404, "Removed script $removed returns 404");
    }

    // 4. Protected pages & APIs block unauthenticated access before any HTML/DB mutation
    // Note: If DB is unavailable locally, connect.php returns 503 safely without leaking secrets.
    // Either 302 redirect to login, 401 JSON, or 503 safe unavailability (never 200 with private data!).
    $protectedUrls = [
        '/student/dashboard.php',
        '/student/results.php',
        '/student/marksheet.php',
        '/teacher/dashboard.php',
        '/teacher/students/list.php',
        '/teacher/results/enter.php',
        '/teacher/reports/index.php',
    ];
    foreach ($protectedUrls as $pUrl) {
        $res = httpRequest($base . $pUrl);
        $isBlocked = in_array($res['status'], [302, 401, 403, 503], true);
        httpAssert($isBlocked, "Protected endpoint $pUrl blocks unauthenticated GET (status {$res['status']})");
        httpAssert(!str_contains($res['body'], 'SQLSTATE') && !str_contains($res['body'], 'Fatal error'), "Endpoint $pUrl leaks no stack trace");
    }

    $apiRes = httpRequest("$base/teacher/students/get_available_courses.php?student_id=1");
    httpAssert(in_array($apiRes['status'], [401, 503], true), "get_available_courses.php rejects unauthenticated caller (status {$apiRes['status']})");

    $postMut = httpRequest("$base/teacher/students/list.php", 'POST', ['delete_id' => 1]);
    httpAssert(in_array($postMut['status'], [302, 401, 403, 503], true), "Unauthenticated POST delete blocked (status {$postMut['status']})");

    // 5. Public auth pages return 200 with viewport & CSRF when DB is available, or safe 503 if DB offline
    foreach (['/student/login.php', '/teacher/login.php', '/forgot_password.php'] as $authPath) {
        $ar = httpRequest($base . $authPath);
        httpAssert(in_array($ar['status'], [200, 503], true), "Auth page $authPath responds cleanly (status {$ar['status']})");
        if ($ar['status'] === 200) {
            httpAssert(str_contains($ar['body'], 'name="csrf_token"'), "$authPath renders CSRF token");
            httpAssert(str_contains($ar['body'], 'name="viewport"'), "$authPath includes responsive viewport");
        }
    }
} finally {
    foreach ($pipes as $pipe) {
        @fclose($pipe);
    }
    @proc_terminate($proc);
    @proc_close($proc);
}

echo "HttpEndpointTest: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
