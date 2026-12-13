<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please refresh and try again.';
    } else {
        $exam = trim((string)($_POST['exam_month_year'] ?? ''));
        $success_count = 0;
        $students_to_recalc = [];

        if ($exam === '') {
            $msgType = 'danger';
            $msgText = 'Exam Month / Year is required.';
        } else {
            $conn->begin_transaction();
            try {
                if (isset($_POST['marks']) && is_array($_POST['marks'])) {
                    $chkPrev = $conn->prepare("SELECT result_id FROM result WHERE student_id = ? AND course_id = ? AND result_status != 'PASS' FOR UPDATE");
                    $chkDup  = $conn->prepare("SELECT result_id FROM result WHERE student_id = ? AND course_id = ? AND attempt_no = ? FOR UPDATE");
                    $enrStmt = $conn->prepare("SELECT faculty_id FROM enrollment WHERE student_id = ? AND course_id = ? LIMIT 1");
                    $insStmt = $conn->prepare(
                        "INSERT INTO result (student_id, course_id, marks, grade, attempt_no, result_status, backlog_status, exam_month_year, faculty_id)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );

                    foreach ($_POST['marks'] as $index => $mark_val) {
                        if ($mark_val === '' || $mark_val === null) {
                            continue;
                        }
                        if (!is_numeric($mark_val)) {
                            throw new InvalidArgumentException('Marks must be numeric.');
                        }

                        $sid     = (int)($_POST['student_id'][$index] ?? 0);
                        $cid     = (int)($_POST['course_id'][$index] ?? 0);
                        $attempt = (int)($_POST['attempt_no'][$index] ?? 1);
                        $marks   = (float)$mark_val;

                        if ($sid <= 0 || $cid <= 0 || $attempt < 1) {
                            throw new InvalidArgumentException('Invalid student, course, or attempt number.');
                        }

                        $calc   = calculate_grade_and_status($marks);
                        $grade  = $calc['grade'];
                        $status = $calc['result_status'];

                        $chkDup->bind_param('iii', $sid, $cid, $attempt);
                        $chkDup->execute();
                        $existsAttempt = $chkDup->get_result()->num_rows > 0;
                        if ($existsAttempt) {
                            continue;
                        }

                        $chkPrev->bind_param('ii', $sid, $cid);
                        $chkPrev->execute();
                        $hasPriorFail = $chkPrev->get_result()->num_rows > 0;

                        $backlog = ($status === 'PASS') ? ($hasPriorFail ? 'CLEARED' : 'NONE') : 'ACTIVE';

                        $enrStmt->bind_param('ii', $sid, $cid);
                        $enrStmt->execute();
                        $enrRow = $enrStmt->get_result()->fetch_assoc();
                        $facultyId = isset($enrRow['faculty_id']) ? (int)$enrRow['faculty_id'] : null;

                        $insStmt->bind_param('iidsisssi', $sid, $cid, $calc['marks'], $grade, $attempt, $status, $backlog, $exam, $facultyId);
                        $insStmt->execute();
                        $newResultId = (int)$conn->insert_id;

                        sync_course_backlog_statuses($conn, $sid, $cid);
                        record_result_audit($conn, [
                            'result_id'          => $newResultId,
                            'student_id'         => $sid,
                            'course_id'          => $cid,
                            'changed_by_user_id' => $teacherUserId,
                            'changed_by_email'   => $teacherUserEmail,
                            'action_type'        => 'INSERT',
                            'old_marks'          => null,
                            'new_marks'          => $calc['marks'],
                            'old_status'         => null,
                            'new_status'         => $status,
                            'old_grade'          => null,
                            'new_grade'          => $grade,
                            'reason'             => "Bulk marks entry (Attempt #$attempt)",
                        ]);

                        $students_to_recalc[] = $sid;
                        $success_count++;
                    }

                    $chkPrev->close();
                    $chkDup->close();
                    $enrStmt->close();
                    $insStmt->close();
                }

                foreach (array_unique($students_to_recalc) as $student_id) {
                    recalculate_all_semesters($conn, $student_id);
                }

                $conn->commit();
                if ($success_count > 0) {
                    $msgType = 'success';
                    $msgText = "Successfully saved $success_count result(s) and updated SGPA/CGPA!";
                } else {
                    $msgType = 'danger';
                    $msgText = 'No new results were saved (check that marks were entered and the attempt number is not duplicated).';
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Bulk enter results failed: ' . $e->getMessage());
                $msgType = 'danger';
                $msgText = 'Save failed: ' . $e->getMessage();
            }
        }
    }
}

// Fetch enrollments needing initial marks OR arrear/re-exam retake entry
$pending = $conn->query("
    SELECT e.student_id, e.course_id, s.name, s.register_number,
           c.course_title, c.course_code, c.semester,
           m.malpractice_type, m.action_taken,
           COALESCE(lr.max_attempt, 0) AS prev_attempt,
           lr.result_status AS prev_status
    FROM enrollment e
    JOIN student s ON e.student_id = s.student_id
    JOIN course c ON e.course_id = c.course_id
    LEFT JOIN (
        SELECT r.student_id, r.course_id, r.attempt_no AS max_attempt, r.result_status
        FROM result r
        INNER JOIN (
            SELECT student_id, course_id, MAX(attempt_no) AS ma
            FROM result
            GROUP BY student_id, course_id
        ) x ON r.student_id = x.student_id AND r.course_id = x.course_id AND r.attempt_no = x.ma
    ) lr ON e.student_id = lr.student_id AND e.course_id = lr.course_id
    LEFT JOIN malpractice m ON e.student_id = m.student_id AND e.course_id = m.course_id
    WHERE lr.max_attempt IS NULL OR lr.result_status != 'PASS'
    ORDER BY c.semester, c.course_title, s.name
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enter Bulk Results - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
<style>
.mark-input { width: 90px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; font-weight: 600; text-align: center; }
.attempt-input { width: 65px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; text-align: center; background:#f8fafc; }
.global-settings {
    background: white; border-radius: 16px; padding: 20px; margin-bottom: 20px;
    box-shadow: var(--shadow-sm); border: 1px solid var(--border-color);
    display: flex; align-items: center; flex-wrap:wrap; gap: 16px;
}
.global-settings label { margin:0; }
.global-settings input { width: 200px; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">Bulk Enter Results</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<form method="POST">
    <?= csrf_field() ?>

<div class="global-settings">
    <label for="exam_month_year">Global Exam Month / Year:</label>
    <input id="exam_month_year" type="text" name="exam_month_year" placeholder="e.g. May 2026" required
           value="<?= e($_POST['exam_month_year'] ?? date('M Y')) ?>">
    <div style="font-size:13px; color:#64748b; margin-left:auto;">
        <b>Grade Logic:</b> &ge;90(O), &ge;75(A), &ge;60(B), &ge;50(C), &lt;50(F)
    </div>
</div>

<div class="table-box">
    <?php if ($pending->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>#</th><th>Student</th><th>Course</th><th>Semester</th>
                <th style="text-align:center;">Attempt</th>
                <th style="text-align:center;">Marks (0-100)</th>
            </tr>
        </thead>
        <tbody>
        <?php $i = 1; while ($p = $pending->fetch_assoc()):
            $nextAttempt = ((int)$p['prev_attempt']) + 1;
            $isRetake    = ((int)$p['prev_attempt']) > 0;
        ?>
        <tr>
            <td><?= $i++ ?></td>
            <td>
                <div style="font-weight:700;"><?= e($p['name']) ?></div>
                <div style="font-size:12px; color:#64748b;"><?= e($p['register_number']) ?></div>
                <?php if ($isRetake): ?>
                    <span class="badge badge-active" style="margin-top:4px;">Arrear Re-exam (Prev: <?= e($p['prev_status']) ?>)</span>
                <?php endif; ?>
                <?php if (!empty($p['malpractice_type'])): ?>
                    <div style="margin-top:4px;">
                        <span class="badge badge-fail">&#9888; MALPRACTICE: <?= e($p['action_taken']) ?></span>
                    </div>
                <?php endif; ?>
            </td>
            <td>
                <div style="font-weight:600;"><?= e($p['course_title']) ?></div>
                <div style="font-size:12px; color:#64748b;"><?= e($p['course_code']) ?></div>
            </td>
            <td style="font-weight:600;">Sem <?= (int)$p['semester'] ?></td>
            <td style="text-align:center;">
                <input type="number" name="attempt_no[]" value="<?= $nextAttempt ?>" min="1" class="attempt-input" required>
            </td>
            <td style="text-align:center;">
                <input type="hidden" name="student_id[]" value="<?= (int)$p['student_id'] ?>">
                <input type="hidden" name="course_id[]" value="<?= (int)$p['course_id'] ?>">
                <input type="number" name="marks[]" min="0" max="100" step="0.01" class="mark-input" placeholder="&mdash;">
            </td>
        </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    <div style="padding:18px; background:#f8fafc; border-top:1px solid #e2e8f0; text-align:right;">
        <button type="submit" class="btn btn-success">&#9989; Submit All Entered Marks</button>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <div style="font-size:36px; margin-bottom:8px;">&#127881;</div>
        <div style="font-size:18px; color:#1e293b; font-weight:700;">All Caught Up!</div>
        <div>There are no pending enrollments or active arrears waiting for results.</div>
    </div>
    <?php endif; ?>
</div>

</form>

</div>
</body>
</html>
