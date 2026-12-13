<?php
require_once __DIR__ . '/../includes/connect.php';
$root = '../';
require_once __DIR__ . '/../includes/teacher_auth.php';
require_once __DIR__ . '/../includes/calculations.php';

$students = (int)$conn->query("SELECT COUNT(*) AS c FROM student")->fetch_assoc()['c'];
$courses  = (int)$conn->query("SELECT COUNT(*) AS c FROM course")->fetch_assoc()['c'];

// Latest attempts across all students/courses for accurate current metrics
$latestRes = $conn->query("
    SELECT r.result_id, r.student_id, r.course_id, r.marks, r.grade, r.attempt_no, r.result_status, r.backlog_status, r.exam_month_year
    FROM result r
    INNER JOIN (
        SELECT student_id, course_id, MAX(attempt_no) AS max_attempt
        FROM result
        GROUP BY student_id, course_id
    ) la ON r.student_id = la.student_id AND r.course_id = la.course_id AND r.attempt_no = la.max_attempt
");

$results = 0; $pass = 0; $fail = 0; $backlog = 0; $low = 0; $o_grade = 0;
$first_attempt_pass = 0;
$gradeCounts = [];
$lowStudents = [];

while ($row = $latestRes->fetch_assoc()) {
    $results++;
    $status = strtoupper((string)$row['result_status']);
    if ($status === 'PASS') {
        $pass++;
        if ((int)$row['attempt_no'] === 1) {
            $first_attempt_pass++;
        }
    } else {
        $fail++;
        $backlog++;
    }
    if ((float)$row['marks'] < 50.0 && $status !== 'PASS') {
        $lowStudents[(int)$row['student_id']] = true;
    }
    if ((string)$row['grade'] === 'O' && $status === 'PASS') {
        $o_grade++;
    }
    $g = (string)$row['grade'];
    $gradeCounts[$g] = ($gradeCounts[$g] ?? 0) + 1;
}
ksort($gradeCounts);
$low = count($lowStudents);

$mal = (int)$conn->query("SELECT COUNT(*) AS c FROM malpractice")->fetch_assoc()['c'];
$pending = (int)$conn->query("
    SELECT COUNT(DISTINCT e.student_id, e.course_id) AS c
    FROM enrollment e
    LEFT JOIN result r ON e.student_id = r.student_id AND e.course_id = r.course_id
    WHERE r.result_id IS NULL
")->fetch_assoc()['c'];

$pass_pct = $results > 0 ? round(($pass / $results) * 100) : 0;
$fail_pct = $results > 0 ? round(($fail / $results) * 100) : 0;

$rankings = get_class_rankings($conn);
$topper   = $rankings[0] ?? null;

$g_labels = array_keys($gradeCounts);
$g_data   = array_values($gradeCounts);

$recent = $conn->query("
    SELECT s.name, c.course_title, r.marks, r.grade, r.result_status, r.exam_month_year
    FROM result r
    JOIN student s ON r.student_id = s.student_id
    JOIN course c ON r.course_id = c.course_id
    ORDER BY r.result_id DESC
    LIMIT 5
");

$hour = (int)date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ScoreHive - Teacher Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/layout.css?v=2.0">
<style>
.dash-header { display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px; margin-bottom:24px; }
.dash-title { margin:0; color:#1e293b; font-size:30px; font-weight:800; letter-spacing:-0.5px; }
.dash-subtitle { margin:6px 0 0; color:#64748b; font-size:15px; }
.dash-date { color:#64748b; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:8px; display:block; }

.btn-modern {
    background: linear-gradient(135deg, #1e293b, #0f172a);
    color: white !important; padding: 11px 20px;
    border-radius: 10px; font-weight: 600; font-size: 14px;
    display: inline-block; text-decoration: none;
}

.summary-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:18px; margin-bottom:24px; }
.sum-card { background:white; border-radius:16px; padding:22px; display:flex; align-items:center; gap:18px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); }
.sum-icon { width:58px; height:58px; border-radius:16px; display:flex; align-items:center; justify-content:center; font-size:26px; flex-shrink:0; }
.bg-gradient-blue { background:linear-gradient(135deg, #dbeafe 0%, #93c5fd 100%); }
.bg-gradient-orange { background:linear-gradient(135deg, #fef3c7 0%, #fdba74 100%); }
.bg-gradient-green { background:linear-gradient(135deg, #d1fae5 0%, #6ee7b7 100%); }
.bg-gradient-red { background:linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%); }
.sum-val { font-size:32px; font-weight:800; color:#1e293b; line-height:1.1; }
.sum-lbl { font-size:12px; color:#64748b; font-weight:700; margin-top:4px; text-transform:uppercase; letter-spacing:0.6px; }

.ov-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:18px; margin-bottom:24px; }
.ov-card { background:white; border-radius:16px; padding:20px; text-align:center; box-shadow:var(--shadow-md); border:1px solid var(--border-color); position:relative; overflow:hidden; }
.ov-card::before { content:''; position:absolute; top:0; left:0; width:100%; height:4px; }
.border-pass::before { background:#10b981; }
.border-fail::before { background:#ef4444; }
.border-warn::before { background:#f59e0b; }
.border-info::before { background:#3b82f6; }
.border-purple::before { background:#8b5cf6; }
.ov-icon { font-size: 28px; margin-bottom: 10px; display:inline-block; }
.ov-val { font-size:26px; font-weight:800; color:#1e293b; margin-bottom:4px; }
.ov-lbl { font-size:13px; color:#475569; font-weight:700; margin-bottom:4px; }
.ov-sub { font-size:12px; color:#64748b; }
.progress-bg { margin-top:12px; background:#f1f5f9; border-radius:6px; height:6px; overflow:hidden; }
.progress-bar { height:100%; border-radius:6px; }

.alert-section { display: flex; flex-direction: column; gap: 12px; margin-bottom: 24px; }
.alert-item { padding: 14px 18px; border-radius: 12px; font-size: 14px; font-weight: 600; display: flex; justify-content: space-between; align-items: center; flex-wrap:wrap; gap:10px; }
.al-red { background: #fef2f2; color: #991b1b; border-left: 4px solid #ef4444; }
.al-yellow { background: #fffbeb; color: #92400e; border-left: 4px solid #f59e0b; }
.al-blue { background: #eff6ff; color: #1e40af; border-left: 4px solid #3b82f6; }
.al-green { background: #f0fdf4; color: #166534; border-left: 4px solid #10b981; }
.alert-item a { text-decoration: none; font-size: 13px; font-weight: 700; color: inherit; }

.topper-bar {
    background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
    border-radius: 16px; padding: 22px 26px; color: white; display:flex; align-items:center; flex-wrap:wrap; gap:16px;
    box-shadow: 0 10px 25px rgba(79,70,229,0.2); margin-bottom: 24px;
}
.charts-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(290px, 1fr)); gap:20px; margin-bottom:24px; }
.chart-card, .recent-card { background:white; border-radius:16px; padding:22px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); margin-bottom:24px; }
.chart-title { margin:0 0 16px; font-size:16px; color:#1e293b; font-weight:800; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/header.php'; ?>
<div class="main">

<div class="dash-header">
    <div>
        <h2 class="dash-title">Dashboard</h2>
        <p class="dash-subtitle">
            <?= e($greeting) ?>, <strong><?= e($teacherDisplayName) ?></strong>! Here is an overview of academic records.
        </p>
    </div>
    <div>
        <span class="dash-date"><?= date('l, F j, Y') ?></span>
        <a href="reports/index.php" class="btn-modern">&#128202; View Full Reports</a>
    </div>
</div>

<div class="alert-section">
<?php if ($pending > 0): ?>
<div class="alert-item al-blue">
    <span>&#9203; <b><?= $pending ?></b> enrollment(s) are pending initial marks entry.</span>
    <a href="results/enter.php">Enter Results &rarr;</a>
</div>
<?php endif; ?>

<?php if ($backlog > 0): ?>
<div class="alert-item al-red">
    <span>&#9888; <b><?= $backlog ?></b> active backlog(s) require attention.</span>
    <a href="results/backlogs.php">View Backlogs &rarr;</a>
</div>
<?php endif; ?>

<?php if ($low > 0): ?>
<div class="alert-item al-yellow">
    <span>&#128201; <b><?= $low ?></b> student(s) currently have marks below 50.</span>
    <a href="results/view.php?status=FAIL">View Details &rarr;</a>
</div>
<?php endif; ?>

<?php if ($mal > 0): ?>
<div class="alert-item al-red">
    <span>&#128683; <b><?= $mal ?></b> malpractice case(s) recorded.</span>
    <a href="malpractice/list.php">View Cases &rarr;</a>
</div>
<?php endif; ?>

<?php if ($pending === 0 && $backlog === 0 && $low === 0 && $mal === 0): ?>
<div class="alert-item al-green">
    <span>&#10024; Everything is up to date. No pending academic alerts!</span>
</div>
<?php endif; ?>
</div>

<div class="summary-grid">
    <div class="sum-card">
        <div class="sum-icon bg-gradient-blue">&#128104;&#8205;&#127891;</div>
        <div><div class="sum-val"><?= $students ?></div><div class="sum-lbl">Total Students</div></div>
    </div>
    <div class="sum-card">
        <div class="sum-icon bg-gradient-orange">&#128218;</div>
        <div><div class="sum-val"><?= $courses ?></div><div class="sum-lbl">Total Courses</div></div>
    </div>
    <div class="sum-card">
        <div class="sum-icon bg-gradient-green">&#128209;</div>
        <div><div class="sum-val"><?= $results ?></div><div class="sum-lbl">Active Subject Results</div></div>
    </div>
    <div class="sum-card">
        <div class="sum-icon bg-gradient-red">&#9203;</div>
        <div><div class="sum-val"><?= $pending ?></div><div class="sum-lbl">Results Pending</div></div>
    </div>
</div>

<div class="ov-grid">
    <div class="ov-card border-pass">
        <div class="ov-icon">&#127881;</div>
        <div class="ov-val"><?= $pass ?></div>
        <div class="ov-lbl">Passed (Latest)</div>
        <div class="ov-sub"><?= $pass_pct ?>% pass rate</div>
        <div class="progress-bg"><div class="progress-bar" style="width:<?= $pass_pct ?>%;background:#10b981;"></div></div>
    </div>
    <div class="ov-card border-fail">
        <div class="ov-icon">&#128201;</div>
        <div class="ov-val"><?= $fail ?></div>
        <div class="ov-lbl">Failed / Withheld</div>
        <div class="ov-sub"><?= $fail_pct ?>% fail rate</div>
        <div class="progress-bg"><div class="progress-bar" style="width:<?= $fail_pct ?>%;background:#ef4444;"></div></div>
    </div>
    <div class="ov-card border-warn">
        <div class="ov-icon">&#9888;</div>
        <div class="ov-val"><?= $backlog ?></div>
        <div class="ov-lbl">Active Backlogs</div>
        <div class="ov-sub"><?= $results > 0 ? round(($backlog / $results) * 100) : 0 ?>% of subjects</div>
        <div class="progress-bg"><div class="progress-bar" style="width:<?= $results > 0 ? round(($backlog / $results) * 100) : 0 ?>%;background:#f59e0b;"></div></div>
    </div>
    <div class="ov-card border-info">
        <div class="ov-icon">&#128640;</div>
        <div class="ov-val"><?= $first_attempt_pass ?></div>
        <div class="ov-lbl">First Attempt Clears</div>
        <div class="ov-sub"><?= $results > 0 ? round(($first_attempt_pass / $results) * 100) : 0 ?>% clear rate</div>
        <div class="progress-bg"><div class="progress-bar" style="width:<?= $results > 0 ? round(($first_attempt_pass / $results) * 100) : 0 ?>%;background:#3b82f6;"></div></div>
    </div>
    <div class="ov-card border-purple">
        <div class="ov-icon">&#127941;</div>
        <div class="ov-val"><?= $o_grade ?></div>
        <div class="ov-lbl">'O' Grades Awarded</div>
        <div class="ov-sub">Outstanding performances</div>
        <div class="progress-bg"><div class="progress-bar" style="width:<?= $results > 0 ? round(($o_grade / $results) * 100) : 0 ?>%;background:#8b5cf6;"></div></div>
    </div>
</div>

<div style="margin-bottom:24px;">
    <div style="font-size:12px; font-weight:700; color:#64748b; margin-bottom:12px; text-transform:uppercase; letter-spacing:1.2px;">Quick Actions</div>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(195px, 1fr)); gap:14px;">
        <a href="results/enter.php" style="text-decoration:none; background:white; padding:18px; border-radius:14px; display:flex; align-items:center; gap:14px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color);">
            <div style="width:42px; height:42px; border-radius:12px; background:rgba(59, 130, 246, 0.1); display:flex; align-items:center; justify-content:center; font-size:20px;">&#128221;</div>
            <div><div style="font-weight:700; color:#1e293b; font-size:14px;">Enter Results</div><div style="font-size:12px; color:#64748b;">Marks &amp; re-exams</div></div>
        </a>
        <a href="students/add.php" style="text-decoration:none; background:white; padding:18px; border-radius:14px; display:flex; align-items:center; gap:14px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color);">
            <div style="width:42px; height:42px; border-radius:12px; background:rgba(16, 185, 129, 0.1); display:flex; align-items:center; justify-content:center; font-size:20px;">&#10133;</div>
            <div><div style="font-weight:700; color:#1e293b; font-size:14px;">Add Student</div><div style="font-size:12px; color:#64748b;">Create student account</div></div>
        </a>
        <a href="results/backlogs.php" style="text-decoration:none; background:white; padding:18px; border-radius:14px; display:flex; align-items:center; gap:14px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color);">
            <div style="width:42px; height:42px; border-radius:12px; background:rgba(239, 68, 68, 0.1); display:flex; align-items:center; justify-content:center; font-size:20px;">&#128680;</div>
            <div><div style="font-weight:700; color:#1e293b; font-size:14px;">View Backlogs</div><div style="font-size:12px; color:#64748b;">Track active arrears</div></div>
        </a>
        <a href="reports/index.php" style="text-decoration:none; background:white; padding:18px; border-radius:14px; display:flex; align-items:center; gap:14px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color);">
            <div style="width:42px; height:42px; border-radius:12px; background:rgba(139, 92, 246, 0.1); display:flex; align-items:center; justify-content:center; font-size:20px;">&#128202;</div>
            <div><div style="font-weight:700; color:#1e293b; font-size:14px;">Analytics</div><div style="font-size:12px; color:#64748b;">Full reports</div></div>
        </a>
    </div>
</div>

<?php if ($topper): ?>
<div class="topper-bar">
    <div style="font-size:32px;">&#127942;</div>
    <div style="flex:1;">
        <div style="font-size:18px; font-weight:800;">Class Topper &mdash; <?= e($topper['name']) ?></div>
        <div style="font-size:14px; opacity:0.9;">
            Average Score: <b style="color:#fcd34d;"><?= number_format((float)$topper['avg_m'], 2) ?> / 100</b> &bull; CGPA: <b style="color:#fcd34d;"><?= number_format((float)$topper['cgpa'], 2) ?></b>
        </div>
    </div>
    <a href="reports/index.php" style="background:rgba(255,255,255,0.2);color:white;padding:10px 18px;border-radius:10px;font-weight:600;text-decoration:none;font-size:14px;">
        See Full Rankings &rarr;
    </a>
</div>
<?php endif; ?>

<div class="charts-grid">
    <div class="chart-card">
        <h4 class="chart-title">&#128202; Pass vs Fail Overview</h4>
        <?php if ($results === 0): ?>
        <div class="empty-state">No result records yet.</div>
        <?php else: ?>
        <canvas id="passFailChart" height="200"></canvas>
        <?php endif; ?>
    </div>
    <div class="chart-card">
        <h4 class="chart-title">&#127891; Grade Distribution</h4>
        <?php if ($results === 0): ?>
        <div class="empty-state">No grade data yet.</div>
        <?php else: ?>
        <canvas id="gradeChart" height="200"></canvas>
        <?php endif; ?>
    </div>
</div>

<div class="recent-card">
    <h4 style="margin:0 0 18px; font-size:18px; font-weight:800; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <span>&#128336; Recently Entered Results</span>
        <a href="results/view.php" style="font-size:13px;font-weight:600;color:#2563eb;text-decoration:none;background:#eff6ff;padding:8px 14px;border-radius:8px;">View All &rarr;</a>
    </h4>
    <div class="table-box" style="margin-bottom:0; box-shadow:none;">
    <table>
        <thead>
            <tr>
                <th>Student</th><th>Course</th><th style="text-align:center;">Marks</th>
                <th style="text-align:center;">Grade</th><th style="text-align:center;">Status</th><th style="text-align:right;">Exam</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($recent->num_rows === 0): ?>
            <tr><td colspan="6" class="empty-state">No results entered yet.</td></tr>
        <?php else: ?>
            <?php while ($r = $recent->fetch_assoc()):
                $marks_color = $r['marks'] >= 75 ? '#166534' : ($r['marks'] >= 50 ? '#b45309' : '#991b1b');
            ?>
            <tr>
                <td><b><?= e($r['name']) ?></b></td>
                <td><?= e($r['course_title']) ?></td>
                <td style="text-align:center;"><span style="font-weight:800;color:<?= $marks_color ?>;"><?= number_format((float)$r['marks'], 2) ?></span></td>
                <td style="text-align:center;font-weight:700;"><?= e($r['grade']) ?></td>
                <td style="text-align:center;"><span class="badge badge-<?= $r['result_status'] === 'PASS' ? 'pass' : 'fail' ?>"><?= e($r['result_status']) ?></span></td>
                <td style="text-align:right;font-size:13px;color:#64748b;"><?= e($r['exam_month_year']) ?></td>
            </tr>
            <?php endwhile; ?>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

</div>

<?php if ($results > 0): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('passFailChart'), {
    type: 'doughnut',
    data: {
        labels: ['Pass (<?= $pass ?>)', 'Fail / Arrear (<?= $fail ?>)'],
        datasets: [{ data: [<?= $pass ?>, <?= $fail ?>], backgroundColor: ['#10b981','#ef4444'], borderWidth: 0 }]
    },
    options: { plugins: { legend: { position: 'bottom' } }, cutout: '70%' }
});
new Chart(document.getElementById('gradeChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($g_labels) ?>,
        datasets: [{ label: 'Subjects', data: <?= json_encode($g_data) ?>, backgroundColor: ['#3b82f6','#8b5cf6','#f59e0b','#10b981','#ef4444'], borderRadius: 6 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});
</script>
<?php endif; ?>
</body>
</html>
