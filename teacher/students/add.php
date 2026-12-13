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
        $name   = trim((string)($_POST['name'] ?? ''));
        $reg_no = strtoupper(trim((string)($_POST['register_number'] ?? '')));
        $dept   = trim((string)($_POST['department'] ?? ''));
        $batch  = (int)($_POST['batch'] ?? 0);
        $mobile = trim((string)($_POST['mobile_number'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $pass   = (string)($_POST['password'] ?? '');

        if ($name === '' || $reg_no === '' || $dept === '' || $batch < 1990 || $batch > 2100 || $mobile === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msgType = 'danger';
            $msgText = 'Please fill in all fields with valid details (including a valid email and 4-digit batch year).';
        } elseif (strlen($pass) < 6) {
            $msgType = 'danger';
            $msgText = 'Login password must be at least 6 characters.';
        } else {
            $conn->begin_transaction();
            try {
                $dupEmail = $conn->prepare("SELECT student_id FROM student WHERE email = ? LIMIT 1");
                $dupEmail->bind_param('s', $email);
                $dupEmail->execute();
                $hasEmail = $dupEmail->get_result()->num_rows > 0;
                $dupEmail->close();

                $dupUser = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $dupUser->bind_param('s', $email);
                $dupUser->execute();
                $hasUser = $dupUser->get_result()->num_rows > 0;
                $dupUser->close();

                $dupReg = $conn->prepare("SELECT student_id FROM student WHERE register_number = ? LIMIT 1");
                $dupReg->bind_param('s', $reg_no);
                $dupReg->execute();
                $hasReg = $dupReg->get_result()->num_rows > 0;
                $dupReg->close();

                if ($hasEmail || $hasUser) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'An account with this email already exists.';
                } elseif ($hasReg) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'This Register Number is already assigned to another student.';
                } else {
                    $insSt = $conn->prepare(
                        "INSERT INTO student (name, register_number, mobile_number, department, batch, email)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    $insSt->bind_param('ssssis', $name, $reg_no, $mobile, $dept, $batch, $email);
                    $insSt->execute();
                    $insSt->close();

                    $hashedPw = hash_password_secure($pass);
                    $role     = 'student';
                    $insUsr = $conn->prepare(
                        "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)"
                    );
                    $insUsr->bind_param('ssss', $name, $email, $hashedPw, $role);
                    $insUsr->execute();
                    $insUsr->close();

                    $conn->commit();
                    safe_redirect('list.php?added=1');
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Add student failed: ' . $e->getMessage());
                $msgType = 'danger';
                $msgText = 'Database error while adding student. Please verify unique register number and email.';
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
<title>Add Student - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Add New Student</span>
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

    <label for="name">Full Name</label>
    <input id="name" type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" placeholder="e.g. Rahul Kumar" required>

    <label for="register_number">Register Number</label>
    <input id="register_number" type="text" name="register_number" value="<?= e($_POST['register_number'] ?? '') ?>" placeholder="e.g. RA2411003012168" required>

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

    <label for="batch">Batch (Year of Joining)</label>
    <input id="batch" type="number" name="batch" min="1990" max="2100" value="<?= e($_POST['batch'] ?? date('Y')) ?>" required>

    <label for="mobile_number">Mobile Number</label>
    <input id="mobile_number" type="text" name="mobile_number" value="<?= e($_POST['mobile_number'] ?? '') ?>" placeholder="10-digit mobile" maxlength="15" required>

    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="student@email.com" required>

    <label for="password">Initial Login Password (min 6 characters)</label>
    <input id="password" type="password" name="password" minlength="6" placeholder="Set login password for student" required>

    <div style="background:#eff6ff;border-radius:8px;padding:10px 12px;font-size:13px;margin:14px 0;color:#1e40af;">
        &#9432; Creates both the student record and a hashed login account atomically.
    </div>

    <button type="submit" class="btn btn-success" style="width:100%;padding:12px;font-size:15px;">
        &#10003; Add Student
    </button>
</form>
</div>

</div>
</body>
</html>
