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
        $name   = trim((string)($_POST['faculty_name'] ?? ''));
        $dept   = trim((string)($_POST['department'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $mobile = trim((string)($_POST['mobile_number'] ?? ''));

        if ($name === '' || $dept === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $mobile === '') {
            $msgType = 'danger';
            $msgText = 'Please enter valid faculty details.';
        } else {
            $dup = $conn->prepare("SELECT faculty_id FROM faculty WHERE email = ? AND faculty_id != ? LIMIT 1");
            $dup->bind_param('si', $email, $id);
            $dup->execute();
            $exists = $dup->get_result()->num_rows > 0;
            $dup->close();

            if ($exists) {
                $msgType = 'danger';
                $msgText = 'Another faculty member already uses this email!';
            } else {
                $upd = $conn->prepare("UPDATE faculty SET faculty_name = ?, department = ?, email = ?, mobile_number = ? WHERE faculty_id = ?");
                $upd->bind_param('ssssi', $name, $dept, $email, $mobile, $id);
                $upd->execute();
                $upd->close();
                $msgType = 'success';
                $msgText = 'Faculty updated successfully!';
            }
        }
    }
}

$stmt = $conn->prepare("SELECT * FROM faculty WHERE faculty_id = ? LIMIT 1");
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
<title>Edit Faculty - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Edit Faculty</span>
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

    <label for="faculty_name">Faculty Name</label>
    <input id="faculty_name" type="text" name="faculty_name" value="<?= e($row['faculty_name']) ?>" required>

    <label for="department">Department</label>
    <select id="department" name="department" required>
        <?php
        $depts = ['CSE','ECE','EEE','MECH','CIVIL','IT','AIDS','AIML','CSD'];
        foreach ($depts as $d):
            $sel = ($row['department'] === $d) ? 'selected' : '';
        ?>
        <option value="<?= e($d) ?>" <?= $sel ?>><?= e($d) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($row['email']) ?>" required>

    <label for="mobile_number">Mobile Number</label>
    <input id="mobile_number" type="text" name="mobile_number" value="<?= e($row['mobile_number'] ?? '') ?>" maxlength="15" required>

    <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
        &#128190; Update Faculty
    </button>
</form>
</div>

</div>
</body>
</html>
