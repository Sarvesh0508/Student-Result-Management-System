<?php
require_once __DIR__ . '/includes/env.php';
require_once __DIR__ . '/includes/security.php';
apply_security_headers();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ScoreHive | Academic Portal</title>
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
            background-size: 400% 400%;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            color: white;
            position: relative;
            overflow-x: hidden;
        }
        .shape {
            position: fixed;
            filter: blur(80px);
            z-index: -1;
            opacity: 0.55;
            pointer-events: none;
        }
        .shape-1 { width: 300px; height: 300px; background: #ff8c00; top: -100px; left: -100px; border-radius: 50%; }
        .shape-2 { width: 400px; height: 400px; background: #00d2ff; bottom: -150px; right: -100px; border-radius: 50%; }

        .container { width: 100%; max-width: 400px; }
        .card {
            background: var(--glass-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--glass-border);
            padding: 44px 34px;
            width: 100%;
            border-radius: 24px;
            text-align: center;
            box-shadow: var(--glass-shadow);
        }
        .logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            margin-bottom: 22px;
        }
        .logo img {
            width: 64px;
            height: auto;
            filter: drop-shadow(0 4px 6px rgba(0,0,0,0.3));
        }
        .logo h1 {
            margin: 0;
            font-size: 34px;
            font-weight: 800;
            letter-spacing: -1px;
        }
        .score { color: white; }
        .hive { color: var(--primary); }
        h2 {
            margin-bottom: 28px;
            font-size: 18px;
            font-weight: 400;
            color: rgba(255,255,255,0.85);
        }
        .btn-group {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .portal-btn {
            width: 100%;
            padding: 15px 18px;
            background: rgba(255,255,255,0.08);
            color: white;
            border: 1px solid rgba(255,255,255,0.18);
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            font-family: 'Outfit', sans-serif;
            text-decoration: none;
            transition: all 0.25s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .portal-btn:hover {
            background: var(--primary);
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 140, 0, 0.3);
        }
        .footer {
            margin-top: 32px;
            font-size: 13px;
            color: rgba(255,255,255,0.65);
            font-weight: 400;
        }
    </style>
</head>
<body>
    <div class="shape shape-1"></div>
    <div class="shape shape-2"></div>

    <div class="container">
        <div class="card">
            <div class="logo">
                <img src="assets/img/logo.png" alt="ScoreHive Logo">
                <h1><span class="score">Score</span><span class="hive">Hive</span></h1>
            </div>

            <h2>Select your portal to login</h2>

            <div class="btn-group">
                <a class="portal-btn" href="student/login.php">🎓 Student Portal</a>
                <a class="portal-btn" href="teacher/login.php">👨‍🏫 Teacher Portal</a>
            </div>

            <div class="footer">
                Student Result Management System
            </div>
        </div>
    </div>
</body>
</html>
