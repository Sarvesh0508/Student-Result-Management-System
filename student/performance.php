<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$stats = get_student_summary_stats($conn, $sid);

$semStmt = $conn->prepare("SELECT semester, sgpa, cgpa FROM semester_result WHERE student_id = ? ORDER BY semester ASC");
$semStmt->bind_param('i', $sid);
$semStmt->execute();
$sgpa_res = $semStmt->get_result();
$sem_labels = []; $sgpa_data = []; $cgpa_data = [];
while ($s = $sgpa_res->fetch_assoc()) {
    $sem_labels[] = 'Sem ' . (int)$s['semester'];
    $sgpa_data[]  = (float)$s['sgpa'];
    $cgpa_data[]  = (float)$s['cgpa'];
}
$semStmt->close();

$gradeCounts = [];
foreach ($latestForNav as $r) {
    $g = (string)$r['grade'];
    $gradeCounts[$g] = ($gradeCounts[$g] ?? 0) + 1;
}
ksort($gradeCounts);

$subjRows = $latestForNav;
usort($subjRows, fn($a, $b) => ((float)$b['marks']) <=> ((float)$a['marks']));

$s_labels = []; $s_marks = []; $s_colors = [];
foreach ($subjRows as $s) {
    $title      = (string)$s['course_title'];
    $s_labels[] = strlen($title) > 15 ? substr($title, 0, 15) . '...' : $title;
    $m          = (float)$s['marks'];
    $s_marks[]  = $m;
    $s_colors[] = $m >= 75 ? '#10b981' : ($m >= 50 ? '#f59e0b' : '#ef4444');
}

$lowRows = array_values(array_filter($latestForNav, fn($r) => strtoupper((string)$r['result_status']) !== 'PASS'));
usort($lowRows, fn($a, $b) => ((float)$a['marks']) <=> ((float)$b['marks']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Performance - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
.marks-bar-wrap { display:flex; align-items:center; gap:8px; }
.marks-bar { width:52px; height:6px; border-radius:3px; background:#e5e7eb; overflow:hidden; flex-shrink:0; }
.marks-bar-fill { height:100%; border-radius:3px; }
</style>
</head>
<body>
<div class="main">
<div class="page-title">&#128202; Performance Analysis</div>

<div class="stat-grid stat-grid-4">
    <div class="stat-card">
        <div class="stat-icon green">&#9989;</div>
        <div>
            <div class="stat-val" style="color:#16a34a;"><?= (int)$stats['pass_pct'] ?>%</div>
            <div class="stat-lbl">Pass Rate</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">&#128200;</div>
        <div>
            <div class="stat-val"><?= e($stats['avg_marks']) ?></div>
            <div class="stat-lbl">Average Marks</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">&#11014;</div>
        <div>
            <div class="stat-val" style="color:#16a34a;"><?= e($stats['highest']) ?></div>
            <div class="stat-lbl">Highest Marks</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red">&#11015;</div>
        <div>
            <div class="stat-val" style="color:#dc2626;"><?= e($stats['lowest']) ?></div>
            <div class="stat-lbl">Lowest Marks</div>
        </div>
    </div>
</div>

<?php if ($stats['total'] === 0): ?>
<div class="card" style="text-align:center; padding:42px; color:#64748b;">
    Performance charts will appear once your exam results are recorded.
</div>
<?php else: ?>
<div class="responsive-2col">
    <div class="card">
        <h3>&#128202; Subject-wise Marks (Latest Attempt)</h3>
        <canvas id="subjectChart" height="220"></canvas>
    </div>
    <div class="card">
        <h3>&#127891; Grade Distribution (Latest Attempt)</h3>
        <canvas id="gradeChart" height="220"></canvas>
    </div>
</div>

<?php if (!empty($sem_labels)): ?>
<div class="card">
    <h3>&#128201; SGPA / CGPA Trend</h3>
    <canvas id="trendChart" height="110"></canvas>
</div>
<?php endif; ?>

<?php if (!empty($lowRows)): ?>
<div class="card">
    <h3>&#128201; Subjects Requiring Attention</h3>
    <div class="alert alert-danger">
        &#9888; Focus on these subjects &mdash; you need to clear them.
    </div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr><th>Subject</th><th>Marks</th><th>Grade</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($lowRows as $lw): ?>
        <tr style="background:#fff5f5;">
            <td><b style="color:#dc2626;"><?= e($lw['course_title']) ?></b></td>
            <td>
                <div class="marks-bar-wrap">
                    <span style="color:#dc2626;font-weight:bold;"><?= number_format((float)$lw['marks'], 2) ?></span>
                    <div class="marks-bar">
                        <div class="marks-bar-fill" style="width:<?= min(100, (float)$lw['marks']) ?>%;background:#dc2626;"></div>
                    </div>
                </div>
            </td>
            <td><span class="badge badge-fail"><?= e($lw['grade']) ?></span></td>
            <td><span class="badge badge-active"><?= e($lw['result_status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="alert alert-success" style="margin-bottom:0;">
        &#9989; Great! No active backlogs or subjects below 50 in your latest attempts.
    </div>
</div>
<?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('subjectChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($s_labels) ?>,
        datasets: [{ label: 'Marks', data: <?= json_encode($s_marks) ?>, backgroundColor: <?= json_encode($s_colors) ?>, borderRadius: 6 }]
    },
    options: { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, max: 100 } } }
});

new Chart(document.getElementById('gradeChart'), {
    type: 'pie',
    data: {
        labels: <?= json_encode(array_keys($gradeCounts)) ?>,
        datasets: [{ data: <?= json_encode(array_values($gradeCounts)) ?>, backgroundColor: ['#10b981','#3b82f6','#06b6d4','#f59e0b','#ef4444'], borderWidth: 2 }]
    },
    options: { plugins: { legend: { position: 'bottom', labels: { padding: 16, font: { family: 'Outfit', weight: 600 } } } } }
});

<?php if (!empty($sem_labels)): ?>
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode($sem_labels) ?>,
        datasets: [
            { label: 'SGPA', data: <?= json_encode($sgpa_data) ?>, borderColor: '#ff8c00', backgroundColor: 'rgba(255,140,0,0.1)', tension: 0.35, fill: true, pointRadius: 5 },
            { label: 'CGPA', data: <?= json_encode($cgpa_data) ?>, borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.1)', tension: 0.35, fill: true, pointRadius: 5 }
        ]
    },
    options: {
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { min: 0, max: 10, ticks: { stepSize: 1 } }, x: { grid: { display: false } } }
    }
});
<?php endif; ?>
</script>
<?php endif; ?>
</div>
</body>
</html>
