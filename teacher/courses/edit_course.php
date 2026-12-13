<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    safe_redirect('list.php');
}

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please try again.';
    } else {
        $code   = strtoupper(trim((string)($_POST['course_code'] ?? '')));
        $title  = trim((string)($_POST['course_title'] ?? ''));
        $credit = (int)($_POST['credit'] ?? 0);
        $cat    = trim((string)($_POST['category'] ?? 'Core'));
        $sem    = (int)($_POST['semester'] ?? 0);

        if ($code === '' || $title === '' || $credit < 1 || $credit > 10 || $sem < 1 || $sem > 8) {
            $msgType = 'danger';
            $msgText = 'Invalid course parameters.';
        } else {
            $conn->begin_transaction();
            try {
                $dup = $conn->prepare("SELECT course_id FROM course WHERE course_code = ? AND course_id != ? LIMIT 1");
                $dup->bind_param('si', $code, $id);
                $dup->execute();
                $exists = $dup->get_result()->num_rows > 0;
                $dup->close();

                if ($exists) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = "Course code $code is already used by another course.";
                } else {
                    $upd = $conn->prepare(
                        "UPDATE course SET course_code = ?, course_title = ?, credit = ?, category = ?, semester = ? WHERE course_id = ?"
                    );
                    $upd->bind_param('ssisii', $code, $title, $credit, $cat, $sem, $id);
                    $upd->execute();
                    $upd->close();

                    $aff = $conn->prepare("SELECT DISTINCT student_id FROM result WHERE course_id = ?");
                    $aff->bind_param('i', $id);
                    $aff->execute();
                    $affRes = $aff->get_result();
                    $sids = [];
                    while ($s = $affRes->fetch_assoc()) {
                        $sids[] = (int)$s['student_id'];
                    }
                    $aff->close();

                    foreach ($sids as $sid) {
                        recalculate_all_semesters($conn, $sid);
                    }

                    $conn->commit();
                    $msgType = 'success';
                    $msgText = 'Course updated and all affected student SGPA/CGPA recalculated!';
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Edit course failed: ' . $e->getMessage());
                $msgType = 'danger';
                $msgText = 'Could not update course.';
            }
        }
    }
}

$stmt = $conn->prepare("SELECT * FROM course WHERE course_id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    safe_redirect('list.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Course - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Edit Course</span>
    <a href="list.php" class="btn btn-dark">&#8592; Back to List</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="form-box">
<form method="POST">
    <?= csrf_field() ?>

    <label for="course_code">Course Code</label>
    <input id="course_code" type="text" name="course_code" value="<?= e($row['course_code']) ?>" required>

    <label for="course_title">Course Title</label>
    <input id="course_title" type="text" name="course_title" value="<?= e($row['course_title']) ?>" required>

    <label for="semester">Semester</label>
    <select id="semester" name="semester" required>
        <?php for ($s = 1; $s <= 8; $s++): ?>
        <option value="<?= $s ?>" <?= (int)$row['semester'] === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
        <?php endfor; ?>
    </select>

    <label for="credit">Credits</label>
    <select id="credit" name="credit" required>
        <?php for ($c = 1; $c <= 5; $c++): ?>
        <option value="<?= $c ?>" <?= (int)$row['credit'] === $c ? 'selected' : '' ?>><?= $c ?> Credit<?= $c > 1 ? 's' : '' ?></option>
        <?php endfor; ?>
    </select>

    <label for="category">Category</label>
    <select id="category" name="category" required>
        <?php
        $cats = ['Core','Theory','Elective','Lab','Professional Core','Allied','Foundation','Open Elective'];
        foreach ($cats as $cat):
            $sel = ($row['category'] === $cat) ? 'selected' : '';
        ?>
        <option value="<?= e($cat) ?>" <?= $sel ?>><?= e($cat) ?></option>
        <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
        &#128190; Update Course
    </button>
</form>
</div>

</div>
</body>
</html>
