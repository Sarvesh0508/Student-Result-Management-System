<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

$id = (int)($_GET['id'] ?? $_POST['result_id'] ?? 0);
if ($id <= 0) {
    safe_redirect('view.php');
}

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['result_id'])) {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please try again.';
    } else {
        $id            = (int)$_POST['result_id'];
        $marksRaw      = $_POST['marks'] ?? '';
        $attempt       = (int)($_POST['attempt_no'] ?? 1);
        $exam          = trim((string)($_POST['exam_month_year'] ?? ''));
        $status_manual = strtoupper(trim((string)($_POST['result_status'] ?? '')));
        $reason        = trim((string)($_POST['reason'] ?? 'Marks updated / revaluation'));

        if (!is_numeric($marksRaw) || $attempt < 1 || $exam === '') {
            $msgType = 'danger';
            $msgText = 'Please provide valid marks (0-100), attempt number, and exam date.';
        } else {
            $marks = (float)$marksRaw;
            $conn->begin_transaction();
            try {
                $curStmt = $conn->prepare("SELECT student_id, course_id, marks, grade, result_status, attempt_no FROM result WHERE result_id = ? FOR UPDATE");
                $curStmt->bind_param('i', $id);
                $curStmt->execute();
                $current = $curStmt->get_result()->fetch_assoc();
                $curStmt->close();

                if (!$current) {
                    throw new RuntimeException('Result record not found.');
                }

                $sid = (int)$current['student_id'];
                $cid = (int)$current['course_id'];

                // Check for duplicate attempt collision if attempt_no changed
                $dupStmt = $conn->prepare("SELECT result_id FROM result WHERE student_id = ? AND course_id = ? AND attempt_no = ? AND result_id != ? LIMIT 1");
                $dupStmt->bind_param('iiii', $sid, $cid, $attempt, $id);
                $dupStmt->execute();
                $hasCollision = $dupStmt->get_result()->num_rows > 0;
                $dupStmt->close();
                if ($hasCollision) {
                    throw new InvalidArgumentException("Attempt #$attempt already exists for this student and course.");
                }

                $calc   = calculate_grade_and_status($marks, $status_manual);
                $grade  = $calc['grade'];
                $status = $calc['result_status'];

                $upd = $conn->prepare(
                    "UPDATE result SET marks = ?, grade = ?, attempt_no = ?, result_status = ?, exam_month_year = ? WHERE result_id = ?"
                );
                $upd->bind_param('dsissi', $calc['marks'], $grade, $attempt, $status, $exam, $id);
                $upd->execute();
                $upd->close();

                sync_course_backlog_statuses($conn, $sid, $cid);
                recalculate_all_semesters($conn, $sid);

                record_result_audit($conn, [
                    'result_id'          => $id,
                    'student_id'         => $sid,
                    'course_id'          => $cid,
                    'changed_by_user_id' => $teacherUserId,
                    'changed_by_email'   => $teacherUserEmail,
                    'action_type'        => 'UPDATE',
                    'old_marks'          => (float)$current['marks'],
                    'new_marks'          => $calc['marks'],
                    'old_status'         => (string)$current['result_status'],
                    'new_status'         => $status,
                    'old_grade'          => (string)$current['grade'],
                    'new_grade'          => $grade,
                    'reason'             => $reason !== '' ? $reason : 'Updated via Edit Result',
                ]);

                $conn->commit();
                $msgType = 'success';
                $msgText = 'Result updated successfully and SGPA/CGPA recalculated!';
            } catch (Throwable $e) {
                $conn->rollback();
                $msgType = 'danger';
                $msgText = 'Update failed: ' . $e->getMessage();
            }
        }
    }
}

$stmt = $conn->prepare("
    SELECT r.*, s.name, c.course_title, m.malpractice_type, m.action_taken
    FROM result r
    JOIN student s ON r.student_id = s.student_id
    JOIN course c ON r.course_id = c.course_id
    LEFT JOIN malpractice m ON r.student_id = m.student_id AND r.course_id = m.course_id
    WHERE r.result_id = ?
    LIMIT 1
");
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    safe_redirect('view.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Result - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Edit Result</span>
    <a href="view.php" class="btn btn-dark">&#8592; Back</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="form-box">
    <div style="background:#f8fafc;border-radius:8px;padding:12px;margin-bottom:15px;border:1px solid #e2e8f0;">
        <b>Student:</b> <?= e($row['name']) ?> &nbsp;|&nbsp;
        <b>Course:</b> <?= e($row['course_title']) ?>
        <?php if (!empty($row['malpractice_type'])): ?>
            <div style="margin-top:8px; padding:8px; background:#fee2e2; color:#991b1b; border-radius:6px; font-size:12px; font-weight:700;">
                &#9888; ALERT: Student has a malpractice record for this course (<?= e($row['action_taken']) ?>)
            </div>
        <?php endif; ?>
    </div>

    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="result_id" value="<?= (int)$row['result_id'] ?>">

        <label for="marks">Marks (0 &ndash; 100)</label>
        <input id="marks" type="number" name="marks" min="0" max="100" step="0.01" value="<?= e($row['marks']) ?>" required>

        <label for="result_status">Result Status (Override)</label>
        <select id="result_status" name="result_status">
            <option value="">-- Auto Calculate (PASS &ge;50 / FAIL &lt;50) --</option>
            <option value="WITHHELD" <?= $row['result_status'] === 'WITHHELD' ? 'selected' : '' ?>>WITHHELD</option>
            <option value="INCOMPLETE" <?= $row['result_status'] === 'INCOMPLETE' ? 'selected' : '' ?>>INCOMPLETE</option>
        </select>

        <label for="attempt_no">Attempt Number</label>
        <input id="attempt_no" type="number" name="attempt_no" min="1" value="<?= (int)$row['attempt_no'] ?>" required>

        <label for="exam_month_year">Exam Month / Year</label>
        <input id="exam_month_year" type="text" name="exam_month_year" value="<?= e($row['exam_month_year']) ?>" required>

        <label for="reason">Modification / Revaluation Reason (Audit Log)</label>
        <input id="reason" type="text" name="reason" placeholder="e.g. Revaluation / clerical correction" value="Revaluation / Score update">

        <div style="background:#fffbeb;border-radius:8px;padding:10px 12px;margin:14px 0;font-size:13px;color:#92400e;">
            &#9432; Grade, Status, Backlogs, and SGPA/CGPA are auto-recalculated inside a transaction and logged.
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;">
            &#128190; Update Result
        </button>
    </form>
</div>

</div>
</body>
</html>
