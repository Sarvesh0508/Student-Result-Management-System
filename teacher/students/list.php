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
        $conn->begin_transaction();
        try {
            $resStmt = $conn->prepare("SELECT COUNT(*) AS c FROM result WHERE student_id = ?");
            $resStmt->bind_param('i', $did);
            $resStmt->execute();
            $hasResults = (int)$resStmt->get_result()->fetch_assoc()['c'];
            $resStmt->close();

            if ($hasResults > 0) {
                $conn->rollback();
                $msgType = 'danger';
                $msgText = 'Cannot delete — this student has results entered!';
            } else {
                $emailStmt = $conn->prepare("SELECT email FROM student WHERE student_id = ? LIMIT 1");
                $emailStmt->bind_param('i', $did);
                $emailStmt->execute();
                $sRow = $emailStmt->get_result()->fetch_assoc();
                $emailStmt->close();

                foreach ([
                    "DELETE FROM enrollment WHERE student_id = ?",
                    "DELETE FROM semester_result WHERE student_id = ?",
                    "DELETE FROM malpractice WHERE student_id = ?",
                    "DELETE FROM student WHERE student_id = ?",
                ] as $delSql) {
                    $dStmt = $conn->prepare($delSql);
                    $dStmt->bind_param('i', $did);
                    $dStmt->execute();
                    $dStmt->close();
                }

                if ($sRow && !empty($sRow['email'])) {
                    $uStmt = $conn->prepare("DELETE FROM users WHERE email = ? AND role = 'student'");
                    $uStmt->bind_param('s', $sRow['email']);
                    $uStmt->execute();
                    $uStmt->close();
                }

                $conn->commit();
                safe_redirect('list.php?deleted=1');
            }
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Student delete failed: ' . $e->getMessage());
            $msgType = 'danger';
            $msgText = 'Could not delete student.';
        }
    }
}

if (isset($_GET['deleted'])) {
    $msgType = 'success';
    $msgText = 'Student deleted successfully!';
}
if (isset($_GET['added'])) {
    $msgType = 'success';
    $msgText = 'Student added successfully!';
}

$search = trim((string)($_GET['search'] ?? ''));
if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = $conn->prepare(
        "SELECT * FROM student
         WHERE name LIKE ? OR department LIKE ? OR register_number LIKE ? OR email LIKE ?
         ORDER BY name"
    );
    $stmt->bind_param('ssss', $like, $like, $like, $like);
    $stmt->execute();
    $rows = $stmt->get_result();
} else {
    $rows = $conn->query("SELECT * FROM student ORDER BY name");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Students - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Students</span>
    <a href="add.php" class="btn btn-success">+ Add Student</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET" style="display:flex;gap:10px;width:100%;flex-wrap:wrap;">
        <input type="text" name="search" placeholder="Search by name, reg no, or department..."
               value="<?= e($search) ?>">
        <button type="submit" class="btn btn-primary">Search</button>
        <a href="list.php" class="btn btn-dark">Reset</a>
    </form>
</div>

<div class="table-box">
<table>
    <thead>
        <tr>
            <th>#</th><th>Reg. No.</th><th>Name</th><th>Department</th><th>Batch</th>
            <th>Mobile</th><th>Email</th><th>Action</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; while ($s = $rows->fetch_assoc()): ?>
    <tr>
        <td><?= $i++ ?></td>
        <td style="font-weight:700; color:#2563eb;"><?= e($s['register_number'] ?? 'N/A') ?></td>
        <td>
            <b><?= e($s['name']) ?></b>
            <?php if (!empty($s['is_detained'])): ?>
                <span class="badge badge-fail" style="margin-left:6px;">DETAINED</span>
            <?php endif; ?>
        </td>
        <td><?= e($s['department']) ?></td>
        <td><?= e($s['batch'] ?? 'N/A') ?></td>
        <td><?= e($s['mobile_number']) ?></td>
        <td><?= e($s['email']) ?></td>
        <td style="display:flex;gap:6px;flex-wrap:wrap;">
            <a href="view.php?id=<?= (int)$s['student_id'] ?>" class="btn btn-primary" style="padding:5px 10px;font-size:12px;">View</a>
            <a href="edit.php?id=<?= (int)$s['student_id'] ?>" class="btn btn-warning" style="padding:5px 10px;font-size:12px;">Edit</a>
            <form method="POST" class="inline-form" onsubmit="return confirm('Delete this student? This cannot be undone!');">
                <?= csrf_field() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$s['student_id'] ?>">
                <button type="submit" class="btn btn-danger" style="padding:5px 10px;font-size:12px;">Delete</button>
            </form>
        </td>
    </tr>
    <?php endwhile; ?>
    <?php if ($i === 1): ?>
    <tr><td colspan="8" class="empty-state">No students found.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

</div>
</body>
</html>
