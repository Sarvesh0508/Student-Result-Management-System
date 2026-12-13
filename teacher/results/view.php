<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token.';
    } else {
        $del_id = (int)$_POST['delete_id'];
        $conn->begin_transaction();
        try {
            $infoStmt = $conn->prepare("SELECT student_id, course_id, marks, result_status, grade FROM result WHERE result_id = ? FOR UPDATE");
            $infoStmt->bind_param('i', $del_id);
            $infoStmt->execute();
            $info = $infoStmt->get_result()->fetch_assoc();
            $infoStmt->close();

            if ($info) {
                $sid = (int)$info['student_id'];
                $cid = (int)$info['course_id'];

                $delStmt = $conn->prepare("DELETE FROM result WHERE result_id = ?");
                $delStmt->bind_param('i', $del_id);
                $delStmt->execute();
                $delStmt->close();

                sync_course_backlog_statuses($conn, $sid, $cid);
                recalculate_all_semesters($conn, $sid);

                record_result_audit($conn, [
                    'result_id'          => $del_id,
                    'student_id'         => $sid,
                    'course_id'          => $cid,
                    'changed_by_user_id' => $teacherUserId,
                    'changed_by_email'   => $teacherUserEmail,
                    'action_type'        => 'DELETE',
                    'old_marks'          => (float)$info['marks'],
                    'new_marks'          => null,
                    'old_status'         => (string)$info['result_status'],
                    'new_status'         => null,
                    'old_grade'          => (string)$info['grade'],
                    'new_grade'          => null,
                    'reason'             => 'Deleted via View Results',
                ]);
            }

            $conn->commit();
            safe_redirect('view.php?deleted=1');
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Delete result failed: ' . $e->getMessage());
            $msgType = 'danger';
            $msgText = 'Could not delete result.';
        }
    }
}

if (isset($_GET['deleted'])) {
    $msgType = 'success';
    $msgText = 'Result deleted and SGPA/CGPA recalculated!';
}

$search    = trim((string)($_GET['search'] ?? ''));
$statusF   = strtoupper(trim((string)($_GET['status'] ?? '')));
$backlogF  = strtoupper(trim((string)($_GET['backlog'] ?? '')));
$semFilter = (int)($_GET['semester'] ?? 0);

$sql = "
    SELECT r.result_id, st.name, st.student_id,
           c.course_title, r.marks, r.grade,
           r.attempt_no, r.result_status,
           r.backlog_status, r.exam_month_year,
           c.semester
    FROM result r
    INNER JOIN (
        SELECT student_id, course_id, MAX(attempt_no) AS max_attempt
        FROM result
        GROUP BY student_id, course_id
    ) rm ON r.student_id = rm.student_id AND r.course_id = rm.course_id AND r.attempt_no = rm.max_attempt
    JOIN student st ON r.student_id = st.student_id
    JOIN course c ON r.course_id = c.course_id
    WHERE 1=1
";

$types = '';
$params = [];
if ($search !== '') {
    $sql .= " AND (st.name LIKE ? OR c.course_title LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if (in_array($statusF, ['PASS', 'FAIL', 'WITHHELD', 'INCOMPLETE'], true)) {
    $sql .= " AND r.result_status = ?";
    $types .= 's';
    $params[] = $statusF;
}
if (in_array($backlogF, ['ACTIVE', 'CLEARED', 'NONE'], true)) {
    $sql .= " AND r.backlog_status = ?";
    $types .= 's';
    $params[] = $backlogF;
}
if ($semFilter > 0) {
    $sql .= " AND c.semester = ?";
    $types .= 'i';
    $params[] = $semFilter;
}
$sql .= " ORDER BY c.semester, st.name, c.course_title";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rows = $stmt->get_result();

