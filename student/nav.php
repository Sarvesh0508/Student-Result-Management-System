<?php
$student_root = $student_root ?? '../';
$authUser = require_role($conn, 'student', $student_root . 'student/login.php');
$studentInfo = $authUser['student'];

$sid      = (int)$studentInfo['student_id'];
$sname    = (string)$studentInfo['name'];
$dept     = (string)($studentInfo['department'] ?? 'Student');
$initials = strtoupper(substr($sname, 0, 1));
$info     = $studentInfo;

require_once __DIR__ . '/../includes/calculations.php';

$latestForNav = get_student_latest_results($conn, $sid);
$backlog_count = 0;
foreach ($latestForNav as $nr) {
    if (strtoupper((string)$nr['result_status']) !== 'PASS') {
        $backlog_count++;
    }
}

$malStmt = $conn->prepare("SELECT COUNT(*) AS c FROM malpractice WHERE student_id = ?");
$malStmt->bind_param('i', $sid);
$malStmt->execute();
$mal_count = (int)($malStmt->get_result()->fetch_assoc()['c'] ?? 0);
$malStmt->close();

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
?>
<div class="topbar">
    <div class="topbar-logo">
        <div id="mobile-toggle" style="display:none; cursor:pointer; font-size:24px; color:#1e293b;" aria-label="Toggle Menu">&#9776;</div>
        <img src="<?= e($student_root) ?>assets/img/logo.png" alt="ScoreHive Logo" style="width:35px;">
        <h2 style="display:flex; align-items:center; margin:0;">
            <span class="score" style="font-weight:800; color:#1e293b; font-size:22px;">Score</span><span class="hive" style="font-weight:800; color:#ff8c00; font-size:22px;">Hive</span>
            <span class="topbar-badge-portal" style="font-size:11px; color:#ff8c00; font-weight:800; background:rgba(255,140,0,0.1); padding:5px 10px; border-radius:12px; margin-left:12px; text-transform:uppercase; letter-spacing:1px; border:1px solid rgba(255,140,0,0.2);">Student Portal</span>
        </h2>
    </div>
    <div class="topbar-right">
        <?php if ($backlog_count > 0): ?>
        <span style="background:#dc3545;color:white;padding:4px 10px;border-radius:20px;font-size:12px;">
            &#9888; <?= $backlog_count ?> Backlog<?= $backlog_count > 1 ? 's' : '' ?>
        </span>
        <?php endif; ?>
        <span class="topbar-user">&#128100; <?= e($sname) ?></span>
        <form method="POST" action="<?= e($student_root) ?>logout.php" style="display:inline;margin:0;">
            <?= csrf_field() ?>
            <button type="submit" style="background:#dc3545;color:white;padding:7px 14px;border:none;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;">
                Logout
            </button>
        </form>
    </div>
</div>

<div class="sidebar">
    <div class="sidebar-profile">
        <div class="sidebar-avatar"><?= e($initials) ?></div>
        <div class="sidebar-name"><?= e($sname) ?></div>
        <div class="sidebar-dept"><?= e($dept) ?></div>
    </div>

    <div class="sidebar-section">STUDENT HUB</div>
    <a href="dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
        <span class="icon">&#127968;</span> Dashboard
    </a>
    <a href="profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">
        <span class="icon">&#128100;</span> My Profile
    </a>

    <div class="sidebar-section">Results</div>
    <a href="results.php" class="<?= $currentPage === 'results.php' ? 'active' : '' ?>">
        <span class="icon">&#128196;</span> View Results
    </a>
    <a href="semester.php" class="<?= $currentPage === 'semester.php' ? 'active' : '' ?>">
        <span class="icon">&#128218;</span> Semester-wise
    </a>
    <a href="backlogs.php" class="<?= $currentPage === 'backlogs.php' ? 'active' : '' ?>">
        <span class="icon">&#128680;</span> Arrears / Backlogs
        <?php if ($backlog_count > 0): ?>
        <span style="background:#dc3545;color:white;padding:2px 7px;border-radius:10px;font-size:11px;margin-left:auto;">
            <?= $backlog_count ?>
        </span>
        <?php endif; ?>
    </a>
    <a href="marksheet.php" class="<?= $currentPage === 'marksheet.php' ? 'active' : '' ?>">
        <span class="icon">&#128220;</span> Print Marksheet
    </a>

    <div class="sidebar-section">Analysis</div>
    <a href="performance.php" class="<?= $currentPage === 'performance.php' ? 'active' : '' ?>">
        <span class="icon">&#128202;</span> Performance
    </a>
    <a href="rank.php" class="<?= $currentPage === 'rank.php' ? 'active' : '' ?>">
        <span class="icon">&#127942;</span> My Rank
    </a>

    <div class="sidebar-section">Account</div>
    <?php if ($mal_count > 0): ?>
    <a href="malpractice.php" class="<?= $currentPage === 'malpractice.php' ? 'active' : '' ?>">
        <span class="icon">&#128721;</span> Malpractice
        <span style="background:#dc3545;color:white;padding:2px 7px;border-radius:10px;font-size:11px;margin-left:auto;">
            <?= $mal_count ?>
        </span>
    </a>
    <?php endif; ?>
    <a href="change_password.php" class="<?= $currentPage === 'change_password.php' ? 'active' : '' ?>">
        <span class="icon">&#128273;</span> Change Password
    </a>
</div>

<script>
(function() {
    var toggle = document.getElementById('mobile-toggle');
    var sidebar = document.querySelector('.sidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', function() {
            sidebar.classList.toggle('show');
        });
    }
    function checkMobile() {
        if (!toggle || !sidebar) return;
        if (window.innerWidth <= 992) {
            toggle.style.display = 'block';
        } else {
            toggle.style.display = 'none';
            sidebar.classList.remove('show');
        }
    }
    window.addEventListener('resize', checkMobile);
    checkMobile();
})();
</script>
