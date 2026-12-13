<?php
require_once __DIR__ . '/includes/connect.php';
require_once __DIR__ . '/includes/mailer.php';

$msgType = '';
$msgText = '';
$mode    = $_POST['mode'] ?? 'email';

/**
 * Create a single-use expiring (15-minute) SHA-256 hashed reset token.
 */
function create_reset_token(mysqli $conn, int $userId): string
{
    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $expiresAt = date('Y-m-d H:i:s', time() + 900);

    // Invalidate any previous unused tokens for this user
    $inv = $conn->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
    $inv->bind_param('i', $userId);
    $inv->execute();
    $inv->close();

    $ins = $conn->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)");
    $ins->bind_param('iss', $userId, $tokenHash, $expiresAt);
    $ins->execute();
    $ins->close();

    return $rawToken;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'error';
        $msgText = 'Invalid security token. Please refresh and try again.';
    } elseif ($mode === 'security_question') {
        $email = trim((string)($_POST['email'] ?? ''));
        $q     = trim((string)($_POST['question'] ?? ''));
        $ans   = (string)($_POST['answer'] ?? '');

        $genericFail = 'Unable to verify your recovery details. Please check your entries or use the email reset option.';

        if ($email === '' || $q === '' || $ans === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msgType = 'error';
            $msgText = $genericFail;
        } else {
            $stmt = $conn->prepare("SELECT id, security_question, answer, is_active FROM users WHERE email = ? LIMIT 1");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $valid = false;
            if ($user && (int)($user['is_active'] ?? 1) === 1 && !empty($user['security_question']) && !empty($user['answer'])) {
                if (hash_equals((string)$user['security_question'], $q)) {
                    $valid = verify_and_upgrade_security_answer($conn, (int)$user['id'], $ans, (string)$user['answer']);
                }
            }

            if ($valid) {
                $token = create_reset_token($conn, (int)$user['id']);
                safe_redirect('reset_password.php?token=' . urlencode($token));
            } else {
                $msgType = 'error';
                $msgText = $genericFail;
            }
        }
    } else {
        // Email-based expiring token flow (zero account enumeration)
        $email = trim((string)($_POST['email'] ?? ''));
        $genericSuccess = 'If an account with that email exists, password reset instructions have been processed.';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msgType = 'error';
            $msgText = 'Please enter a valid email address.';
        } else {
            $stmt = $conn->prepare("SELECT id, email, is_active FROM users WHERE email = ? LIMIT 1");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user && (int)($user['is_active'] ?? 1) === 1) {
                $token   = create_reset_token($conn, (int)$user['id']);
                $baseUrl = rtrim((string)(env_val('APP_URL', '') ?? ''), '/');
                if ($baseUrl === '') {
                    $scheme  = is_https_request() ? 'https' : 'http';
                    $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
                    $baseUrl = $scheme . '://' . $host;
                }
                $resetLink = $baseUrl . '/reset_password.php?token=' . urlencode($token);
                send_password_reset_email((string)$user['email'], $resetLink);
            }

            $msgType = 'success';
            $msgText = $genericSuccess;
        }
    }
}

