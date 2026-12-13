<?php
require_once __DIR__ . '/../includes/connect.php';
$root = '../';
require_once __DIR__ . '/../includes/teacher_auth.php';

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please refresh and try again.';
    } else {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $teacherUserId);
        $stmt->execute();
        $user_q = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user_q || !verify_and_upgrade_password($conn, $teacherUserId, $current, (string)$user_q['password'])) {
            $msgType = 'danger';
            $msgText = 'Current password is incorrect.';
        } elseif ($new !== $confirm) {
            $msgType = 'danger';
            $msgText = 'New passwords do not match.';
        } elseif (strlen($new) < 8) {
            $msgType = 'danger';
            $msgText = 'New password must be at least 8 characters.';
        } else {
            $hashed = hash_password_secure($new);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->bind_param('si', $hashed, $teacherUserId);
            $upd->execute();
            $upd->close();
            $msgType = 'success';
            $msgText = 'Password updated successfully!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Change Password - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../includes/header.php'; ?>
<div class="main">
<div class="page-title">&#128273; Change Password</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="form-box">
<form method="POST">
    <?= csrf_field() ?>
    <label for="current_password">Current Password</label>
    <input id="current_password" type="password" name="current_password" required placeholder="Enter current password">

    <label for="new_password">New Password</label>
    <input id="new_password" type="password" name="new_password" minlength="8" required placeholder="Minimum 8 characters">

    <label for="confirm_password">Confirm New Password</label>
    <input id="confirm_password" type="password" name="confirm_password" minlength="8" required placeholder="Re-enter new password">

    <div style="background:#eff6ff;border-radius:8px;padding:10px 12px;font-size:13px;margin:14px 0;color:#1e40af;">
        &#9432; Choose a strong password with at least 8 characters.
    </div>

    <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-size:15px;">
        &#128273; Update Password
    </button>
</form>
</div>

</div>
</body>
</html>
