<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$msgType = '';
$msgText = '';
$uid = (int)$authUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? 'password';
        if ($action === 'security_question') {
            $curPass = (string)($_POST['current_password_sq'] ?? '');
            $question = trim((string)($_POST['security_question'] ?? ''));
            $answer   = (string)($_POST['security_answer'] ?? '');

            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $uRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$uRow || !verify_and_upgrade_password($conn, $uid, $curPass, (string)$uRow['password'])) {
                $msgType = 'danger';
                $msgText = 'Current password is incorrect.';
            } elseif ($question === '' || strlen(trim($answer)) < 2) {
                $msgType = 'danger';
                $msgText = 'Please select a question and enter a valid answer (min 2 chars).';
            } else {
                $hashedAns = hash_security_answer($answer);
                $upd = $conn->prepare("UPDATE users SET security_question = ?, answer = ? WHERE id = ?");
                $upd->bind_param('ssi', $question, $hashedAns, $uid);
                $upd->execute();
                $upd->close();
                $msgType = 'success';
                $msgText = 'Security recovery question updated securely!';
            }
        } else {
            $current = (string)($_POST['current_password'] ?? '');
            $new     = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');

            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND role = 'student' LIMIT 1");
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $user_q = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$user_q || !verify_and_upgrade_password($conn, $uid, $current, (string)$user_q['password'])) {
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
                $upd->bind_param('si', $hashed, $uid);
                $upd->execute();
                $upd->close();
                $msgType = 'success';
                $msgText = 'Password updated successfully!';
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
<title>Change Password - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
</head>
<body>
<div class="main">
<div class="page-title">&#128273; Account Security</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="responsive-2col">
<div class="card form-box" style="margin:0; max-width:none;">
    <h3>&#128273; Change Password</h3>
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">

        <label for="current_password">Current Password</label>
        <input id="current_password" type="password" name="current_password" required placeholder="Enter current password">

        <label for="new_password">New Password</label>
        <input id="new_password" type="password" name="new_password" minlength="8" required placeholder="Minimum 8 characters">

        <label for="confirm_password">Confirm New Password</label>
        <input id="confirm_password" type="password" name="confirm_password" minlength="8" required placeholder="Re-enter new password">

        <div class="alert alert-info" style="margin-top:16px; margin-bottom:16px; font-size:13px;">
            &#9432; Use a strong password with at least 8 characters.
        </div>

        <button type="submit" class="btn btn-orange" style="width:100%;padding:12px;font-size:15px;">
            &#128273; Update Password
        </button>
    </form>
</div>

<div class="card form-box" style="margin:0; max-width:none;">
    <h3>&#128737; Update Security Question</h3>
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="security_question">

        <label for="current_password_sq">Verify Current Password</label>
        <input id="current_password_sq" type="password" name="current_password_sq" required placeholder="Enter current password">

        <label for="security_question">Security Question</label>
        <select id="security_question" name="security_question" required>
            <option value="Your pet name?">Your pet name?</option>
            <option value="Your birth place?">Your birth place?</option>
            <option value="Your favorite subject?">Your favorite subject?</option>
        </select>

        <label for="security_answer">Security Answer</label>
        <input id="security_answer" type="password" name="security_answer" minlength="2" required placeholder="Enter recovery answer">

        <div class="alert alert-info" style="margin-top:16px; margin-bottom:16px; font-size:13px;">
            &#9432; Security answers are securely hashed and never stored in plaintext.
        </div>

        <button type="submit" class="btn btn-dark" style="width:100%;padding:12px;font-size:15px;">
            &#128190; Save Security Question
        </button>
    </form>
</div>
</div>

</div>
</body>
</html>
