<?php
/**
 * Unit Tests for ScoreHive Result Calculation Engine
 * Usage: php tests/CalculationEngineTest.php
 */

require_once dirname(__DIR__) . '/includes/calculations.php';

$passed = 0;
$failed = 0;

function assertSameVal($expected, $actual, string $label): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] $label: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n");
    }
}

function assertFloatEquals(float $expected, float $actual, string $label): void
{
    global $passed, $failed;
    if (abs($expected - $actual) < 0.001) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] $label: expected $expected, got $actual\n");
    }
}

// 1. Grade & Status boundaries
$boundaries = [
    [100.0, 'O', 10, 'PASS'],
    [90.0,  'O', 10, 'PASS'],
    [89.99, 'A', 9,  'PASS'],
    [75.0,  'A', 9,  'PASS'],
    [74.99, 'B', 8,  'PASS'],
    [60.0,  'B', 8,  'PASS'],
    [59.99, 'C', 7,  'PASS'],
    [50.0,  'C', 7,  'PASS'],
    [49.99, 'F', 0,  'FAIL'],
    [0.0,   'F', 0,  'FAIL'],
];
foreach ($boundaries as [$m, $g, $gp, $st]) {
    $res = calculate_grade_and_status($m);
    assertSameVal($g, $res['grade'], "Grade for $m");
    assertSameVal($gp, $res['grade_point'], "Grade point for $m");
    assertSameVal($st, $res['result_status'], "Status for $m");
}

// Special override statuses yield 0 grade points
$withheld = calculate_grade_and_status(85.0, 'WITHHELD');
assertSameVal('WITHHELD', $withheld['result_status'], 'Withheld override status');
assertSameVal(0, $withheld['grade_point'], 'Withheld grade point is 0');

// Out of range marks throw InvalidArgumentException
foreach ([-0.01, 100.01, NAN, INF] as $bad) {
    $threw = false;
    try {
        calculate_grade_and_status($bad);
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    assertSameVal(true, $threw, 'Out-of-range marks rejected: ' . var_export($bad, true));
}

// 2. Latest attempt deduplication & cleared backlog handling
$rawRows = [
    // Sem 1: Subject 101 failed in attempt 1, cleared in attempt 2 with B (8)
    ['result_id' => 1, 'course_id' => 101, 'semester' => 1, 'credit' => 4, 'marks' => 35, 'grade' => 'F', 'attempt_no' => 1, 'result_status' => 'FAIL'],
    ['result_id' => 2, 'course_id' => 101, 'semester' => 1, 'credit' => 4, 'marks' => 65, 'grade' => 'B', 'attempt_no' => 2, 'result_status' => 'PASS'],
    // Sem 1: Subject 102 passed attempt 1 with O (10)
    ['result_id' => 3, 'course_id' => 102, 'semester' => 1, 'credit' => 4, 'marks' => 92, 'grade' => 'O', 'attempt_no' => 1, 'result_status' => 'PASS'],
    // Sem 2: Subject 103 failed attempt 1 (active backlog), 3 credits
    ['result_id' => 4, 'course_id' => 103, 'semester' => 2, 'credit' => 3, 'marks' => 40, 'grade' => 'F', 'attempt_no' => 1, 'result_status' => 'FAIL'],
    // Sem 2: Subject 104 passed with A (9), 3 credits
    ['result_id' => 5, 'course_id' => 104, 'semester' => 2, 'credit' => 3, 'marks' => 80, 'grade' => 'A', 'attempt_no' => 1, 'result_status' => 'PASS'],
    // Duplicate attempt_no test on 104 (should pick higher result_id=6 -> O=10)
    ['result_id' => 6, 'course_id' => 104, 'semester' => 2, 'credit' => 3, 'marks' => 91, 'grade' => 'O', 'attempt_no' => 1, 'result_status' => 'PASS'],
];

$latest = select_latest_attempts($rawRows);
assertSameVal(4, count($latest), 'Deduplicated to 4 distinct courses');

$metrics = compute_semester_metrics($latest);
// Sem 1: (8*4 + 10*4) / 8 = 72/8 = 9.00, 0 backlogs
assertFloatEquals(9.00, $metrics[1]['sgpa'], 'Sem 1 SGPA after clearing backlog');
assertFloatEquals(9.00, $metrics[1]['cgpa'], 'Sem 1 CGPA');
assertSameVal(0, $metrics[1]['backlog_count'], 'Sem 1 cleared backlog count is 0');

// Sem 2: (0*3 + 10*3) / 6 = 5.00 SGPA; Cumulative: (72 + 30) / (8 + 6) = 102 / 14 = 7.29
assertFloatEquals(5.00, $metrics[2]['sgpa'], 'Sem 2 SGPA');
assertFloatEquals(7.29, $metrics[2]['cgpa'], 'Sem 2 Cumulative CGPA');
assertSameVal(1, $metrics[2]['backlog_count'], 'Sem 2 active backlog count is 1');

// 3. Division by zero safety (0 credits)
$zeroCreditMetrics = compute_semester_metrics([
    ['course_id' => 201, 'semester' => 1, 'credit' => 0, 'marks' => 80, 'grade' => 'A', 'attempt_no' => 1, 'result_status' => 'PASS'],
]);
assertFloatEquals(0.00, $zeroCreditMetrics[1]['sgpa'], 'Zero credit SGPA safe');
assertFloatEquals(0.00, $zeroCreditMetrics[1]['cgpa'], 'Zero credit CGPA safe');

// 4. Competition ranking with ties
$ranks = compute_student_ranks([
    ['student_id' => 1, 'avg_m' => 85.0, 'passed' => 3, 'total_r' => 3],
    ['student_id' => 2, 'avg_m' => 90.0, 'passed' => 3, 'total_r' => 3],
    ['student_id' => 3, 'avg_m' => 85.0, 'passed' => 3, 'total_r' => 3],
    ['student_id' => 4, 'avg_m' => 70.0, 'passed' => 2, 'total_r' => 3],
]);
assertSameVal(2, $ranks[0]['student_id'], 'Topper student_id');
assertSameVal(1, $ranks[0]['rank'], 'Topper rank 1');
assertSameVal(2, $ranks[1]['rank'], 'Tied 2nd rank');
assertSameVal(2, $ranks[2]['rank'], 'Tied 2nd rank');
assertSameVal(4, $ranks[3]['rank'], 'Next rank skips to 4');

// 5. Chronological exam date parsing
assertSameVal(true, parse_exam_sort_key('May 2026') > parse_exam_sort_key('Nov 2025'), 'May 2026 > Nov 2025');
assertSameVal(true, parse_exam_sort_key('Nov 2025') > parse_exam_sort_key('Nov 2024'), 'Nov 2025 > Nov 2024');

echo "CalculationEngineTest: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
