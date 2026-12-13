<?php
/**
 * Centralized ScoreHive Academic Result Calculation Engine
 *
 * Institutional Grading Rules (preserved from original system):
 *   >= 90.00 : O (10 grade points) - PASS
 *   >= 75.00 : A ( 9 grade points) - PASS
 *   >= 60.00 : B ( 8 grade points) - PASS
 *   >= 50.00 : C ( 7 grade points) - PASS
 *    < 50.00 : F ( 0 grade points) - FAIL
 *
 * Special Statuses:
 *   WITHHELD / INCOMPLETE -> 0 grade points, treated as active arrear until resolved.
 *
 * Latest Attempt Rule:
 *   Only the latest attempt (highest attempt_no, tie-broken by highest result_id)
 *   per (student_id, course_id) counts toward SGPA, CGPA, active backlogs, and rank.
 */

const SCOREHIVE_GRADE_POINTS = [
    'O' => 10,
    'A' => 9,
    'B' => 8,
    'C' => 7,
    'F' => 0,
];

/**
 * Pure function: calculate grade, points, and result status from marks.
 */
function calculate_grade_and_status(float $marks, string $overrideStatus = ''): array
{
    if (is_nan($marks) || is_infinite($marks) || $marks < 0.0 || $marks > 100.0) {
        throw new InvalidArgumentException('Marks must be a valid number between 0 and 100.');
    }

    $marks = round($marks, 2);

    if ($marks >= 90.0) {
        $grade = 'O';
    } elseif ($marks >= 75.0) {
        $grade = 'A';
    } elseif ($marks >= 60.0) {
        $grade = 'B';
    } elseif ($marks >= 50.0) {
        $grade = 'C';
    } else {
        $grade = 'F';
    }

    $override = strtoupper(trim($overrideStatus));
    if (in_array($override, ['WITHHELD', 'INCOMPLETE'], true)) {
        return [
            'marks'         => $marks,
            'grade'         => $grade,
            'grade_point'   => 0,
            'result_status' => $override,
        ];
    }

    $status = ($marks >= 50.0) ? 'PASS' : 'FAIL';
    return [
        'marks'         => $marks,
        'grade'         => $grade,
        'grade_point'   => ($status === 'PASS') ? (SCOREHIVE_GRADE_POINTS[$grade] ?? 0) : 0,
        'result_status' => $status,
    ];
}

/**
 * Pure function: return grade points for a stored grade and result status.
 */
function get_grade_point(string $grade, string $resultStatus = 'PASS', ?float $marks = null): int
{
    $status = strtoupper(trim($resultStatus));
    if ($status !== 'PASS') {
        return 0;
    }

    $g = strtoupper(trim($grade));
    if (array_key_exists($g, SCOREHIVE_GRADE_POINTS)) {
        return SCOREHIVE_GRADE_POINTS[$g];
    }

    if ($marks !== null && $marks >= 0.0 && $marks <= 100.0) {
        $calc = calculate_grade_and_status($marks);
        return (int)$calc['grade_point'];
    }

    return 0;
}

/**
 * Pure function: keep only the latest attempt per course_id.
 * Prevents duplicate or older attempts from distorting calculations.
 */
function select_latest_attempts(array $rows): array
{
    $latestByCourse = [];
    foreach ($rows as $row) {
        $cid = (int)($row['course_id'] ?? 0);
        if ($cid <= 0) {
            continue;
        }
        $attempt  = (int)($row['attempt_no'] ?? 1);
        $resultId = (int)($row['result_id'] ?? 0);

        if (!isset($latestByCourse[$cid])) {
            $latestByCourse[$cid] = $row;
            continue;
        }

        $curAttempt  = (int)($latestByCourse[$cid]['attempt_no'] ?? 1);
        $curResultId = (int)($latestByCourse[$cid]['result_id'] ?? 0);

        if ($attempt > $curAttempt || ($attempt === $curAttempt && $resultId > $curResultId)) {
            $latestByCourse[$cid] = $row;
        }
    }
    return array_values($latestByCourse);
}

/**
 * Pure function: compute per-semester SGPA, cumulative CGPA, and backlog count
 * from a list of latest-attempt rows.
 */
