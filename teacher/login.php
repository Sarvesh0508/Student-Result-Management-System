<?php
require_once __DIR__ . '/../includes/connect.php';

if (!empty($_SESSION['role']) && in_array($_SESSION['role'], ['teacher', 'admin'], true) && !empty($_SESSION['user_id'])) {
    safe_redirect('dashboard.php');
}

$msg = '';
if (isset($_GET['timeout']) || !empty($_SESSION['flash_timeout'])) {
    unset($_SESSION['flash_timeout']);
    $msg = 'Your session expired due to inactivity. Please sign in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msg = 'Invalid security token. Please refresh and try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');

        if ($email === '' || $pass === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = 'Please enter a valid email and password.';
        } else {
            $stmt = $conn->prepare(
                "SELECT id, name, email, password, role, is_active
                 FROM users
                 WHERE email = ? AND role IN ('teacher', 'admin')
                 LIMIT 1"
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row && (int)($row['is_active'] ?? 1) !== 1) {
                $msg = 'Your account is deactivated. Please contact administration.';
            } elseif ($row && verify_and_upgrade_password($conn, (int)$row['id'], $pass, (string)$row['password'])) {
                $displayName = trim((string)($row['name'] ?? ''));
                if ($displayName === '') {
                    $displayName = (string)$row['email'];
                }
                login_user_session([
                    'user_id'    => (int)$row['id'],
                    'user_name'  => $displayName,
                    'user_email' => (string)$row['email'],
                    'role'       => (string)$row['role'],
                ]);
                safe_redirect('dashboard.php');
            } else {
                $msg = 'Invalid email or password.';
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
<title>ScoreHive - Teacher Login</title>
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
.nav-link:hover { color: white; }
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
    padding: 36px 30px;
    width: 100%;
    max-width: 390px;
    border-radius: 20px;
    box-shadow: var(--glass-shadow);
}
.card h2 { text-align: center; margin: 0 0 26px; font-size: 24px; font-weight: 600; }
.input-group { margin-bottom: 18px; }
.input-group label { display: block; font-size: 12px; color: rgba(255,255,255,0.8); font-weight: 600; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px; }
.input-group input {
    width: 100%;
    padding: 13px 14px;
    background: rgba(255,255,255,0.08);
    border: 1px solid rgba(255,255,255,0.22);
    border-radius: 10px;
    color: white;
    font-size: 15px;
    font-family: 'Outfit', sans-serif;
    outline: none;
}
.input-group input:focus {
    background: rgba(255,255,255,0.14);
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(255, 140, 0, 0.25);
}
button {
    width: 100%;
    padding: 14px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 600;
    font-family: 'Outfit', sans-serif;
    cursor: pointer;
    margin-top: 6px;
}
button:hover { background: var(--primary-hover); }
.msg {
    color: #fecaca;
    text-align: center;
    margin-top: 16px;
    font-size: 14px;
    font-weight: 600;
    background: rgba(239, 68, 68, 0.2);
    border: 1px solid rgba(239, 68, 68, 0.4);
    padding: 10px;
    border-radius: 8px;
    display: <?= empty($msg) ? 'none' : 'block' ?>;
}
.footer-links { text-align: center; margin-top: 20px; }
.footer-links a { color: rgba(255,255,255,0.8); font-size: 13px; text-decoration: none; }
.footer-links a:hover { color: var(--primary); }
</style>
</head>
<body>
<div class="shape shape-1"></div>
<div class="shape shape-2"></div>

<div class="navbar">
    <div class="logo">
        <img src="../assets/img/logo.png" alt="ScoreHive Logo">
        <h2><span class="score">Score</span><span class="hive">Hive</span></h2>
    </div>
    <a href="../index.php" class="nav-link">HOME</a>
</div>

<div class="container">
    <div class="card">
        <h2>Teacher Login</h2>
        <form method="POST" autocomplete="on">
            <?= csrf_field() ?>
            <div class="input-group">
                <label for="email">Email Address</label>
                <input id="email" type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="teacher@gmail.com">
            </div>
            <div class="input-group">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required placeholder="Enter password">
            </div>
            <button type="submit">Sign In</button>
        </form>
        <?php if ($msg !== ''): ?>
        <div class="msg"><?= e($msg) ?></div>
        <?php endif; ?>

        <div class="footer-links">
            <a href="../forgot_password.php">Forgot Password?</a>
        </div>
    </div>
</div>
</body>
</html>
