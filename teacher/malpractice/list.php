<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token.';
    } else {
        $did = (int)$_POST['delete_id'];
        $del = $conn->prepare("DELETE FROM malpractice WHERE malpractice_id = ?");
        $del->bind_param('i', $did);
        $del->execute();
        $del->close();
        safe_redirect('list.php?deleted=1');
    }
}

if (isset($_GET['deleted'])) {
    $msgType = 'success';
    $msgText = 'Malpractice case deleted!';
}

$rows = $conn->query("
    SELECT m.*, s.name, c.course_title
    FROM malpractice m
    JOIN student s ON m.student_id = s.student_id
    JOIN course c ON m.course_id = c.course_id
    ORDER BY m.malpractice_id DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Malpractice - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Malpractice Cases</span>
    <a href="add.php" class="btn btn-danger">+ Add Case</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="table-box">
<table>
    <thead>
        <tr>
            <th>#</th><th>Student</th><th>Course</th>
            <th>Semester</th><th>Type</th><th>Action Taken</th><th>Action</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; while ($r = $rows->fetch_assoc()): ?>
    <tr>
        <td><?= $i++ ?></td>
        <td><b><?= e($r['name']) ?></b></td>
        <td><?= e($r['course_title']) ?></td>
        <td>Semester <?= (int)$r['semester'] ?></td>
        <td><span class="badge badge-fail"><?= e($r['malpractice_type']) ?></span></td>
        <td><?= e($r['action_taken']) ?></td>
        <td style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="edit_malpractice.php?id=<?= (int)$r['malpractice_id'] ?>" class="btn btn-warning" style="padding:5px 10px;font-size:12px;">Edit</a>
            <form method="POST" class="inline-form" onsubmit="return confirm('Delete this malpractice case?');">
                <?= csrf_field() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$r['malpractice_id'] ?>">
                <button type="submit" class="btn btn-danger" style="padding:5px 10px;font-size:12px;">Delete</button>
            </form>
        </td>
    </tr>
    <?php endwhile; ?>
    <?php if ($i === 1): ?>
    <tr><td colspan="7" class="empty-state">No malpractice cases recorded.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

</div>
</body>
</html>
