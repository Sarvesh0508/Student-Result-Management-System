<?php
require_once __DIR__ . '/includes/connect.php';

$token   = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$msgType = '';
$msgText = '';
$validTokenRow = null;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);
    $stmt = $conn->prepare(
        "SELECT pr.id AS reset_id, pr.user_id, pr.expires_at, pr.used_at
         FROM password_resets pr
         WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
         LIMIT 1"
    );
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $validTokenRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'error';
        $msgText = 'Invalid security token. Please try again.';
    } elseif (!$validTokenRow) {
        $msgType = 'error';
        $msgText = 'This password reset link is invalid or has expired.';
    } else {
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (strlen($newPass) < 8) {
            $msgType = 'error';
            $msgText = 'Password must be at least 8 characters long.';
        } elseif ($newPass !== $confirm) {
            $msgType = 'error';
            $msgText = 'Passwords do not match.';
        } else {
            $userId   = (int)$validTokenRow['user_id'];
            $resetId  = (int)$validTokenRow['reset_id'];
            $hashedPw = hash_password_secure($newPass);

            $conn->begin_transaction();
            try {
                $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $upd->bind_param('si', $hashedPw, $userId);
                $upd->execute();
                $upd->close();

                // Mark token as single-use consumed and invalidate any remaining active tokens
                $mark = $conn->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
                $mark->bind_param('i', $userId);
                $mark->execute();
                $mark->close();

                $conn->commit();
                $validTokenRow = null;
                $msgType = 'success';
                $msgText = 'Your password has been reset successfully. You may now sign in.';
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Password reset failed: ' . $e->getMessage());
                $msgType = 'error';
                $msgText = 'Could not reset password. Please try again.';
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
<title>ScoreHive - Set New Password</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&display=swap" rel="stylesheet">
<style>
:root { --primary: #ff8c00; --primary-hover: #e67600; }
* { box-sizing: border-box; }
body {
    margin: 0; font-family: 'Outfit', system-ui, sans-serif;
    background: linear-gradient(-45deg, #0f2027, #203a43, #2c5364, #0f2027);
    min-height: 100vh; color: white; display: flex; justify-content: center; align-items: center; padding: 20px;
}
.card {
    background: rgba(255,255,255,0.1); backdrop-filter: blur(16px);
    border: 1px solid rgba(255,255,255,0.2); padding: 34px 28px;
    width: 100%; max-width: 410px; border-radius: 22px; box-shadow: 0 8px 32px rgba(0,0,0,0.37);
}
h2 { text-align: center; margin: 0 0 22px; }
.input-group { margin-bottom: 16px; }
.input-group label { display: block; font-size: 12px; color: rgba(255,255,255,0.8); font-weight: 600; margin-bottom: 6px; text-transform: uppercase; }
.input-group input {
    width: 100%; padding: 12px 14px; background: rgba(255,255,255,0.08);
    border: 1px solid rgba(255,255,255,0.22); border-radius: 10px; color: white; font-size: 14px; font-family: inherit;
}
button {
    width: 100%; padding: 14px; background: var(--primary); color: white; border: none;
    border-radius: 10px; font-size: 15px; font-weight: 600; cursor: pointer; font-family: inherit;
}
button:hover { background: var(--primary-hover); }
.msg-box { margin-top: 16px; font-size: 14px; font-weight: 600; padding: 12px; border-radius: 8px; text-align: center; }
.success { background: rgba(16, 185, 129, 0.2); color: #a7f3d0; border: 1px solid rgba(16, 185, 129, 0.4); }
.error   { background: rgba(239, 68, 68, 0.2); color: #fecaca; border: 1px solid rgba(239, 68, 68, 0.4); }
.links { text-align: center; margin-top: 20px; display: flex; justify-content: center; gap: 18px; }
.links a { color: rgba(255,255,255,0.85); font-size: 13px; text-decoration: none; }
</style>
</head>
<body>
<div class="card">
    <h2>Set New Password</h2>

    <?php if ($msgText !== ''): ?>
    <div class="msg-box <?= $msgType === 'success' ? 'success' : 'error' ?>">
        <?= e($msgText) ?>
    </div>
    <?php endif; ?>

    <?php if ($validTokenRow): ?>
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="input-group">
            <label for="new_password">New Password (min 8 characters)</label>
            <input id="new_password" type="password" name="new_password" minlength="8" required>
        </div>
        <div class="input-group">
            <label for="confirm_password">Confirm Password</label>
            <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
        </div>
        <button type="submit">Update Password</button>
    </form>
    <?php elseif ($msgType !== 'success'): ?>
    <div class="msg-box error">
        This password reset link is invalid, already used, or expired.
    </div>
    <?php endif; ?>

    <div class="links">
        <a href="forgot_password.php">Request New Reset</a>
        <a href="student/login.php">Student Login</a>
        <a href="teacher/login.php">Teacher Login</a>
    </div>
</div>
</body>
</html>
