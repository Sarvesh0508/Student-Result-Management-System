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
            $rStmt = $conn->prepare("SELECT COUNT(*) AS c FROM result WHERE course_id = ?");
            $rStmt->bind_param('i', $did);
            $rStmt->execute();
            $hasRes = (int)$rStmt->get_result()->fetch_assoc()['c'];
            $rStmt->close();

            $mStmt = $conn->prepare("SELECT COUNT(*) AS c FROM malpractice WHERE course_id = ?");
            $mStmt->bind_param('i', $did);
            $mStmt->execute();
            $hasMal = (int)$mStmt->get_result()->fetch_assoc()['c'];
            $mStmt->close();

            if ($hasRes > 0 || $hasMal > 0) {
                $conn->rollback();
                $msgType = 'danger';
                $msgText = 'Cannot delete — this course has results or malpractice records!';
            } else {
                $eDel = $conn->prepare("DELETE FROM enrollment WHERE course_id = ?");
                $eDel->bind_param('i', $did);
                $eDel->execute();
                $eDel->close();

                $cDel = $conn->prepare("DELETE FROM course WHERE course_id = ?");
                $cDel->bind_param('i', $did);
                $cDel->execute();
                $cDel->close();

                $conn->commit();
                safe_redirect('list.php?deleted=1');
            }
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Course delete failed: ' . $e->getMessage());
            $msgType = 'danger';
            $msgText = 'Error deleting course.';
        }
    }
}

if (isset($_GET['deleted'])) {
    $msgType = 'success';
    $msgText = 'Course deleted successfully!';
}

$search = trim((string)($_GET['search'] ?? ''));
$semFilter = (int)($_GET['semester'] ?? 0);

$sql = "
    SELECT c.*, COUNT(e.enroll_id) AS enrolled_count
    FROM course c
    LEFT JOIN enrollment e ON c.course_id = e.course_id
    WHERE 1=1
";
$types = '';
$params = [];

if ($search !== '') {
    $sql .= " AND (c.course_title LIKE ? OR c.course_code LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($semFilter > 0) {
    $sql .= " AND c.semester = ?";
    $types .= 'i';
    $params[] = $semFilter;
}
$sql .= " GROUP BY c.course_id ORDER BY c.semester, c.course_code";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rows = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Courses - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Courses</span>
    <a href="add.php" class="btn btn-success">+ Add Course</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="filter-bar">
<form method="GET" style="display:flex;gap:10px;width:100%;flex-wrap:wrap;">
    <input type="text" name="search" placeholder="Search by title or code..." value="<?= e($search) ?>">
    <select name="semester">
        <option value="">All Semesters</option>
        <?php for ($s = 1; $s <= 8; $s++): ?>
        <option value="<?= $s ?>" <?= $semFilter === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
        <?php endfor; ?>
    </select>
    <button type="submit" class="btn btn-primary">Filter</button>
    <a href="list.php" class="btn btn-dark">Reset</a>
</form>
</div>

<div class="table-box">
<table>
    <thead>
        <tr>
            <th>#</th><th>Code</th><th>Title</th>
            <th>Semester</th><th>Credits</th><th>Category</th>
            <th>Enrolled</th><th>Action</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; while ($c = $rows->fetch_assoc()): ?>
    <tr>
        <td><?= $i++ ?></td>
        <td><b><?= e($c['course_code']) ?></b></td>
        <td><?= e($c['course_title']) ?></td>
        <td>Semester <?= (int)$c['semester'] ?></td>
        <td><?= (int)$c['credit'] ?></td>
        <td><span class="badge badge-none"><?= e($c['category'] ?? 'Core') ?></span></td>
        <td><?= (int)$c['enrolled_count'] ?> student(s)</td>
        <td style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="view.php?id=<?= (int)$c['course_id'] ?>" class="btn btn-primary" style="padding:5px 10px;font-size:12px;">View</a>
            <a href="edit_course.php?id=<?= (int)$c['course_id'] ?>" class="btn btn-warning" style="padding:5px 10px;font-size:12px;">Edit</a>
            <form method="POST" class="inline-form" onsubmit="return confirm('Delete this course?');">
                <?= csrf_field() ?>
                <input type="hidden" name="delete_id" value="<?= (int)$c['course_id'] ?>">
                <button type="submit" class="btn btn-danger" style="padding:5px 10px;font-size:12px;">Delete</button>
            </form>
        </td>
    </tr>
    <?php endwhile; ?>
    <?php if ($i === 1): ?>
    <tr><td colspan="8" class="empty-state">No courses found.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

</div>
</body>
</html>