function compute_semester_metrics(array $latestRows): array
{
    $bySemester = [];
    foreach ($latestRows as $row) {
        $sem = (int)($row['semester'] ?? 0);
        if ($sem <= 0) {
            continue;
        }
        $bySemester[$sem][] = $row;
    }

    ksort($bySemester);

    $metrics     = [];
    $cumPoints   = 0.0;
    $cumCredits  = 0;

    foreach ($bySemester as $sem => $semRows) {
        $semPoints   = 0.0;
        $semCredits  = 0;
        $backlogCnt  = 0;

        foreach ($semRows as $r) {
            $credit = max(0, (int)($r['credit'] ?? 0));
            $marks  = isset($r['marks']) ? (float)$r['marks'] : null;
            $status = strtoupper(trim((string)($r['result_status'] ?? 'FAIL')));
            $gp     = get_grade_point((string)($r['grade'] ?? ''), $status, $marks);

            if ($credit > 0) {
                $semPoints  += ($gp * $credit);
                $semCredits += $credit;
            }
            if ($status !== 'PASS') {
                $backlogCnt++;
            }
        }

        $cumPoints  += $semPoints;
        $cumCredits += $semCredits;

        $sgpa = ($semCredits > 0) ? round($semPoints / $semCredits, 2) : 0.00;
        $cgpa = ($cumCredits > 0) ? round($cumPoints / $cumCredits, 2) : 0.00;

        $metrics[$sem] = [
            'semester'      => $sem,
            'sgpa'          => $sgpa,
            'cgpa'          => $cgpa,
            'backlog_count' => $backlogCnt,
        ];
    }

    return $metrics;
}

/**
 * Pure function: compute standard competition rankings (1, 1, 3 on ties).
 * Expects rows with 'student_id', 'avg_m', 'passed', 'total_r'.
 */
function compute_student_ranks(array $studentAggregates): array
{
    usort($studentAggregates, function (array $a, array $b): int {
        $cmp = ((float)$b['avg_m']) <=> ((float)$a['avg_m']);
        if ($cmp !== 0) {
            return $cmp;
        }
        $cmpPass = ((int)($b['passed'] ?? 0)) <=> ((int)($a['passed'] ?? 0));
        if ($cmpPass !== 0) {
            return $cmpPass;
        }
        return ((int)$a['student_id']) <=> ((int)$b['student_id']);
    });

    $ranked   = [];
    $prevAvg  = null;
    $curRank  = 0;

    foreach ($studentAggregates as $idx => $row) {
        $avg = round((float)$row['avg_m'], 2);
        if ($prevAvg === null || abs($avg - $prevAvg) > 0.0001) {
            $curRank = $idx + 1;
            $prevAvg = $avg;
        }
        $row['avg_m'] = $avg;
        $row['rank']  = $curRank;
        $ranked[]     = $row;
    }

    return $ranked;
}

/**
 * Pure function: parse "Nov 2025", "May 2026", "2025-11" into YYYYMM int for sorting.
 */
function parse_exam_sort_key(string $examMonthYear): int
{
    $str = trim($examMonthYear);
    if ($str === '') {
        return 0;
    }
    if (preg_match('/^(\d{4})-(\d{1,2})$/', $str, $m)) {
        return ((int)$m[1] * 100) + (int)$m[2];
    }
    $ts = strtotime('1 ' . $str);
    if ($ts !== false) {
        return (int)date('Ym', $ts);
    }
    if (preg_match('/(20\d{2}|19\d{2})/', $str, $m)) {
        return (int)$m[1] * 100;
    }
    return 0;
}

/**
 * Extract batch year cleanly from student record or exam_month_year fallback.
 */
function resolve_batch_year(array $student, string $earliestExam = ''): string
{
    if (!empty($student['batch'])) {
        return (string)$student['batch'];
    }
    if ($earliestExam !== '' && preg_match('/(20\d{2}|19\d{2})/', $earliestExam, $m)) {
        return $m[1];
    }
    return 'N/A';
}

/**
 * Fetch all result rows for a student and return deduplicated latest attempts.
 */
function get_student_latest_results(mysqli $conn, int $studentId, ?int $semester = null): array
{
    $sql = "
        SELECT r.result_id, r.student_id, r.course_id, r.marks, r.grade,
               r.attempt_no, r.result_status, r.backlog_status,
               r.exam_month_year, r.faculty_id,
               c.course_title, c.course_code, c.semester, c.credit, c.category,
               COALESCE(f.faculty_name, ef.faculty_name) AS faculty_name
        FROM result r
        JOIN course c ON r.course_id = c.course_id
        LEFT JOIN faculty f ON r.faculty_id = f.faculty_id
        LEFT JOIN enrollment e ON r.student_id = e.student_id AND r.course_id = e.course_id
        LEFT JOIN faculty ef ON e.faculty_id = ef.faculty_id
        WHERE r.student_id = ?
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $res = $stmt->get_result();

    $all = [];
    while ($row = $res->fetch_assoc()) {
        $all[] = $row;
    }
    $stmt->close();

    $latest = select_latest_attempts($all);

    if ($semester !== null && $semester > 0) {
        $latest = array_values(array_filter($latest, fn($r) => (int)$r['semester'] === $semester));
    }

    usort($latest, function ($a, $b) {
        $semCmp = ((int)$a['semester']) <=> ((int)$b['semester']);
        if ($semCmp !== 0) {
            return $semCmp;
        }
        return strcmp((string)$a['course_title'], (string)$b['course_title']);
    });

    return $latest;
}

