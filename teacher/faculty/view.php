<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

$id = (int)($_GET['id'] ?? 0);
$fStmt = $conn->prepare("SELECT * FROM faculty WHERE faculty_id = ? LIMIT 1");
$fStmt->bind_param('i', $id);
$fStmt->execute();
$faculty = $fStmt->get_result()->fetch_assoc();
$fStmt->close();

if (!$faculty) {
    safe_redirect('list.php');
}

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unenroll_id'])) {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token.';
    } else {
        $eid = (int)$_POST['unenroll_id'];
        $conn->begin_transaction();
        try {
            $chk = $conn->prepare("SELECT student_id, course_id FROM enrollment WHERE enroll_id = ? AND faculty_id = ? FOR UPDATE");
            $chk->bind_param('ii', $eid, $id);
            $chk->execute();
            $eRow = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($eRow) {
                $sid = (int)$eRow['student_id'];
                $cid = (int)$eRow['course_id'];
                $rChk = $conn->prepare("SELECT COUNT(*) AS c FROM result WHERE student_id = ? AND course_id = ?");
                $rChk->bind_param('ii', $sid, $cid);
                $rChk->execute();
                $hasRes = (int)$rChk->get_result()->fetch_assoc()['c'];
                $rChk->close();

                if ($hasRes > 0) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'Cannot remove assignment — results already exist for this student and course.';
                } else {
                    $del = $conn->prepare("DELETE FROM enrollment WHERE enroll_id = ?");
                    $del->bind_param('i', $eid);
                    $del->execute();
                    $del->close();
                    $conn->commit();
                    safe_redirect("view.php?id=$id&unregistered=1");
                }
            } else {
                $conn->rollback();
            }
        } catch (Throwable $e) {
            $conn->rollback();
            $msgType = 'danger';
            $msgText = 'Could not remove assignment.';
        }
    }
}

if (isset($_GET['unregistered'])) {
    $msgType = 'success';
    $msgText = "Student removed from this faculty's course.";
}

$sStmt = $conn->prepare("
    SELECT s.student_id, s.name, c.course_title, c.course_code, c.semester, e.enroll_id
    FROM student s
    JOIN enrollment e ON s.student_id = e.student_id
    JOIN course c ON e.course_id = c.course_id
    WHERE e.faculty_id = ?
    ORDER BY c.semester, s.name
");
$sStmt->bind_param('i', $id);
$sStmt->execute();
$students = $sStmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View Faculty - ScoreHive</title>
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
    background: linear-gradient(135deg, #6366f1, #a855f7);
    display: flex; align-items: center; justify-content: center; color: white;
    font-size: 30px; font-weight: 800; flex-shrink: 0;
}
.section-title { font-size:18px; font-weight:800; color:#1e293b; margin:24px 0 12px; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Faculty Profile</span>
    <a href="list.php" class="btn btn-dark">&larr; Back to List</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="profile-header">
    <div class="avatar"><?= e(strtoupper(substr($faculty['faculty_name'], 0, 1))) ?></div>
    <div>
        <h2 style="margin:0; font-size:24px; font-weight:800;"><?= e($faculty['faculty_name']) ?></h2>
        <p style="margin:6px 0 0; opacity:0.85; font-size:14px;">&#127963; <?= e($faculty['department']) ?> Department</p>
        <div style="margin-top:10px; display:flex; flex-wrap:wrap; gap:15px; font-size:13px; opacity:0.9;">
            <span>&#9993; <?= e($faculty['email']) ?></span>
            <span>&#128241; <?= e($faculty['mobile_number'] ?? 'N/A') ?></span>
        </div>
    </div>
</div>

<div class="section-title">&#128104;&#8205;&#127891; Students Handled (<?= $students->num_rows ?>)</div>
<div class="table-box">
    <table>
        <thead>
            <tr><th>#</th><th>Student Name</th><th>Course Handled</th><th>Semester</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php if ($students->num_rows > 0): ?>
            <?php $i = 1; while ($s = $students->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><b><?= e($s['name']) ?></b></td>
                <td>
                    <div style="font-weight:600;"><?= e($s['course_title']) ?></div>
                    <div style="font-size:12px; color:#64748b;"><?= e($s['course_code']) ?></div>
                </td>
                <td>Semester <?= (int)$s['semester'] ?></td>
                <td style="display:flex; gap:6px; flex-wrap:wrap;">
                    <a href="../students/view.php?id=<?= (int)$s['student_id'] ?>" class="btn btn-primary" style="padding:5px 10px; font-size:12px;">Profile</a>
                    <form method="POST" class="inline-form" onsubmit="return confirm('Remove this student from this faculty course?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="unenroll_id" value="<?= (int)$s['enroll_id'] ?>">
                        <button type="submit" class="btn btn-danger" style="padding:5px 10px; font-size:12px;">Remove</button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="5" class="empty-state">No students assigned to this faculty yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

</div>
</body>
</html>
