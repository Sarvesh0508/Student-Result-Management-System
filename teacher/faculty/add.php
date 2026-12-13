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
        $name   = trim((string)($_POST['faculty_name'] ?? ''));
        $dept   = trim((string)($_POST['department'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $mobile = trim((string)($_POST['mobile_number'] ?? ''));

        if ($name === '' || $dept === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $mobile === '') {
            $msgType = 'danger';
            $msgText = 'Please fill in all fields with a valid email and mobile number.';
        } else {
            $dup = $conn->prepare("SELECT faculty_id FROM faculty WHERE email = ? LIMIT 1");
            $dup->bind_param('s', $email);
            $dup->execute();
            $exists = $dup->get_result()->num_rows > 0;
            $dup->close();

            if ($exists) {
                $msgType = 'danger';
                $msgText = 'Faculty with this email already exists!';
            } else {
                $ins = $conn->prepare(
                    "INSERT INTO faculty (faculty_name, department, email, mobile_number) VALUES (?, ?, ?, ?)"
                );
                $ins->bind_param('ssss', $name, $dept, $email, $mobile);
                $ins->execute();
                $ins->close();
                $msgType = 'success';
                $msgText = "Faculty '$name' added successfully!";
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
<title>Add Faculty - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Add Faculty</span>
    <a href="list.php" class="btn btn-dark">&#8592; Back to List</a>
</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
    <?php if ($msgType === 'success'): ?>
        &nbsp;<a href="list.php">View all faculty &rarr;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="form-box">
<form method="POST">
    <?= csrf_field() ?>

    <label for="faculty_name">Faculty Name</label>
    <input id="faculty_name" type="text" name="faculty_name" value="<?= e($_POST['faculty_name'] ?? '') ?>" placeholder="e.g. Dr. Kumar" required>

    <label for="department">Department</label>
    <select id="department" name="department" required>
        <option value="">-- Select Department --</option>
        <?php
        $depts = ['CSE','ECE','EEE','MECH','CIVIL','IT','AIDS','AIML','CSD'];
        foreach ($depts as $d):
            $sel = (($_POST['department'] ?? '') === $d) ? 'selected' : '';
        ?>
        <option value="<?= e($d) ?>" <?= $sel ?>><?= e($d) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="faculty@college.edu" required>

    <label for="mobile_number">Mobile Number</label>
    <input id="mobile_number" type="text" name="mobile_number" value="<?= e($_POST['mobile_number'] ?? '') ?>" placeholder="e.g. 9876543210" maxlength="15" required>

    <button type="submit" class="btn btn-success" style="width:100%;padding:12px;font-size:15px;margin-top:16px;">
        &#10003; Add Faculty
    </button>
</form>
</div>

</div>
</body>
</html>
