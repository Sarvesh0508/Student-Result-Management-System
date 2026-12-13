<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';
require_once __DIR__ . '/../../includes/calculations.php';

// Aggregate using latest attempt per (student_id, course_id)
$latestQuery = $conn->query("
    SELECT r.result_id, r.student_id, r.course_id, r.marks, r.grade, r.attempt_no, r.result_status,
           s.department, c.course_title
    FROM result r
    JOIN student s ON r.student_id = s.student_id
    JOIN course c ON r.course_id = c.course_id
    INNER JOIN (
        SELECT student_id, course_id, MAX(attempt_no) AS max_attempt
        FROM result
        GROUP BY student_id, course_id
    ) la ON r.student_id = la.student_id AND r.course_id = la.course_id AND r.attempt_no = la.max_attempt
");

$pass = 0; $fail = 0; $total_results = 0; $sum_marks = 0.0;
$grades = [];
$courseAgg = [];
$deptAgg   = [];
$buckets   = ['90-100' => 0, '75-89' => 0, '60-74' => 0, '50-59' => 0, '0-49' => 0];

while ($row = $latestQuery->fetch_assoc()) {
    $total_results++;
    $m = (float)$row['marks'];
    $sum_marks += $m;
    $status = strtoupper((string)$row['result_status']);
    if ($status === 'PASS') {
        $pass++;
    } else {
        $fail++;
    }

    $g = (string)$row['grade'];
    $grades[$g] = ($grades[$g] ?? 0) + 1;

    if ($m >= 90) $buckets['90-100']++;
    elseif ($m >= 75) $buckets['75-89']++;
    elseif ($m >= 60) $buckets['60-74']++;
    elseif ($m >= 50) $buckets['50-59']++;
    else $buckets['0-49']++;

    $ct = (string)$row['course_title'];
    if (!isset($courseAgg[$ct])) $courseAgg[$ct] = ['sum' => 0.0, 'cnt' => 0];
    $courseAgg[$ct]['sum'] += $m;
    $courseAgg[$ct]['cnt']++;

    $dept = (string)$row['department'];
    if (!isset($deptAgg[$dept])) $deptAgg[$dept] = ['pass' => 0, 'fail' => 0];
    if ($status === 'PASS') $deptAgg[$dept]['pass']++; else $deptAgg[$dept]['fail']++;
}
ksort($grades);

$courseAvgs = [];
foreach ($courseAgg as $title => $agg) {
    $courseAvgs[$title] = round($agg['sum'] / $agg['cnt'], 1);
}
arsort($courseAvgs);
$courseAvgs = array_slice($courseAvgs, 0, 8, true);

$total_students = (int)$conn->query("SELECT COUNT(*) AS c FROM student")->fetch_assoc()['c'];
$avg_marks = $total_results > 0 ? round($sum_marks / $total_results, 2) : 0;
$pass_pct  = $total_results > 0 ? round(($pass / $total_results) * 100, 1) : 0;

$rankings = get_class_rankings($conn);
$top_student_q = $rankings[0] ?? null;
$top_10 = array_slice($rankings, 0, 10);

$dept_labels = array_keys($deptAgg);
$dept_pass   = array_column($deptAgg, 'pass');
$dept_fail   = array_column($deptAgg, 'fail');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports &amp; Analytics - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
<style>
.stat-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:15px; margin-bottom:24px; }
.stat { background:white; border-radius:14px; padding:18px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color); text-align:center; }
.stat .val { font-size:26px; font-weight:800; color:#0f172a; }
.stat .lbl { font-size:12px; color:#64748b; margin-top:4px; font-weight:600; }
.chart-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(290px, 1fr)); gap:20px; margin-bottom:20px; }
.chart-box, .chart-full { background:white; border-radius:16px; padding:22px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); margin-bottom:20px; }
.chart-box h3, .chart-full h3 { margin:0 0 15px; font-size:16px; font-weight:800; color:#0f172a; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">Reports &amp; Analytics</div>

<div class="stat-grid">
    <div class="stat"><div class="val"><?= $total_students ?></div><div class="lbl">Total Students</div></div>
    <div class="stat"><div class="val"><?= $total_results ?></div><div class="lbl">Active Subject Results</div></div>
    <div class="stat"><div class="val" style="color:#16a34a;"><?= $pass_pct ?>%</div><div class="lbl">Pass Rate</div></div>
    <div class="stat"><div class="val" style="color:#2563eb;"><?= $avg_marks ?></div><div class="lbl">Avg Marks</div></div>
    <div class="stat">
        <div class="val" style="font-size:16px;padding-top:6px;"><?= e($top_student_q['name'] ?? 'N/A') ?></div>
        <div class="lbl">Top Performer (<?= isset($top_student_q['avg_m']) ? number_format((float)$top_student_q['avg_m'], 1) : '-' ?>)</div>
    </div>
</div>

<?php if ($total_results === 0): ?>
<div class="chart-full empty-state">No exam results available yet to generate charts.</div>
<?php else: ?>
<div class="chart-grid">
    <div class="chart-box">
        <h3>&#128200; Pass vs Fail</h3>
        <canvas id="passFailChart" height="220"></canvas>
    </div>
    <div class="chart-box">
        <h3>&#127891; Grade Distribution</h3>
        <canvas id="gradeChart" height="220"></canvas>
    </div>
</div>

<div class="chart-full">
    <h3>&#128202; Marks Distribution (Buckets)</h3>
    <canvas id="bucketChart" height="100"></canvas>
</div>

<div class="chart-full">
    <h3>&#128218; Average Marks per Course</h3>
    <canvas id="courseChart" height="100"></canvas>
</div>

<?php if (count($dept_labels) > 1): ?>
<div class="chart-full">
    <h3>&#127979; Department-wise Pass / Fail</h3>
    <canvas id="deptChart" height="100"></canvas>
</div>
<?php endif; ?>

<div class="chart-full">
    <h3>&#127942; Top 10 Students (Latest Attempts)</h3>
    <div class="table-box" style="margin-bottom:0; box-shadow:none;">
    <table>
        <thead>
            <tr><th>Rank</th><th>Student</th><th>Department</th><th>Avg Marks</th><th>CGPA</th><th>Passed / Total</th></tr>
        </thead>
        <tbody>
        <?php foreach ($top_10 as $t): ?>
        <tr>
            <td>
                <?php
                if ($t['rank'] === 1) echo '&#129351;';
                elseif ($t['rank'] === 2) echo '&#129352;';
                elseif ($t['rank'] === 3) echo '&#129353;';
                else echo '#' . (int)$t['rank'];
                ?>
            </td>
            <td><b><?= e($t['name']) ?></b></td>
            <td><?= e($t['department']) ?></td>
            <td><b><?= number_format((float)$t['avg_m'], 2) ?></b></td>
            <td><?= number_format((float)$t['cgpa'], 2) ?></td>
            <td><?= (int)$t['passed'] ?> / <?= (int)$t['total_r'] ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
const COLORS = ['#10b981','#3b82f6','#8b5cf6','#f59e0b','#ef4444','#06b6d4'];
new Chart(document.getElementById('passFailChart'), {
    type: 'doughnut',
    data: { labels: ['Pass', 'Fail'], datasets: [{ data: [<?= $pass ?>, <?= $fail ?>], backgroundColor: ['#10b981','#ef4444'], borderWidth: 2 }] },
    options: { plugins: { legend: { position: 'bottom' } }, cutout: '65%' }
});
new Chart(document.getElementById('gradeChart'), {
    type: 'bar',
    data: { labels: <?= json_encode(array_keys($grades)) ?>, datasets: [{ label: 'Subjects', data: <?= json_encode(array_values($grades)) ?>, backgroundColor: COLORS, borderRadius: 6 }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});
new Chart(document.getElementById('bucketChart'), {
    type: 'bar',
    data: { labels: <?= json_encode(array_keys($buckets)) ?>, datasets: [{ label: 'Count', data: <?= json_encode(array_values($buckets)) ?>, backgroundColor: ['#10b981','#06b6d4','#3b82f6','#f59e0b','#ef4444'], borderRadius: 6 }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});
new Chart(document.getElementById('courseChart'), {
    type: 'bar',
    data: { labels: <?= json_encode(array_keys($courseAvgs)) ?>, datasets: [{ label: 'Average Marks', data: <?= json_encode(array_values($courseAvgs)) ?>, backgroundColor: '#3b82f6', borderRadius: 6 }] },
    options: { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, max: 100 } } }
});
<?php if (count($dept_labels) > 1): ?>
new Chart(document.getElementById('deptChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($dept_labels) ?>,
        datasets: [
            { label: 'Pass', data: <?= json_encode($dept_pass) ?>, backgroundColor: '#10b981', borderRadius: 4 },
            { label: 'Fail', data: <?= json_encode($dept_fail) ?>, backgroundColor: '#ef4444', borderRadius: 4 }
        ]
    },
    options: { plugins: { legend: { position: 'bottom' } }, scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } } }
});
<?php endif; ?>
</script>
<?php endif; ?>

</div>
</body>
</html>
