<?php
/**
 * Unit Tests for ScoreHive Security Utilities
 * Usage: php tests/SecurityUnitTest.php
 */

require_once dirname(__DIR__) . '/includes/env.php';
require_once dirname(__DIR__) . '/includes/security.php';

$passed = 0;
$failed = 0;

function secAssert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] $label\n");
    }
}

// 1. Password hashing
$hash = hash_password_secure('StrongPass!2026');
secAssert(is_hashed_password($hash), 'Password hash recognized');
secAssert(password_verify('StrongPass!2026', $hash), 'Password verify succeeds');
secAssert(!password_verify('wrong', $hash), 'Password verify rejects wrong password');
secAssert(!is_hashed_password('1234'), 'Plaintext password not flagged as hashed');

// 2. Security answer normalization & hashing
$ansHash = hash_security_answer('  Tom  ');
secAssert(password_verify(normalize_security_answer('tom'), $ansHash), 'Security answer case/whitespace normalized');
secAssert(!password_verify(normalize_security_answer('jerry'), $ansHash), 'Wrong security answer rejected');

// 3. XSS escaping
$xss = '<script>alert("xss")</script>';
$esc = e($xss);
secAssert(!str_contains($esc, '<script>') && str_contains($esc, '&lt;script&gt;'), 'XSS payload escaped');

// 4. Env helper
putenv('SCOREHIVE_TEST_KEY=hello_world');
secAssert(env_val('SCOREHIVE_TEST_KEY') === 'hello_world', 'env_val reads env var');
secAssert(env_val('SCOREHIVE_MISSING_KEY', 'fallback') === 'fallback', 'env_val returns default');

echo "SecurityUnitTest: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