/**
 * Synchronize backlog_status across all attempts for a single (student_id, course_id) pair.
 */
function sync_course_backlog_statuses(mysqli $conn, int $studentId, int $courseId): void
{
    $stmt = $conn->prepare(
        "SELECT result_id, attempt_no, result_status
         FROM result
         WHERE student_id = ? AND course_id = ?
         ORDER BY attempt_no ASC, result_id ASC"
    );
    $stmt->bind_param('ii', $studentId, $courseId);
    $stmt->execute();
    $res = $stmt->get_result();
    $attempts = [];
    while ($r = $res->fetch_assoc()) {
        $attempts[] = $r;
    }
    $stmt->close();

    if (empty($attempts)) {
        return;
    }

    $hasPriorFail = false;
    $lastIndex = count($attempts) - 1;
    $latestIsPass = strtoupper((string)$attempts[$lastIndex]['result_status']) === 'PASS';

    $upd = $conn->prepare("UPDATE result SET backlog_status = ? WHERE result_id = ?");
    foreach ($attempts as $idx => $row) {
        $rid    = (int)$row['result_id'];
        $status = strtoupper((string)$row['result_status']);

        if ($status === 'PASS') {
            $bStatus = $hasPriorFail ? 'CLEARED' : 'NONE';
        } else {
            $hasPriorFail = true;
            // Only cleared if a *later* attempt passed and this is not the latest failing attempt
            $bStatus = ($idx < $lastIndex && $latestIsPass) ? 'CLEARED' : 'ACTIVE';
        }

        $upd->bind_param('si', $bStatus, $rid);
        $upd->execute();
    }
    $upd->close();
}

/**
 * Recalculate SGPA, CGPA, and backlog_count for all semesters of a student.
 * Safe inside or outside an active transaction.
 */
function recalculate_all_semesters(mysqli $conn, int $studentId): array
{
    $latest  = get_student_latest_results($conn, $studentId);
    $metrics = compute_semester_metrics($latest);

    if (empty($metrics)) {
        $del = $conn->prepare("DELETE FROM semester_result WHERE student_id = ?");
        $del->bind_param('i', $studentId);
        $del->execute();
        $del->close();
        return [];
    }

    $upsert = $conn->prepare(
        "INSERT INTO semester_result (student_id, semester, sgpa, cgpa, backlog_count)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            sgpa = VALUES(sgpa),
            cgpa = VALUES(cgpa),
            backlog_count = VALUES(backlog_count)"
    );

    foreach ($metrics as $sem => $m) {
        $sgpa    = (float)$m['sgpa'];
        $cgpa    = (float)$m['cgpa'];
        $backCnt = (int)$m['backlog_count'];
        $upsert->bind_param('iiddi', $studentId, $sem, $sgpa, $cgpa, $backCnt);
        $upsert->execute();
    }
    $upsert->close();

    // Remove stale semester rows if results were deleted
    $existingStmt = $conn->prepare("SELECT sem_result_id, semester FROM semester_result WHERE student_id = ?");
    $existingStmt->bind_param('i', $studentId);
    $existingStmt->execute();
    $existingRes = $existingStmt->get_result();
    $toDelete = [];
    while ($er = $existingRes->fetch_assoc()) {
        if (!isset($metrics[(int)$er['semester']])) {
            $toDelete[] = (int)$er['sem_result_id'];
        }
    }
    $existingStmt->close();

    if (!empty($toDelete)) {
        $delStmt = $conn->prepare("DELETE FROM semester_result WHERE sem_result_id = ?");
        foreach ($toDelete as $delId) {
            $delStmt->bind_param('i', $delId);
            $delStmt->execute();
        }
        $delStmt->close();
    }

    return $metrics;
}

/**
 * Summary statistics for a single student (latest attempt per course).
 */
