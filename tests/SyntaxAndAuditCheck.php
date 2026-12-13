<?php
/**
 * Syntax & Security Hygiene Verification Script
 * Usage: php tests/SyntaxAndAuditCheck.php
 */

$root = dirname(__DIR__);
$failures = [];
$checkedPhp = 0;

$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
foreach ($rii as $file) {
    if ($file->isDir()) continue;
    $path = $file->getPathname();
    if (str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)) continue;
    if (strtolower($file->getExtension()) !== 'php') continue;

    $checkedPhp++;
    $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    if ($code !== 0) {
        $failures[] = "Syntax error in $path: " . implode(' ', $out);
    }
}

// Ensure legacy credential-dumping files are removed
foreach (['debug_users.php', 'fix_teacher.php', 'get_teacher.php'] as $badFile) {
    if (file_exists($root . DIRECTORY_SEPARATOR . $badFile)) {
        $failures[] = "Dangerous file still exists: $badFile";
    }
}

// Verify protected teacher files require teacher_auth.php or require_role BEFORE any DB mutation
$teacherFiles = [];
$tIter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . DIRECTORY_SEPARATOR . 'teacher'));
foreach ($tIter as $file) {
    if ($file->isDir() || strtolower($file->getExtension()) !== 'php') continue;
    if ($file->getFilename() === 'login.php') continue;
    $teacherFiles[] = $file->getPathname();
}

foreach ($teacherFiles as $tf) {
    $src = file_get_contents($tf);
    if (!str_contains($src, 'teacher_auth.php') && !str_contains($src, 'require_role(')) {
        $failures[] = "Missing authorization guard in teacher file: $tf";
    }
    $authPos = strpos($src, 'teacher_auth.php');
    if ($authPos === false) $authPos = strpos($src, 'require_role(');
    $postPos = strpos($src, 'REQUEST_METHOD');
    if ($postPos !== false && $authPos > $postPos) {
        $failures[] = "Authorization guard appears AFTER POST handling in: $tf";
    }
}

// Verify protected student files include nav.php before rendering/querying
$studentFiles = glob($root . DIRECTORY_SEPARATOR . 'student' . DIRECTORY_SEPARATOR . '*.php');
foreach ($studentFiles as $sf) {
    $base = basename($sf);
    if ($base === 'login.php' || $base === 'nav.php') continue;
    $src = file_get_contents($sf);
    if (!str_contains($src, 'nav.php')) {
        $failures[] = "Missing nav.php auth guard in student file: $sf";
    }
}

// Verify CSS asset background references exist
foreach (['assets/img/logo.png', 'assets/img/student_bg.png', 'assets/img/teacher_bg.png'] as $asset) {
    if (!is_file($root . DIRECTORY_SEPARATOR . $asset)) {
        $failures[] = "Missing required asset: $asset";
    }
}

// Verify responsive viewport and CSRF protection on all UI PHP pages with forms
$uiFiles = array_merge(
    [$root . '/index.php', $root . '/forgot_password.php', $root . '/reset_password.php'],
    glob($root . '/student/*.php'),
    glob($root . '/teacher/*.php'),
    glob($root . '/teacher/*/*.php')
);
foreach ($uiFiles as $uf) {
    $base = basename($uf);
    if (in_array($base, ['nav.php', 'get_available_courses.php'], true)) {
        continue;
    }
    $src = file_get_contents($uf);
    if (str_contains($src, '<head>') && !str_contains($src, 'name="viewport"')) {
        $failures[] = "Missing responsive viewport meta tag in: $uf";
    }
    if (preg_match('/<form\b[^>]*method\s*=\s*["\']post["\']/i', $src) && !str_contains($src, 'csrf_field()')) {
        $failures[] = "Missing csrf_field() in POST form inside: $uf";
    }
}

echo "Checked $checkedPhp PHP files.\n";
if (!empty($failures)) {
    foreach ($failures as $f) {
        fwrite(STDERR, "[FAIL] $f\n");
    }
    exit(1);
}
echo "[PASS] All syntax, authorization guard, and asset checks passed!\n";
