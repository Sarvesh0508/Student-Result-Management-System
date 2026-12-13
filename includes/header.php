<?php
$root = $root ?? '../';
if (!isset($authTeacher)) {
    require_once __DIR__ . '/teacher_auth.php';
}
$cp = $_SERVER['PHP_SELF'] ?? '';
?>
<div class="topbar">
    <div style="display:flex;align-items:center;gap:14px;">
        <div id="mobile-toggle" style="display:none; cursor:pointer; font-size:24px;" aria-label="Toggle Menu">&#9776;</div>
        <img src="<?= e($root) ?>assets/img/logo.png" alt="ScoreHive Logo" style="width:35px;">
        <h2 style="display:flex; align-items:center; margin:0;">
            <span style="font-weight:800; color:#1e293b; font-size:22px;">Score</span><span style="font-weight:800; color:#ff8c00; font-size:22px;">Hive</span>
            <span class="topbar-badge-portal" style="font-size:11px; color:#ff8c00; font-weight:800; background:rgba(255, 140, 0, 0.1); padding:5px 12px; border-radius:12px; margin-left:15px; text-transform:uppercase; letter-spacing:1px; border:1px solid rgba(255, 140, 0, 0.2);">TEACHER PORTAL</span>
        </h2>
    </div>
    <div style="display:flex;align-items:center;gap:12px;">
        <span class="topbar-user" style="font-size:14px; font-weight:600; color:#334155;">&#128100; <?= e($teacherDisplayName) ?></span>
        <form method="POST" action="<?= e($root) ?>logout.php" style="display:inline;margin:0;">
            <?= csrf_field() ?>
            <button type="submit" style="background:#dc3545;color:white;padding:7px 14px;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;">
                Logout
            </button>
        </form>
    </div>
</div>

<div class="sidebar">
    <a href="<?= e($root) ?>teacher/dashboard.php" class="<?= str_contains($cp, 'dashboard.php') ? 'active' : '' ?>"><span class="icon">&#127968;</span> Dashboard</a>

    <span class="sidebar-section">Students</span>
    <a href="<?= e($root) ?>teacher/students/list.php" class="<?= str_contains($cp, 'students/list.php') ? 'active' : '' ?>"><span class="icon">&#128101;</span> All Students</a>
    <a href="<?= e($root) ?>teacher/students/enrollment.php" class="<?= str_contains($cp, 'students/enrollment.php') ? 'active' : '' ?>"><span class="icon">&#128203;</span> Enrollment</a>
    <a href="<?= e($root) ?>teacher/students/add.php" class="<?= str_contains($cp, 'students/add.php') ? 'active' : '' ?>"><span class="icon">&#10133;</span> Add Student</a>

    <span class="sidebar-section">Courses</span>
    <a href="<?= e($root) ?>teacher/courses/list.php" class="<?= str_contains($cp, 'courses/list.php') ? 'active' : '' ?>"><span class="icon">&#128218;</span> All Courses</a>
    <a href="<?= e($root) ?>teacher/courses/add.php" class="<?= str_contains($cp, 'courses/add.php') ? 'active' : '' ?>"><span class="icon">&#10133;</span> Add Course</a>

    <span class="sidebar-section">Faculty</span>
    <a href="<?= e($root) ?>teacher/faculty/list.php" class="<?= str_contains($cp, 'faculty/list.php') ? 'active' : '' ?>"><span class="icon">&#128104;</span> All Faculty</a>
    <a href="<?= e($root) ?>teacher/faculty/add.php" class="<?= str_contains($cp, 'faculty/add.php') ? 'active' : '' ?>"><span class="icon">&#10133;</span> Add Faculty</a>

    <span class="sidebar-section">Results</span>
    <a href="<?= e($root) ?>teacher/results/enter.php" class="<?= str_contains($cp, 'results/enter.php') ? 'active' : '' ?>"><span class="icon">&#128221;</span> Enter Result</a>
    <a href="<?= e($root) ?>teacher/results/view.php" class="<?= str_contains($cp, 'results/view.php') ? 'active' : '' ?>"><span class="icon">&#128202;</span> View Results</a>
    <a href="<?= e($root) ?>teacher/results/edit_standalone.php" class="<?= str_contains($cp, 'results/edit_standalone.php') ? 'active' : '' ?>"><span class="icon">&#9998;</span> Edit Result</a>
    <a href="<?= e($root) ?>teacher/results/backlogs.php" class="<?= str_contains($cp, 'results/backlogs.php') ? 'active' : '' ?>"><span class="icon">&#128680;</span> Backlogs</a>

    <span class="sidebar-section">Malpractice</span>
    <a href="<?= e($root) ?>teacher/malpractice/list.php" class="<?= str_contains($cp, 'malpractice/list.php') ? 'active' : '' ?>"><span class="icon">&#128721;</span> Malpractice Cases</a>
    <a href="<?= e($root) ?>teacher/malpractice/add.php" class="<?= str_contains($cp, 'malpractice/add.php') ? 'active' : '' ?>"><span class="icon">&#10133;</span> Add Case</a>

    <span class="sidebar-section">Other</span>
    <a href="<?= e($root) ?>teacher/reports/index.php" class="<?= str_contains($cp, 'reports/index.php') ? 'active' : '' ?>"><span class="icon">&#128200;</span> Reports</a>
    <a href="<?= e($root) ?>teacher/change_password.php" class="<?= str_contains($cp, 'change_password.php') ? 'active' : '' ?>"><span class="icon">&#128274;</span> Change Password</a>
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