function get_student_summary_stats(mysqli $conn, int $studentId): array
{
    $latest = get_student_latest_results($conn, $studentId);
    $total  = count($latest);

    if ($total === 0) {
        return [
            'total'     => 0,
            'pass'      => 0,
            'fail'      => 0,
            'avg_marks' => 0.0,
            'highest'   => 0.0,
            'lowest'    => 0.0,
            'pass_pct'  => 0,
            'cgpa'      => 'N/A',
            'sgpa'      => 'N/A',
            'current_sem' => 1,
            'backlogs'  => 0,
        ];
    }

    $pass = 0;
    $fail = 0;
    $sum  = 0.0;
    $high = null;
    $low  = null;

    foreach ($latest as $r) {
        $m = (float)$r['marks'];
        $sum += $m;
        if ($high === null || $m > $high) {
            $high = $m;
        }
        if ($low === null || $m < $low) {
            $low = $m;
        }
        if (strtoupper((string)$r['result_status']) === 'PASS') {
            $pass++;
        } else {
            $fail++;
        }
    }

    $semStmt = $conn->prepare(
        "SELECT semester, sgpa, cgpa, backlog_count
         FROM semester_result
         WHERE student_id = ?
         ORDER BY semester DESC
         LIMIT 1"
    );
    $semStmt->bind_param('i', $studentId);
    $semStmt->execute();
    $semRow = $semStmt->get_result()->fetch_assoc();
    $semStmt->close();

    return [
        'total'       => $total,
        'pass'        => $pass,
        'fail'        => $fail,
        'avg_marks'   => round($sum / $total, 1),
        'highest'     => $high ?? 0.0,
        'lowest'      => $low ?? 0.0,
        'pass_pct'    => (int)round(($pass / $total) * 100),
        'cgpa'        => $semRow ? number_format((float)$semRow['cgpa'], 2) : 'N/A',
        'sgpa'        => $semRow ? number_format((float)$semRow['sgpa'], 2) : 'N/A',
        'current_sem' => $semRow ? (int)$semRow['semester'] : 1,
        'backlogs'    => $fail,
    ];
}

/**
 * Class-wide rankings computed solely from each student's latest attempt per course.
 */
function get_class_rankings(mysqli $conn): array
{
    $sql = "
        SELECT r.result_id, r.student_id, r.course_id, r.marks, r.grade,
               r.attempt_no, r.result_status, c.credit, c.semester,
               s.name, s.department
        FROM result r
        JOIN student s ON r.student_id = s.student_id
        JOIN course c ON r.course_id = c.course_id
    ";
    $res = $conn->query($sql);

    $byStudent = [];
    while ($row = $res->fetch_assoc()) {
        $byStudent[(int)$row['student_id']][] = $row;
    }

    $aggregates = [];
    foreach ($byStudent as $sid => $rows) {
        $latest = select_latest_attempts($rows);
        $total  = count($latest);
        if ($total === 0) {
            continue;
        }

        $sum    = 0.0;
        $passed = 0;
        foreach ($latest as $lr) {
            $sum += (float)$lr['marks'];
            if (strtoupper((string)$lr['result_status']) === 'PASS') {
                $passed++;
            }
        }
        $metrics = compute_semester_metrics($latest);
        $lastSem = !empty($metrics) ? end($metrics) : null;

        $aggregates[] = [
            'student_id' => $sid,
            'name'       => $latest[0]['name'],
            'department' => $latest[0]['department'],
            'avg_m'      => round($sum / $total, 2),
            'total_r'    => $total,
            'passed'     => $passed,
            'cgpa'       => $lastSem ? $lastSem['cgpa'] : 0.00,
        ];
    }

    return compute_student_ranks($aggregates);
}

/**
 * Record an audit log entry when marks/results are inserted, updated, or deleted.
 */
function record_result_audit(mysqli $conn, array $entry): void
{
    try {
        $check = $conn->query("SHOW TABLES LIKE 'result_audit_log'");
        if (!$check || $check->num_rows === 0) {
            return;
        }

        $stmt = $conn->prepare(
            "INSERT INTO result_audit_log
             (result_id, student_id, course_id, changed_by_user_id, changed_by_email, action_type,
              old_marks, new_marks, old_status, new_status, old_grade, new_grade, reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $resultId   = isset($entry['result_id']) ? (int)$entry['result_id'] : null;
        $studentId  = (int)$entry['student_id'];
        $courseId   = (int)$entry['course_id'];
        $userId     = isset($entry['changed_by_user_id']) ? (int)$entry['changed_by_user_id'] : null;
        $userEmail  = (string)($entry['changed_by_email'] ?? 'system');
        $action     = (string)$entry['action_type'];
        $oldMarks   = isset($entry['old_marks']) ? (float)$entry['old_marks'] : null;
        $newMarks   = isset($entry['new_marks']) ? (float)$entry['new_marks'] : null;
        $oldStatus  = $entry['old_status'] ?? null;
        $newStatus  = $entry['new_status'] ?? null;
        $oldGrade   = $entry['old_grade'] ?? null;
        $newGrade   = $entry['new_grade'] ?? null;
        $reason     = $entry['reason'] ?? null;

        $stmt->bind_param(
            'iiiissddsssss',
            $resultId,
            $studentId,
            $courseId,
            $userId,
            $userEmail,
            $action,
            $oldMarks,
            $newMarks,
            $oldStatus,
            $newStatus,
            $oldGrade,
            $newGrade,
            $reason
        );
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}