$mailDriver = strtolower((string)(env_val('MAIL_DRIVER', 'none') ?? 'none'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ScoreHive - Forgot Password</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&display=swap" rel="stylesheet">
<style>
:root {
    --primary: #ff8c00;
    --primary-hover: #e67600;
    --glass-bg: rgba(255, 255, 255, 0.1);
    --glass-border: rgba(255, 255, 255, 0.2);
    --glass-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
}
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: 'Outfit', system-ui, sans-serif;
    background: linear-gradient(-45deg, #0f2027, #203a43, #2c5364, #0f2027);
    min-height: 100vh;
    color: white;
    overflow-x: hidden;
}
.shape { position: fixed; filter: blur(80px); z-index: -1; opacity: 0.55; pointer-events: none; }
.shape-1 { width: 300px; height: 300px; background: #ff8c00; top: -50px; left: -50px; border-radius: 50%; }
.shape-2 { width: 400px; height: 400px; background: #00d2ff; bottom: -100px; right: -50px; border-radius: 50%; }
.navbar {
    background: rgba(15, 32, 39, 0.72);
    backdrop-filter: blur(10px);
    border-bottom: 1px solid rgba(255,255,255,0.1);
    color: white;
    padding: 14px 28px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: fixed;
    top: 0; left: 0; right: 0;
    z-index: 10;
}
.logo { display: flex; align-items: center; gap: 12px; }
.logo img { width: 38px; }
.logo h2 { margin: 0; font-size: 22px; font-weight: 800; letter-spacing: -0.5px; }
.score { color: white; } .hive { color: var(--primary); }
.nav-link { color: rgba(255,255,255,0.85); text-decoration: none; font-weight: 600; font-size: 14px; }
.container {
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    padding: 90px 18px 30px;
}
.card {
    background: var(--glass-bg);
    backdrop-filter: blur(16px);
    border: 1px solid var(--glass-border);
    padding: 34px 28px;
    width: 100%;
    max-width: 440px;
    border-radius: 22px;
    box-shadow: var(--glass-shadow);
}
.card h2 { text-align: center; margin: 0 0 18px; font-size: 24px; font-weight: 600; }
.tabs { display: flex; gap: 8px; margin-bottom: 20px; }
.tab-btn {
    flex: 1; padding: 10px; border-radius: 10px;
    border: 1px solid rgba(255,255,255,0.2);
    background: rgba(255,255,255,0.06); color: rgba(255,255,255,0.8);
    font-family: inherit; font-weight: 600; font-size: 13px; cursor: pointer;
}
.tab-btn.active { background: var(--primary); border-color: var(--primary); color: white; }
.input-group { margin-bottom: 16px; }
.input-group label { display: block; font-size: 12px; color: rgba(255,255,255,0.8); font-weight: 600; margin-bottom: 6px; text-transform: uppercase; }
.input-group input, .input-group select {
    width: 100%; padding: 12px 14px;
    background: rgba(255,255,255,0.08);
    border: 1px solid rgba(255,255,255,0.22);
    border-radius: 10px; color: white;
    font-size: 14px; font-family: 'Outfit', sans-serif; outline: none;
}
.input-group select option { background: #203a43; color: white; }
.submit-btn {
    width: 100%; padding: 14px; background: var(--primary); color: white;
    border: none; border-radius: 10px; font-size: 15px; font-weight: 600;
    font-family: 'Outfit', sans-serif; cursor: pointer; margin-top: 6px;
}
.submit-btn:hover { background: var(--primary-hover); }
.msg-box {
    margin-top: 16px; font-size: 14px; font-weight: 600; padding: 12px; border-radius: 8px; text-align: center;
}
.success { background: rgba(16, 185, 129, 0.2); color: #a7f3d0; border: 1px solid rgba(16, 185, 129, 0.4); }
.error   { background: rgba(239, 68, 68, 0.2); color: #fecaca; border: 1px solid rgba(239, 68, 68, 0.4); }
.note-box {
    margin-top: 14px; font-size: 12px; color: rgba(255,255,255,0.72);
    background: rgba(255,255,255,0.06); padding: 10px 12px; border-radius: 8px; line-height: 1.5;
}
.footer-links { text-align: center; margin-top: 20px; display: flex; justify-content: center; gap: 18px; }
.footer-links a { color: rgba(255,255,255,0.8); font-size: 13px; text-decoration: none; }
.footer-links a:hover { color: var(--primary); }
</style>
</head>
<body>
<div class="shape shape-1"></div>
<div class="shape shape-2"></div>

<div class="navbar">
    <div class="logo">
        <img src="assets/img/logo.png" alt="ScoreHive Logo">
        <h2><span class="score">Score</span><span class="hive">Hive</span></h2>
    </div>
    <a href="index.php" class="nav-link">HOME</a>
</div>

<div class="container">
    <div class="card">
        <h2>Reset Password</h2>

        <div class="tabs">
            <button type="button" class="tab-btn <?= $mode === 'email' ? 'active' : '' ?>" onclick="switchMode('email')">Email Reset Link</button>
            <button type="button" class="tab-btn <?= $mode === 'security_question' ? 'active' : '' ?>" onclick="switchMode('security_question')">Security Question</button>
        </div>

        <form method="post" id="emailForm" style="display: <?= $mode === 'email' ? 'block' : 'none' ?>;">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" value="email">
            <div class="input-group">
                <label for="req_email">Registered Email Address</label>
                <input id="req_email" type="email" name="email" required placeholder="you@example.com">
            </div>
            <button type="submit" class="submit-btn">Send Reset Link</button>
            <?php if ($mailDriver === 'none'): ?>
            <div class="note-box">
                Note: Outbound email delivery is disabled on this environment (<code>MAIL_DRIVER=none</code>). Students with a security question can use the <b>Security Question</b> tab to obtain a single-use reset token, or contact an administrator.
            </div>
            <?php endif; ?>
        </form>

        <form method="post" id="sqForm" style="display: <?= $mode === 'security_question' ? 'block' : 'none' ?>;">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" value="security_question">
            <div class="input-group">
                <label for="sq_email">Registered Email Address</label>
                <input id="sq_email" type="email" name="email" required placeholder="student@gmail.com">
            </div>
            <div class="input-group">
                <label for="sq_q">Security Question</label>
                <select id="sq_q" name="question" required>
                    <option value="" disabled selected>-- Select Question --</option>
                    <option value="Your pet name?">Your pet name?</option>
                    <option value="Your birth place?">Your birth place?</option>
                    <option value="Your favorite subject?">Your favorite subject?</option>
                </select>
            </div>
            <div class="input-group">
                <label for="sq_ans">Security Answer</label>
                <input id="sq_ans" type="password" name="answer" required placeholder="Enter your answer">
            </div>
            <button type="submit" class="submit-btn">Verify &amp; Continue</button>
        </form>

        <?php if ($msgText !== ''): ?>
        <div class="msg-box <?= $msgType === 'success' ? 'success' : 'error' ?>">
            <?= e($msgText) ?>
        </div>
        <?php endif; ?>

        <div class="footer-links">
            <a href="student/login.php">Student Login</a>
            <a href="teacher/login.php">Teacher Login</a>
        </div>
    </div>
</div>

<script>
function switchMode(mode) {
    document.getElementById('emailForm').style.display = (mode === 'email') ? 'block' : 'none';
    document.getElementById('sqForm').style.display    = (mode === 'security_question') ? 'block' : 'none';
    const btns = document.querySelectorAll('.tab-btn');
    btns[0].classList.toggle('active', mode === 'email');
    btns[1].classList.toggle('active', mode === 'security_question');
}
</script>
</body>
</html>
