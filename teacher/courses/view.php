<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

$id = (int)($_GET['id'] ?? 0);
$cStmt = $conn->prepare("SELECT * FROM course WHERE course_id = ? LIMIT 1");
$cStmt->bind_param('i', $id);
$cStmt->execute();
$course = $cStmt->get_result()->fetch_assoc();
$cStmt->close();

if (!$course) {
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
            $eStmt = $conn->prepare("SELECT student_id FROM enrollment WHERE enroll_id = ? AND course_id = ? FOR UPDATE");
            $eStmt->bind_param('ii', $eid, $id);
            $eStmt->execute();
            $eRow = $eStmt->get_result()->fetch_assoc();
            $eStmt->close();

            if ($eRow) {
                $sid = (int)$eRow['student_id'];
                $rStmt = $conn->prepare("SELECT COUNT(*) AS c FROM result WHERE student_id = ? AND course_id = ?");
                $rStmt->bind_param('ii', $sid, $id);
                $rStmt->execute();
                $hasRes = (int)$rStmt->get_result()->fetch_assoc()['c'];
                $rStmt->close();

                if ($hasRes > 0) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'Cannot remove student — they already have results entered for this course!';
                } else {
                    $dStmt = $conn->prepare("DELETE FROM enrollment WHERE enroll_id = ?");
                    $dStmt->bind_param('i', $eid);
                    $dStmt->execute();
                    $dStmt->close();
                    $conn->commit();
                    safe_redirect("view.php?id=$id&unregistered=1");
                }
            } else {
                $conn->rollback();
            }
        } catch (Throwable $e) {
            $conn->rollback();
            $msgType = 'danger';
            $msgText = 'Error removing student from course.';
        }
    }
}

if (isset($_GET['unregistered'])) {
    $msgType = 'success';
    $msgText = 'Student removed from this course.';
}

$sStmt = $conn->prepare("
    SELECT e.enroll_id, s.name, s.register_number, s.student_id, s.department, s.batch
    FROM enrollment e
    JOIN student s ON e.student_id = s.student_id
    WHERE e.course_id = ?
    ORDER BY s.name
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
<title>View Course - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
<style>
.course-header {
    background: linear-gradient(135deg, #0f172a, #1e293b);
    border-radius: 16px; padding: 28px; margin-bottom: 24px; color: white;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.2);
}
.course-title-large { font-size: 26px; font-weight: 800; margin: 0 0 10px; }
.course-meta { display: flex; flex-wrap:wrap; gap: 18px; font-size: 14px; opacity: 0.85; font-weight: 500; }
.section-title { font-size:18px; font-weight:800; color:#1e293b; margin:24px 0 12px; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Course Details</span>
    <a href="list.php" class="btn btn-dark">&larr; Back to Courses</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="course-header">
    <div style="font-size:12px;color:#60a5fa;font-weight:800;text-transform:uppercase;letter-spacing:2px;margin-bottom:6px;">
        <?= e($course['course_code']) ?>
    </div>
    <h1 class="course-title-large"><?= e($course['course_title']) ?></h1>
    <div class="course-meta">
        <span>&#128218; Semester <?= (int)$course['semester'] ?></span>
        <span>&#11088; <?= (int)$course['credit'] ?> Credits</span>
        <span>&#127991; <?= e($course['category'] ?? 'Core') ?></span>
    </div>
</div>

<div class="section-title">&#128101; Enrolled Students (<?= $students->num_rows ?>)</div>
<div class="table-box">
    <table>
        <thead>
            <tr><th>#</th><th>Reg. No.</th><th>Student Name</th><th>Dept / Batch</th><th style="text-align:center;">Action</th></tr>
        </thead>
        <tbody>
        <?php if ($students->num_rows > 0): ?>
            <?php $i = 1; while ($s = $students->fetch_assoc()): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td style="font-weight:700; color:#2563eb;"><?= e($s['register_number'] ?? 'N/A') ?></td>
                <td><b><?= e($s['name']) ?></b></td>
                <td><?= e($s['department']) ?> (<?= e($s['batch']) ?>)</td>
                <td style="text-align:center; display:flex; justify-content:center; gap:6px; flex-wrap:wrap;">
                    <a href="../students/view.php?id=<?= (int)$s['student_id'] ?>" class="btn btn-primary" style="padding:5px 10px; font-size:12px;">Profile</a>
                    <form method="POST" class="inline-form" onsubmit="return confirm('Remove this student from the course?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="unenroll_id" value="<?= (int)$s['enroll_id'] ?>">
                        <button type="submit" class="btn btn-danger" style="padding:5px 10px; font-size:12px;">Remove</button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="5" class="empty-state">No students enrolled in this course yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

</div>
</body>
</html>