// Recent Audit Trail
$auditRows = [];
try {
    $aChk = $conn->query("SHOW TABLES LIKE 'result_audit_log'");
    if ($aChk && $aChk->num_rows > 0) {
        $aRes = $conn->query("
            SELECT a.*, s.name AS student_name, c.course_code
            FROM result_audit_log a
            LEFT JOIN student s ON a.student_id = s.student_id
            LEFT JOIN course c ON a.course_id = c.course_id
            ORDER BY a.audit_id DESC
            LIMIT 10
        ");
        while ($ar = $aRes->fetch_assoc()) {
            $auditRows[] = $ar;
        }
    }
} catch (Throwable $e) {
    // non-fatal
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View Results - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>All Results (Latest Attempts)</span>
    <a href="enter.php" class="btn btn-success">+ Enter Result</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="filter-bar">
<form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;width:100%;">
    <input type="text" name="search" placeholder="Search student or course..." value="<?= e($search) ?>">
    <select name="status">
        <option value="">All Status</option>
        <option value="PASS" <?= $statusF === 'PASS' ? 'selected' : '' ?>>Pass</option>
        <option value="FAIL" <?= $statusF === 'FAIL' ? 'selected' : '' ?>>Fail</option>
        <option value="WITHHELD" <?= $statusF === 'WITHHELD' ? 'selected' : '' ?>>Withheld</option>
        <option value="INCOMPLETE" <?= $statusF === 'INCOMPLETE' ? 'selected' : '' ?>>Incomplete</option>
    </select>
    <select name="backlog">
        <option value="">All Backlogs</option>
        <option value="ACTIVE" <?= $backlogF === 'ACTIVE' ? 'selected' : '' ?>>Active</option>
        <option value="CLEARED" <?= $backlogF === 'CLEARED' ? 'selected' : '' ?>>Cleared</option>
        <option value="NONE" <?= $backlogF === 'NONE' ? 'selected' : '' ?>>None</option>
    </select>
    <select name="semester">
        <option value="">All Semesters</option>
        <?php for ($s = 1; $s <= 8; $s++): ?>
        <option value="<?= $s ?>" <?= $semFilter === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
        <?php endfor; ?>
    </select>
    <button type="submit" class="btn btn-primary">Filter</button>
    <a href="view.php" class="btn btn-dark">Reset</a>
</form>
</div>

<div class="table-box">
<table>
    <thead>
        <tr>
            <th>#</th><th>Sem</th><th>Student</th><th>Course</th><th>Marks</th>
            <th>Grade</th><th>Attempt</th><th>Status</th>
            <th>Backlog</th><th>Exam</th><th>Action</th>
        </tr>
    </thead>
    <tbody>
    <?php
    $i = 1; $last_sem = 0;
    while ($r = $rows->fetch_assoc()):
        if ((int)$r['semester'] !== $last_sem):
            $last_sem = (int)$r['semester'];
    ?>
    <tr style="background:#f8fafc; font-weight:800; color:#1e293b;">
        <td colspan="11" style="padding:10px 16px; border-bottom:2px solid #e2e8f0;">Semester <?= $last_sem ?></td>
    </tr>
    <?php endif; ?>
    <tr>
        <td><?= $i++ ?></td>
        <td style="font-weight:700; color:#2563eb;">S<?= (int)$r['semester'] ?></td>
        <td>
            <a href="../students/view.php?id=<?= (int)$r['student_id'] ?>" style="color:#2563eb;text-decoration:none;font-weight:600;">
                <?= e($r['name']) ?>
            </a>
        </td>
        <td><?= e($r['course_title']) ?></td>
        <td><b><?= number_format((float)$r['marks'], 2) ?></b></td>
        <td><?= e($r['grade']) ?></td>
        <td><?= (int)$r['attempt_no'] ?></td>
        <td><span class="badge <?= $r['result_status'] === 'PASS' ? 'badge-pass' : 'badge-fail' ?>"><?= e($r['result_status']) ?></span></td>
        <td><span class="badge badge-<?= strtolower((string)$r['backlog_status']) ?>"><?= e($r['backlog_status']) ?></span></td>
        <td><?= e($r['exam_month_year']) ?></td>
        <td style="display:flex;gap:6px;flex-wrap:wrap;">
            <a href="edit.php?id=<?= (int)$r['result_id'] ?>" class="btn btn-warning" style="padding:5px 10px;font-size:12px;">Edit</a>
            <form method="POST" class="inline-form" onsubmit="return confirm('Delete this result? SGPA/CGPA will be recalculated!');">
                <?= csrf_field() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$r['result_id'] ?>">
                <button type="submit" class="btn btn-danger" style="padding:5px 10px;font-size:12px;">Delete</button>
            </form>
        </td>
    </tr>
    <?php endwhile; ?>
    <?php if ($i === 1): ?>
    <tr><td colspan="11" class="empty-state">No results match your filter.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

<?php if (!empty($auditRows)): ?>
<div style="font-size:17px; font-weight:800; color:#1e293b; margin:28px 0 12px;">&#128221; Recent Marks Audit Trail</div>
<div class="table-box">
<table>
    <thead>
        <tr><th>Time</th><th>Action</th><th>Student</th><th>Course</th><th>Change</th><th>Modified By</th><th>Reason</th></tr>
    </thead>
    <tbody>
    <?php foreach ($auditRows as $ar): ?>
    <tr>
        <td style="font-size:12px;color:#64748b;"><?= e($ar['changed_at']) ?></td>
        <td><span class="badge badge-none"><?= e($ar['action_type']) ?></span></td>
        <td><b><?= e($ar['student_name'] ?? ('ID #' . $ar['student_id'])) ?></b></td>
        <td><?= e($ar['course_code'] ?? ('ID #' . $ar['course_id'])) ?></td>
        <td style="font-size:13px;">
            <?= $ar['old_marks'] !== null ? e($ar['old_marks']) . ' (' . e($ar['old_status']) . ')' : '—' ?>
            &rarr;
            <?= $ar['new_marks'] !== null ? '<b>' . e($ar['new_marks']) . ' (' . e($ar['new_status']) . ')</b>' : '<i>Deleted</i>' ?>
        </td>
        <td style="font-size:12px;"><?= e($ar['changed_by_email']) ?></td>
        <td style="font-size:12px;color:#475569;"><?= e($ar['reason'] ?? '-') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>

</div>
</body>
</html>
