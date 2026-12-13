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
        $sid  = (int)($_POST['student_id'] ?? 0);
        $cid  = (int)($_POST['course_id'] ?? 0);
        $sem  = (int)($_POST['semester'] ?? 0);
        $type = trim((string)($_POST['malpractice_type'] ?? ''));
        $act  = trim((string)($_POST['action_taken'] ?? ''));

        if ($sid <= 0 || $cid <= 0 || $sem < 1 || $sem > 8 || $type === '' || $act === '') {
            $msgType = 'danger';
            $msgText = 'Please complete all fields with valid selections.';
        } else {
            $ins = $conn->prepare(
                "INSERT INTO malpractice (student_id, course_id, semester, malpractice_type, action_taken)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $ins->bind_param('iiiss', $sid, $cid, $sem, $type, $act);
            $ins->execute();
            $ins->close();
            $msgType = 'success';
            $msgText = 'Malpractice case recorded successfully.';
        }
    }
}

$students = $conn->query("SELECT student_id, name FROM student ORDER BY name");
$courses  = $conn->query("SELECT course_id, course_title FROM course ORDER BY course_title");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Add Malpractice - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Add Malpractice Case</span>
    <a href="list.php" class="btn btn-dark">&#8592; Back</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="form-box">
<form method="POST">
    <?= csrf_field() ?>

    <label for="student_id">Student</label>
    <select id="student_id" name="student_id" required>
        <option value="">-- Select Student --</option>
        <?php while ($s = $students->fetch_assoc()): ?>
        <option value="<?= (int)$s['student_id'] ?>"><?= e($s['name']) ?></option>
        <?php endwhile; ?>
    </select>

    <label for="course_id">Course</label>
    <select id="course_id" name="course_id" required>
        <option value="">-- Select Course --</option>
        <?php while ($c = $courses->fetch_assoc()): ?>
        <option value="<?= (int)$c['course_id'] ?>"><?= e($c['course_title']) ?></option>
        <?php endwhile; ?>
    </select>

    <label for="semester">Semester</label>
    <input id="semester" type="number" name="semester" min="1" max="8" required>

    <label for="malpractice_type">Malpractice Type</label>
    <select id="malpractice_type" name="malpractice_type" required>
        <option value="">-- Select Type --</option>
        <option>Copying in Exam</option>
        <option>Mobile Phone Usage</option>
        <option>Impersonation</option>
        <option>Possession of Cheat Sheet</option>
        <option>Plagiarism</option>
        <option>Other</option>
    </select>

    <label for="action_taken">Action Taken</label>
    <select id="action_taken" name="action_taken" required>
        <option value="">-- Select Action --</option>
        <option>Warning Issued</option>
        <option>Result Withheld</option>
        <option>Exam Cancelled</option>
        <option>Suspended</option>
        <option>Under Investigation</option>
    </select>

    <button type="submit" class="btn btn-danger" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
        &#128683; Record Case
    </button>
</form>
</div>

</div>
</body>
</html>
