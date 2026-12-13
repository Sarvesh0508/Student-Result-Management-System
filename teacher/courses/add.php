<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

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
            $msgText = 'Please provide valid course code, title, credits (1-10), and semester (1-8).';
        } else {
            $dup = $conn->prepare("SELECT course_id FROM course WHERE course_code = ? LIMIT 1");
            $dup->bind_param('s', $code);
            $dup->execute();
            $exists = $dup->get_result()->num_rows > 0;
            $dup->close();

            if ($exists) {
                $msgType = 'danger';
                $msgText = "Course code $code already exists.";
            } else {
                $ins = $conn->prepare(
                    "INSERT INTO course (course_code, course_title, credit, category, semester) VALUES (?, ?, ?, ?, ?)"
                );
                $ins->bind_param('ssisi', $code, $title, $credit, $cat, $sem);
                $ins->execute();
                $ins->close();
                $msgType = 'success';
                $msgText = "Course '$title' added successfully!";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Add Course - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Add New Course</span>
    <a href="list.php" class="btn btn-dark">&#8592; Back to List</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
    <?php if ($msgType === 'success'): ?>
        &nbsp; <a href="list.php">View all courses &rarr;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="form-box">
<form method="POST">
    <?= csrf_field() ?>

    <label for="course_code">Course Code</label>
    <input id="course_code" type="text" name="course_code" value="<?= e($_POST['course_code'] ?? '') ?>" placeholder="e.g. DBMS101" required>

    <label for="course_title">Course Title</label>
    <input id="course_title" type="text" name="course_title" value="<?= e($_POST['course_title'] ?? '') ?>" placeholder="e.g. Database Management Systems" required>

    <label for="semester">Semester</label>
    <select id="semester" name="semester" required>
        <option value="">-- Select Semester --</option>
        <?php for ($s = 1; $s <= 8; $s++): ?>
        <option value="<?= $s ?>" <?= (int)($_POST['semester'] ?? 0) === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
        <?php endfor; ?>
    </select>

    <label for="credit">Credits</label>
    <select id="credit" name="credit" required>
        <?php for ($c = 1; $c <= 5; $c++): ?>
        <option value="<?= $c ?>" <?= (int)($_POST['credit'] ?? 3) === $c ? 'selected' : '' ?>><?= $c ?> Credit<?= $c > 1 ? 's' : '' ?></option>
        <?php endfor; ?>
    </select>

    <label for="category">Category</label>
    <select id="category" name="category" required>
        <?php
        $cats = ['Core','Theory','Elective','Lab','Professional Core','Allied','Foundation','Open Elective'];
        foreach ($cats as $cat):
            $sel = (($_POST['category'] ?? '') === $cat) ? 'selected' : '';
        ?>
        <option value="<?= e($cat) ?>" <?= $sel ?>><?= e($cat) ?></option>
        <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn-success" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
        &#10003; Add Course
    </button>
</form>
</div>

</div>
</body>
</html>
