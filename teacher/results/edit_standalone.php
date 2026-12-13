<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['result_id'])) {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please try again.';
    } else {
        $id       = (int)$_POST['result_id'];
        $marksRaw = $_POST['marks'] ?? '';
        $attempt  = (int)($_POST['attempt_no'] ?? 1);
        $exam     = trim((string)($_POST['exam_month_year'] ?? ''));

        if (!is_numeric($marksRaw) || $attempt < 1 || $exam === '') {
            $msgType = 'danger';
            $msgText = 'Please provide valid marks (0-100), attempt number, and exam date.';
        } else {
            $marks = (float)$marksRaw;
            $conn->begin_transaction();
            try {
                $curStmt = $conn->prepare("SELECT student_id, course_id, marks, grade, result_status FROM result WHERE result_id = ? FOR UPDATE");
                $curStmt->bind_param('i', $id);
                $curStmt->execute();
                $current = $curStmt->get_result()->fetch_assoc();
                $curStmt->close();

                if (!$current) {
                    throw new RuntimeException('Result record not found.');
                }

                $sid = (int)$current['student_id'];
                $cid = (int)$current['course_id'];

                $dupStmt = $conn->prepare("SELECT result_id FROM result WHERE student_id = ? AND course_id = ? AND attempt_no = ? AND result_id != ? LIMIT 1");
                $dupStmt->bind_param('iiii', $sid, $cid, $attempt, $id);
                $dupStmt->execute();
                $hasCollision = $dupStmt->get_result()->num_rows > 0;
                $dupStmt->close();
                if ($hasCollision) {
                    throw new InvalidArgumentException("Attempt #$attempt already exists for this student and course.");
                }

                $calc   = calculate_grade_and_status($marks);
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
                    'reason'             => 'Updated via Standalone Result Editor',
                ]);

                $conn->commit();
                $msgType = 'success';
                $msgText = 'Result updated and SGPA/CGPA recalculated!';
            } catch (Throwable $e) {
                $conn->rollback();
                $msgType = 'danger';
                $msgText = 'Update failed: ' . $e->getMessage();
            }
        }
    }
}

$selected_student = (int)($_GET['student_id'] ?? 0);
$selected_result  = (int)($_GET['id'] ?? 0);

$students = $conn->query("SELECT student_id, name FROM student ORDER BY name");

$results = [];
if ($selected_student > 0) {
    $resStmt = $conn->prepare("
        SELECT r.result_id, c.course_title, r.marks, r.attempt_no, r.exam_month_year, r.result_status, r.grade
        FROM result r
        JOIN course c ON r.course_id = c.course_id
        WHERE r.student_id = ?
        ORDER BY c.semester, c.course_title, r.attempt_no DESC
    ");
    $resStmt->bind_param('i', $selected_student);
    $resStmt->execute();
    $res = $resStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $results[] = $row;
    }
    $resStmt->close();
}

$edit_row = null;
if ($selected_result > 0) {
    $edStmt = $conn->prepare("
        SELECT r.*, s.name, c.course_title
        FROM result r
        JOIN student s ON r.student_id = s.student_id
        JOIN course c ON r.course_id = c.course_id
        WHERE r.result_id = ?
        LIMIT 1
    ");
    $edStmt->bind_param('i', $selected_result);
    $edStmt->execute();
    $edit_row = $edStmt->get_result()->fetch_assoc();
    $edStmt->close();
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
    <a href="view.php" class="btn btn-dark">&#8592; Back to Results</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="form-box" style="margin-bottom:20px;">
    <h3 style="margin-top:0;margin-bottom:12px;font-size:16px;color:#1e293b;">&#128100; Step 1: Select Student</h3>
    <form method="GET">
        <label for="student_id">Student Name</label>
        <select id="student_id" name="student_id" onchange="this.form.submit()" required>
            <option value="">-- Select Student --</option>
            <?php while ($s = $students->fetch_assoc()):
                $sel = ($selected_student === (int)$s['student_id']) ? 'selected' : '';
            ?>
            <option value="<?= (int)$s['student_id'] ?>" <?= $sel ?>><?= e($s['name']) ?></option>
            <?php endwhile; ?>
        </select>
    </form>
</div>

<?php if ($selected_student > 0): ?>
<div class="form-box" style="margin-bottom:20px; max-width:900px;">
    <h3 style="margin-top:0;margin-bottom:12px;font-size:16px;color:#1e293b;">&#128218; Step 2: Select Result to Edit</h3>
    <?php if (empty($results)): ?>
        <p style="color:#64748b;">No results found for this student.</p>
    <?php else: ?>
    <div class="table-box" style="margin-bottom:0;box-shadow:none;">
    <table>
        <thead>
            <tr><th>Course</th><th>Marks</th><th>Grade</th><th>Attempt</th><th>Exam</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php foreach ($results as $r): ?>
        <tr>
            <td><?= e($r['course_title']) ?></td>
            <td><b><?= number_format((float)$r['marks'], 2) ?></b></td>
            <td><?= e($r['grade']) ?></td>
            <td><?= (int)$r['attempt_no'] ?></td>
            <td><?= e($r['exam_month_year']) ?></td>
            <td><span class="badge <?= $r['result_status'] === 'PASS' ? 'badge-pass' : 'badge-fail' ?>"><?= e($r['result_status']) ?></span></td>
            <td>
                <a href="edit_standalone.php?student_id=<?= $selected_student ?>&id=<?= (int)$r['result_id'] ?>" class="btn btn-warning" style="padding:4px 12px;font-size:12px;">Edit</a>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($edit_row): ?>
<div class="form-box">
    <h3 style="margin-top:0;margin-bottom:12px;font-size:16px;color:#1e293b;">&#9998; Step 3: Update Result</h3>
    <div style="background:#f8fafc;border-radius:8px;padding:12px;margin-bottom:15px;border:1px solid #e2e8f0;">
        <b>Student:</b> <?= e($edit_row['name']) ?> &nbsp;|&nbsp;
        <b>Course:</b> <?= e($edit_row['course_title']) ?>
    </div>

    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="result_id" value="<?= (int)$edit_row['result_id'] ?>">

        <label for="marks">Marks (0 &ndash; 100)</label>
        <input id="marks" type="number" name="marks" min="0" max="100" step="0.01" value="<?= e($edit_row['marks']) ?>" required>

        <label for="attempt_no">Attempt Number</label>
        <input id="attempt_no" type="number" name="attempt_no" min="1" value="<?= (int)$edit_row['attempt_no'] ?>" required>

        <label for="exam_month_year">Exam Month / Year</label>
        <input id="exam_month_year" type="text" name="exam_month_year" value="<?= e($edit_row['exam_month_year']) ?>" required>

        <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
            &#128190; Update Result
        </button>
    </form>
</div>
<?php endif; ?>

</div>
</body>
</html>
