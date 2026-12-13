<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$stmt = $conn->prepare("SELECT * FROM student WHERE student_id = ? LIMIT 1");
$stmt->bind_param('i', $sid);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stats = get_student_summary_stats($conn, $sid);
$current_sem = $stats['current_sem'];

$earliestExam = '';
$earliestKey  = PHP_INT_MAX;
foreach ($latestForNav as $lr) {
    $k = parse_exam_sort_key((string)($lr['exam_month_year'] ?? ''));
    if ($k > 0 && $k < $earliestKey) {
        $earliestKey  = $k;
        $earliestExam = (string)$lr['exam_month_year'];
    }
}
$batch_year = resolve_batch_year($student ?: [], $earliestExam);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
    .profile-header {
        background: linear-gradient(135deg, #0f2027, #203a43);
        border-radius: 16px; padding: 32px; color: white; display:flex; align-items:center; flex-wrap:wrap; gap:24px; margin-bottom: 24px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.1); position:relative; overflow:hidden;
    }
    .avatar-large {
        width:96px; height:96px; border-radius:50%; background:#ff8c00;
        display:flex; align-items:center; justify-content:center;
        font-size:40px; font-weight:800; border:5px solid rgba(255,255,255,0.12);
        flex-shrink:0;
    }
    .profile-main-info h1 { margin:0; font-size:28px; font-weight:800; letter-spacing:-0.5px; }
    .profile-main-info p { margin:8px 0 0; opacity:0.85; font-size:15px; display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    .info-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px; }
    .info-card { background:white; border-radius:16px; padding:24px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); }
    .info-card h3 { margin:0 0 18px; font-size:16px; font-weight:800; color:#1e293b; border-bottom:1px solid #f1f5f9; padding-bottom:12px; }
    .detail-row { display:flex; justify-content:space-between; gap:12px; padding:12px 0; border-bottom:1px solid #f8fafc; }
    .detail-row:last-child { border-bottom:none; }
    .detail-label { font-size:13px; color:#64748b; font-weight:600; }
    .detail-value { font-size:14px; color:#1e293b; font-weight:700; text-align:right; word-break:break-word; }
    .contact-badge { display:inline-flex; align-items:center; gap:8px; background:rgba(255,255,255,0.12); padding:7px 14px; border-radius:10px; font-size:13px; color:#f8fafc; font-weight:600; }
</style>
</head>
<body>
<div class="main">

    <div class="page-title">
        <span>My Profile</span>
        <a href="dashboard.php" class="btn btn-dark" style="font-size:13px; padding:8px 16px;">&larr; Back to Dashboard</a>
    </div>

    <div class="profile-header">
        <div class="avatar-large"><?= e($initials) ?></div>
        <div class="profile-main-info">
            <h1><?= e($sname) ?></h1>
            <p>
                <span>&#127970; <?= e($student['department']) ?> Department</span>
                <span>&bull;</span>
                <span>&#127891; Batch <?= e($batch_year) ?></span>
                <span>&bull;</span>
                <span>Semester <?= (int)$current_sem ?></span>
            </p>
            <div style="margin-top:16px; display:flex; flex-wrap:wrap; gap:10px;">
                <div class="contact-badge">&#128222; <?= e($student['mobile_number']) ?></div>
                <div class="contact-badge">&#9993; <?= e($student['email']) ?></div>
            </div>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-card">
            <h3>&#128220; Academic Information</h3>
            <div class="detail-row">
                <span class="detail-label">Register Number</span>
                <span class="detail-value"><?= e($student['register_number'] ?? ('REG-' . $sid)) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Department</span>
                <span class="detail-value"><?= e($student['department']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Batch Year</span>
                <span class="detail-value"><?= e($batch_year) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Current Status</span>
                <?php if (!empty($student['is_detained'])): ?>
                    <span class="detail-value" style="color:#ef4444;">DETAINED</span>
                <?php else: ?>
                    <span class="detail-value" style="color:#10b981;">Active Student</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="info-card">
            <h3>&#128100; Personal Details</h3>
            <div class="detail-row">
                <span class="detail-label">Full Name</span>
                <span class="detail-value"><?= e($student['name']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Email Address</span>
                <span class="detail-value"><?= e($student['email']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Mobile Number</span>
                <span class="detail-value"><?= e($student['mobile_number']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Account Type</span>
                <span class="detail-value">Student Portal Access</span>
            </div>
        </div>
    </div>

    <div class="card" style="margin-top:24px; background:#f8fafc; border:1px dashed #cbd5e1; text-align:center; padding:24px;">
        <p style="margin:0; font-size:13px; color:#64748b; font-weight:500;">
            If any of the above information is incorrect, please contact the <b>Administrative Office</b> for updates.
        </p>
    </div>

</div>
</body>
</html>
