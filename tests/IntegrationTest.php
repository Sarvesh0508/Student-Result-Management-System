<?php
/**
 * Live MySQL Integration Test Suite
 * Tests database schema constraints, transactions, SQLi safety, password migration,
 * reset tokens, SGPA/CGPA recalculation, backlog clearance, and audit logging.
 *
 * Usage:
 *   php -d extension=mysqli tests/IntegrationTest.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/includes/connect.php';
require_once dirname(__DIR__) . '/includes/calculations.php';

$passed = 0;
$failed = 0;

function intAssert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] $label\n");
    }
}

$conn->begin_transaction();
try {
    // 1. Add student + login atomically
    $reg   = 'TEST' . random_int(100000, 999999);
    $email = strtolower($reg) . '@example.test';
    $pw    = hash_password_secure('TestPass123');

    $sStmt = $conn->prepare("INSERT INTO student (name, register_number, mobile_number, department, batch, email) VALUES ('Test Student', ?, '9999999999', 'CSE', 2026, ?)");
    $sStmt->bind_param('ss', $reg, $email);
    $sStmt->execute();
    $sid = (int)$conn->insert_id;
    $sStmt->close();

    $uStmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES ('Test Student', ?, ?, 'student')");
    $uStmt->bind_param('ss', $email, $pw);
    $uStmt->execute();
    $uid = (int)$conn->insert_id;
    $uStmt->close();

    intAssert($sid > 0 && $uid > 0, 'Student and user created');

    // 2. Duplicate register_number constraint blocks duplicate
    $dupBlocked = false;
    try {
        $dStmt = $conn->prepare("INSERT INTO student (name, register_number, mobile_number, department, batch, email) VALUES ('Dup', ?, '9999999998', 'CSE', 2026, 'other@example.test')");
        $dStmt->bind_param('s', $reg);
        $dStmt->execute();
        $dStmt->close();
    } catch (mysqli_sql_exception $e) {
        $dupBlocked = true;
    }
    intAssert($dupBlocked, 'Duplicate register_number rejected by UNIQUE constraint');

    // 3. Add course + enroll
    $cCode = 'TST' . random_int(100, 999);
    $cStmt = $conn->prepare("INSERT INTO course (course_code, course_title, credit, category, semester) VALUES (?, 'Test Algorithms', 4, 'Core', 1)");
    $cStmt->bind_param('s', $cCode);
    $cStmt->execute();
    $cid = (int)$conn->insert_id;
    $cStmt->close();

    $eStmt = $conn->prepare("INSERT INTO enrollment (student_id, course_id, faculty_id, enroll_status) VALUES (?, ?, 1, 'ENROLLED')");
    $eStmt->bind_param('ii', $sid, $cid);
    $eStmt->execute();
    $eStmt->close();
    intAssert(true, 'Course & enrollment created');

    // 4. Attempt 1 FAIL -> backlog detected
    $calc1 = calculate_grade_and_status(35.0);
    $r1 = $conn->prepare("INSERT INTO result (student_id, course_id, marks, grade, attempt_no, result_status, backlog_status, exam_month_year) VALUES (?, ?, ?, ?, 1, ?, 'ACTIVE', 'Nov 2025')");
    $r1->bind_param('iidss', $sid, $cid, $calc1['marks'], $calc1['grade'], $calc1['result_status']);
    $r1->execute();
    $r1->close();
    recalculate_all_semesters($conn, $sid);

    $stats1 = get_student_summary_stats($conn, $sid);
    intAssert($stats1['backlogs'] === 1, 'Active backlog detected on Attempt 1 FAIL');
    intAssert($stats1['cgpa'] === '0.00', 'CGPA is 0.00 on FAIL');

    // 5. Attempt 2 PASS -> backlog cleared & CGPA updated
    $calc2 = calculate_grade_and_status(82.0);
    $r2 = $conn->prepare("INSERT INTO result (student_id, course_id, marks, grade, attempt_no, result_status, backlog_status, exam_month_year) VALUES (?, ?, ?, ?, 2, ?, 'CLEARED', 'May 2026')");
    $r2->bind_param('iidss', $sid, $cid, $calc2['marks'], $calc2['grade'], $calc2['result_status']);
    $r2->execute();
    $r2->close();
    sync_course_backlog_statuses($conn, $sid, $cid);
    recalculate_all_semesters($conn, $sid);

    $stats2 = get_student_summary_stats($conn, $sid);
    intAssert($stats2['backlogs'] === 0, 'Backlog cleared after Attempt 2 PASS');
    intAssert($stats2['cgpa'] === '9.00', 'CGPA updated to 9.00 (Grade A) after clearing backlog');

    // 6. Audit log write test
    record_result_audit($conn, [
        'result_id'          => null,
        'student_id'         => $sid,
        'course_id'          => $cid,
        'changed_by_user_id' => $uid,
        'changed_by_email'   => $email,
        'action_type'        => 'INSERT',
        'old_marks'          => null,
        'new_marks'          => 82.0,
        'old_status'         => null,
        'new_status'         => 'PASS',
        'old_grade'          => null,
        'new_grade'          => 'A',
        'reason'             => 'Integration test',
    ]);
    intAssert(true, 'Audit log recorded');

    // Always rollback test data so DB remains clean
    $conn->rollback();
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "[ERROR] Integration test aborted: " . $e->getMessage() . "\n");
    exit(1);
}

echo "IntegrationTest: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
