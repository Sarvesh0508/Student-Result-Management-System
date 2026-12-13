<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM student WHERE student_id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    safe_redirect('list.php');
}

$stats = get_student_summary_stats($conn, $id);
$latestResults = get_student_latest_results($conn, $id);

$enrollStmt = $conn->prepare("
    SELECT e.enroll_id, e.enroll_status,
           c.course_title, c.course_code, c.semester, c.credit, c.category,
           f.faculty_name, f.department AS faculty_dept
    FROM enrollment e
    JOIN course c ON e.course_id = c.course_id
    LEFT JOIN faculty f ON e.faculty_id = f.faculty_id
    WHERE e.student_id = ?
    ORDER BY c.semester, c.course_title
");
$enrollStmt->bind_param('i', $id);
$enrollStmt->execute();
$enrollRes = $enrollStmt->get_result();
$enrollments_by_sem = [];
while ($eRow = $enrollRes->fetch_assoc()) {
    $enrollments_by_sem[(int)$eRow['semester']][] = $eRow;
}
$enrollStmt->close();

$semStmt = $conn->prepare("SELECT * FROM semester_result WHERE student_id = ? ORDER BY semester");
$semStmt->bind_param('i', $id);
$semStmt->execute();
$semRes = $semStmt->get_result();
$semRows = [];
while ($sr = $semRes->fetch_assoc()) {
    $semRows[] = $sr;
}
$semStmt->close();

$malStmt = $conn->prepare("SELECT m.*, c.course_title FROM malpractice m JOIN course c ON m.course_id = c.course_id WHERE m.student_id = ?");
$malStmt->bind_param('i', $id);
$malStmt->execute();
$malRes = $malStmt->get_result();
$malRows = [];
while ($mr = $malRes->fetch_assoc()) {
    $malRows[] = $mr;
}
$malStmt->close();

$results_by_sem = [];
foreach ($latestResults as $lr) {
    $results_by_sem[(int)$lr['semester']][] = $lr;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($student['name']) ?> - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
<style>
.profile-header {
    background: linear-gradient(135deg, #1e293b, #0f172a);
    border-radius: 16px; padding: 28px; display: flex; align-items: center; flex-wrap:wrap; gap: 22px;
    margin-bottom: 24px; color: white; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.2);
}
.avatar {
    width: 78px; height: 78px; border-radius: 20px;
    background: linear-gradient(135deg, #ff8c00, #f59e0b);
    display: flex; align-items: center; justify-content: center; color: white;
    font-size: 32px; font-weight: 800; flex-shrink: 0;
}
.summary-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:14px; margin-bottom:28px; }
.sum-card { background:white; border-radius:14px; padding:18px; display:flex; align-items:center; gap:14px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color); }
.sum-icon { width:48px; height:48px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; background:#f1f5f9; }
.sum-val { font-size:24px; font-weight:800; color:#1e293b; line-height:1.1; }
.sum-lbl { font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase; }
.section-title { font-size:18px; font-weight:800; color:#1e293b; margin:24px 0 12px; }
.sem-header { background: #f8fafc; color: #334155; padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-weight: 800; font-size: 14px; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Student Profile</span>
    <a href="list.php" class="btn btn-dark">&larr; Back to Students</a>
</div>

<div class="profile-header">
    <div class="avatar"><?= e(strtoupper(substr($student['name'], 0, 1))) ?></div>
    <div style="flex:1;">
        <div style="font-size:24px; font-weight:800;"><?= e($student['name']) ?></div>
        <div style="font-size:14px; color:#cbd5e1; margin-top:4px;">
            <?= e($student['department']) ?> &bull; Batch <?= e($student['batch'] ?? 'N/A') ?> &bull; <?= e($student['mobile_number']) ?> &bull; <?= e($student['email']) ?>
        </div>
        <div style="font-size:14px; color:#e2e8f0; margin-top:6px;">
            Register No: <b style="color:#fcd34d;"><?= e($student['register_number']) ?></b>
            &bull; CGPA: <b style="color:#fcd34d;"><?= e($stats['cgpa']) ?></b>
            &bull; SGPA: <b style="color:#fcd34d;"><?= e($stats['sgpa']) ?></b>
        </div>
    </div>
</div>

<div class="summary-grid">
    <div class="sum-card"><div class="sum-icon">&#128218;</div><div><div class="sum-val"><?= $stats['total'] ?></div><div class="sum-lbl">Subjects</div></div></div>
    <div class="sum-card"><div class="sum-icon">&#9989;</div><div><div class="sum-val"><?= $stats['pass'] ?></div><div class="sum-lbl">Passed</div></div></div>
    <div class="sum-card"><div class="sum-icon">&#128201;</div><div><div class="sum-val"><?= $stats['fail'] ?></div><div class="sum-lbl">Failed</div></div></div>
    <div class="sum-card"><div class="sum-icon">&#128202;</div><div><div class="sum-val"><?= e($stats['avg_marks']) ?></div><div class="sum-lbl">Avg Marks</div></div></div>
    <div class="sum-card"><div class="sum-icon">&#9888;</div><div><div class="sum-val"><?= $stats['backlogs'] ?></div><div class="sum-lbl">Backlogs</div></div></div>
</div>

<?php if (!empty($enrollments_by_sem)): ?>
<div class="section-title">&#128218; Enrolled Courses</div>
<?php foreach ($enrollments_by_sem as $sem => $courses): ?>
<div class="table-box">
    <div class="sem-header">Semester <?= (int)$sem ?></div>
    <table>
        <thead>
            <tr><th>#</th><th>Course Code</th><th>Course Title</th><th>Credits</th><th>Category</th><th>Faculty</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php $i = 1; foreach ($courses as $eRow): ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><b><?= e($eRow['course_code']) ?></b></td>
            <td><?= e($eRow['course_title']) ?></td>
            <td><?= (int)$eRow['credit'] ?></td>
            <td><span class="badge badge-none"><?= e($eRow['category']) ?></span></td>
            <td><?= e($eRow['faculty_name'] ?? '-') ?></td>
            <td><span class="badge badge-pass"><?= e($eRow['enroll_status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if (!empty($semRows)): ?>
<div class="section-title">&#128200; Semester Performance</div>
<div class="table-box">
    <table>
        <thead><tr><th>Semester</th><th>SGPA</th><th>CGPA</th><th>Backlogs</th></tr></thead>
        <tbody>
        <?php foreach ($semRows as $sr): ?>
        <tr>
            <td><b>Semester <?= (int)$sr['semester'] ?></b></td>
            <td style="font-weight:800; color:#f59e0b;"><?= number_format((float)$sr['sgpa'], 2) ?></td>
            <td style="font-weight:800; color:#2563eb;"><?= number_format((float)$sr['cgpa'], 2) ?></td>
            <td>
                <?php if ((int)$sr['backlog_count'] > 0): ?>
                    <span class="badge badge-active"><?= (int)$sr['backlog_count'] ?> Active</span>
                <?php else: ?>
                    <span class="badge badge-pass">Clear</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if (!empty($results_by_sem)): ?>
<div class="section-title">&#128196; Result Details (Latest Attempt)</div>
<?php foreach ($results_by_sem as $sem => $results): ?>
<div class="table-box">
    <div class="sem-header">Semester <?= (int)$sem ?></div>
    <table>
        <thead>
            <tr><th>#</th><th>Course</th><th>Faculty</th><th>Marks</th><th>Grade</th><th>Attempt</th><th>Status</th><th>Backlog</th><th>Exam</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php $i = 1; foreach ($results as $r): ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><b><?= e($r['course_title']) ?></b><br><small style="color:#64748b;"><?= e($r['course_code']) ?></small></td>
            <td><?= e($r['faculty_name'] ?? '-') ?></td>
            <td><b><?= number_format((float)$r['marks'], 2) ?></b></td>
            <td><?= e($r['grade']) ?></td>
            <td><?= (int)$r['attempt_no'] ?></td>
            <td><span class="badge badge-<?= $r['result_status'] === 'PASS' ? 'pass' : 'fail' ?>"><?= e($r['result_status']) ?></span></td>
            <td><span class="badge badge-<?= strtolower((string)$r['backlog_status']) ?>"><?= e($r['backlog_status']) ?></span></td>
            <td><?= e($r['exam_month_year']) ?></td>
            <td><a href="../results/edit.php?id=<?= (int)$r['result_id'] ?>" class="btn btn-warning" style="padding:4px 10px;font-size:12px;">Edit</a></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if (!empty($malRows)): ?>
<div class="section-title" style="color:#dc2626;">&#128683; Malpractice Cases</div>
<div class="table-box" style="border-color:#fca5a5;">
    <table>
        <thead><tr><th>#</th><th>Course</th><th>Semester</th><th>Type</th><th>Action Taken</th></tr></thead>
        <tbody>
        <?php $i = 1; foreach ($malRows as $m): ?>
        <tr style="background:#fef2f2;">
            <td><?= $i++ ?></td>
            <td><b><?= e($m['course_title']) ?></b></td>
            <td>Semester <?= (int)$m['semester'] ?></td>
            <td><span class="badge badge-fail"><?= e($m['malpractice_type']) ?></span></td>
            <td><?= e($m['action_taken']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

</div>
</body>
</html>
