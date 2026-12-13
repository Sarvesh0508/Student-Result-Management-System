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
        $name     = trim((string)($_POST['name'] ?? ''));
        $mobile   = trim((string)($_POST['mobile_number'] ?? ''));
        $dept     = trim((string)($_POST['department'] ?? ''));
        $reg_no   = strtoupper(trim((string)($_POST['register_number'] ?? '')));
        $batch    = (int)($_POST['batch'] ?? 0);
        $email    = trim((string)($_POST['email'] ?? ''));
        $detained = isset($_POST['is_detained']) ? 1 : 0;

        if ($name === '' || $reg_no === '' || $dept === '' || $batch < 1990 || $batch > 2100 || $mobile === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msgType = 'danger';
            $msgText = 'Please provide valid student information.';
        } else {
            $conn->begin_transaction();
            try {
                // Capture old email BEFORE update so users table stays synced
                $oldStmt = $conn->prepare("SELECT email FROM student WHERE student_id = ? FOR UPDATE");
                $oldStmt->bind_param('i', $id);
                $oldStmt->execute();
                $oldRow = $oldStmt->get_result()->fetch_assoc();
                $oldStmt->close();

                if (!$oldRow) {
                    $conn->rollback();
                    safe_redirect('list.php');
                }
                $oldEmail = (string)$oldRow['email'];

                $dupEmail = $conn->prepare("SELECT student_id FROM student WHERE email = ? AND student_id != ? LIMIT 1");
                $dupEmail->bind_param('si', $email, $id);
                $dupEmail->execute();
                $hasEmailDup = $dupEmail->get_result()->num_rows > 0;
                $dupEmail->close();

                $dupReg = $conn->prepare("SELECT student_id FROM student WHERE register_number = ? AND student_id != ? LIMIT 1");
                $dupReg->bind_param('si', $reg_no, $id);
                $dupReg->execute();
                $hasRegDup = $dupReg->get_result()->num_rows > 0;
                $dupReg->close();

                if ($hasEmailDup) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'Another student with this email already exists!';
                } elseif ($hasRegDup) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'Another student with this Register Number already exists!';
                } else {
                    $updSt = $conn->prepare(
                        "UPDATE student
                         SET name = ?, register_number = ?, mobile_number = ?, department = ?, batch = ?, email = ?, is_detained = ?
                         WHERE student_id = ?"
                    );
                    $updSt->bind_param('ssssisii', $name, $reg_no, $mobile, $dept, $batch, $email, $detained, $id);
                    $updSt->execute();
                    $updSt->close();

                    $updUsr = $conn->prepare("UPDATE users SET name = ?, email = ? WHERE email = ? AND role = 'student'");
                    $updUsr->bind_param('sss', $name, $email, $oldEmail);
                    $updUsr->execute();
                    $updUsr->close();

                    $conn->commit();
                    $msgType = 'success';
                    $msgText = 'Student updated successfully!';
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Edit student failed: ' . $e->getMessage());
                $msgType = 'danger';
                $msgText = 'Database error while updating student.';
            }
        }
    }
}

$stmt = $conn->prepare("SELECT * FROM student WHERE student_id = ? LIMIT 1");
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
<title>Edit Student - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Edit Student</span>
    <a href="list.php" class="btn btn-dark">&#8592; Back to Students</a>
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
    <input id="name" type="text" name="name" value="<?= e($row['name']) ?>" required>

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

    <label for="register_number">Register Number</label>
    <input id="register_number" type="text" name="register_number" value="<?= e($row['register_number'] ?? '') ?>" required>

    <label for="batch">Batch (Year of Joining)</label>
    <input id="batch" type="number" name="batch" min="1990" max="2100" value="<?= e($row['batch'] ?? '') ?>" required>

    <label for="mobile_number">Mobile Number</label>
    <input id="mobile_number" type="text" name="mobile_number" value="<?= e($row['mobile_number']) ?>" maxlength="15" required>

    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($row['email']) ?>" required>

    <label style="display:flex;align-items:center;gap:10px;text-transform:none;font-size:14px;color:#1e293b;margin-top:18px;">
        <input type="checkbox" name="is_detained" value="1" <?= !empty($row['is_detained']) ? 'checked' : '' ?> style="width:auto;">
        Mark Student as Detained
    </label>

    <div style="background:#fffbeb;border-radius:8px;padding:10px 12px;font-size:13px;margin:14px 0;color:#92400e;">
        &#9432; Login email is automatically kept synchronized with the student profile.
    </div>

    <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;">
        &#128190; Update Student
    </button>
</form>
</div>

</div>
</body>
</html>
