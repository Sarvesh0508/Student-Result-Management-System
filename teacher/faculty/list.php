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
        $chk = $conn->prepare("SELECT COUNT(*) AS c FROM enrollment WHERE faculty_id = ?");
        $chk->bind_param('i', $did);
        $chk->execute();
        $has = (int)$chk->get_result()->fetch_assoc()['c'];
        $chk->close();

        if ($has > 0) {
            $msgType = 'danger';
            $msgText = 'Cannot delete — faculty has enrolled courses!';
        } else {
            $del = $conn->prepare("DELETE FROM faculty WHERE faculty_id = ?");
            $del->bind_param('i', $did);
            $del->execute();
            $del->close();
            safe_redirect('list.php?deleted=1');
        }
    }
}

if (isset($_GET['deleted'])) {
    $msgType = 'success';
    $msgText = 'Faculty deleted successfully!';
}

$rows = $conn->query("
    SELECT f.*, COUNT(e.enroll_id) AS courses
    FROM faculty f
    LEFT JOIN enrollment e ON f.faculty_id = e.faculty_id
    GROUP BY f.faculty_id, f.faculty_name, f.department, f.email, f.mobile_number
    ORDER BY f.faculty_name
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Faculty - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Faculty</span>
    <a href="add.php" class="btn btn-success">+ Add Faculty</a>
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
            <th>#</th><th>Name</th><th>Department</th>
            <th>Email</th><th>Mobile</th><th>Courses</th><th>Action</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; while ($f = $rows->fetch_assoc()): ?>
    <tr>
        <td><?= $i++ ?></td>
        <td><b><?= e($f['faculty_name']) ?></b></td>
        <td><?= e($f['department']) ?></td>
        <td><?= e($f['email']) ?></td>
        <td><?= e($f['mobile_number'] ?? '-') ?></td>
        <td><?= (int)$f['courses'] ?> assignment(s)</td>
        <td style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="view.php?id=<?= (int)$f['faculty_id'] ?>" class="btn btn-primary" style="padding:5px 10px;font-size:12px;">View</a>
            <a href="edit.php?id=<?= (int)$f['faculty_id'] ?>" class="btn btn-warning" style="padding:5px 10px;font-size:12px;">Edit</a>
            <form method="POST" class="inline-form" onsubmit="return confirm('Delete this faculty member?');">
                <?= csrf_field() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$f['faculty_id'] ?>">
                <button type="submit" class="btn btn-danger" style="padding:5px 10px;font-size:12px;">Delete</button>
            </form>
        </td>
    </tr>
    <?php endwhile; ?>
    <?php if ($i === 1): ?>
    <tr><td colspan="7" class="empty-state">No faculty records found.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

</div>
</body>
</html>
