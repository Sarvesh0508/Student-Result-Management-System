<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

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
        $type   = trim((string)($_POST['malpractice_type'] ?? ''));
        $action = trim((string)($_POST['action_taken'] ?? ''));
        $sem    = (int)($_POST['semester'] ?? 0);

        if ($sem < 1 || $sem > 8 || $type === '' || $action === '') {
            $msgType = 'danger';
            $msgText = 'Please provide valid malpractice case details.';
        } else {
            $upd = $conn->prepare("UPDATE malpractice SET malpractice_type = ?, action_taken = ?, semester = ? WHERE malpractice_id = ?");
            $upd->bind_param('ssii', $type, $action, $sem, $id);
            $upd->execute();
            $upd->close();
            $msgType = 'success';
            $msgText = 'Malpractice case updated!';
        }
    }
}

$stmt = $conn->prepare("
    SELECT m.*, s.name, c.course_title
    FROM malpractice m
    JOIN student s ON m.student_id = s.student_id
    JOIN course c ON m.course_id = c.course_id
    WHERE m.malpractice_id = ?
    LIMIT 1
");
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
<title>Edit Malpractice - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Edit Malpractice Case</span>
    <a href="list.php" class="btn btn-dark">&#8592; Back</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="form-box">
    <div style="background:#f8fafc;border-radius:8px;padding:12px;margin-bottom:15px;border:1px solid #e2e8f0;">
        <b>Student:</b> <?= e($row['name']) ?> &nbsp;|&nbsp;
        <b>Course:</b> <?= e($row['course_title']) ?>
    </div>

    <form method="POST">
        <?= csrf_field() ?>

        <label for="semester">Semester</label>
        <input id="semester" type="number" name="semester" min="1" max="8" value="<?= (int)$row['semester'] ?>" required>

        <label for="malpractice_type">Malpractice Type</label>
        <select id="malpractice_type" name="malpractice_type" required>
            <?php
            $types = ['Copying in Exam','Mobile Phone Usage','Impersonation','Possession of Cheat Sheet','Plagiarism','Result Tampering','Other'];
            foreach ($types as $t):
                $sel = ($row['malpractice_type'] === $t) ? 'selected' : '';
            ?>
            <option value="<?= e($t) ?>" <?= $sel ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="action_taken">Action Taken</label>
        <select id="action_taken" name="action_taken" required>
            <?php
            $actions = ['Warning Issued','Result Withheld','Exam Cancelled','Suspended','Expelled','Under Investigation'];
            foreach ($actions as $a):
                $sel = ($row['action_taken'] === $a) ? 'selected' : '';
            ?>
            <option value="<?= e($a) ?>" <?= $sel ?>><?= e($a) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
            &#128190; Update Case
        </button>
    </form>
</div>

</div>
</body>
</html>
