<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$stats       = get_student_summary_stats($conn, $sid);
$total       = $stats['total'];
$pass        = $stats['pass'];
$fail        = $stats['fail'];
$avg         = $stats['avg_marks'];
$highest     = $stats['highest'];
$lowest      = $stats['lowest'];
$pass_perc   = $stats['pass_pct'];
$cgpa        = $stats['cgpa'];
$sgpa        = $stats['sgpa'];
$current_sem = $stats['current_sem'];

$latestRows = $latestForNav;
$earliestExam = '';
$earliestKey  = PHP_INT_MAX;
foreach ($latestRows as $lr) {
    $k = parse_exam_sort_key((string)($lr['exam_month_year'] ?? ''));
    if ($k > 0 && $k < $earliestKey) {
        $earliestKey  = $k;
        $earliestExam = (string)$lr['exam_month_year'];
    }
}
$batch_year = resolve_batch_year($info, $earliestExam);

$rankings = get_class_rankings($conn);
$rank = '-';
foreach ($rankings as $rr) {
    if ((int)$rr['student_id'] === $sid) {
        $rank = '#' . (int)$rr['rank'];
        break;
    }
}

$recentRows = $latestRows;
usort($recentRows, function ($a, $b) {
    $ka = parse_exam_sort_key((string)($a['exam_month_year'] ?? ''));
    $kb = parse_exam_sort_key((string)($b['exam_month_year'] ?? ''));
    if ($kb !== $ka) {
        return $kb <=> $ka;
    }
    return ((int)$b['result_id']) <=> ((int)$a['result_id']);
});
$recentRows = array_slice($recentRows, 0, 5);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
    .dash-header { display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px; margin-bottom:24px; }
    .dash-title { margin:0; color:#1e293b; font-size:28px; font-weight:800; }
    .dash-subtitle { margin:5px 0 0; color:#64748b; font-size:15px; }

    .profile-banner {
        background: linear-gradient(135deg, #0f2027, #203a43);
        border-radius: 16px; padding: 24px; color: white; display:flex; align-items:center; flex-wrap:wrap; gap:20px; margin-bottom: 24px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    }
    .profile-avatar-big { width:72px; height:72px; border-radius:50%; background:#ff8c00; display:flex; align-items:center; justify-content:center; font-size:30px; font-weight:800; flex-shrink:0; box-shadow: 0 0 0 5px rgba(255,255,255,0.12); }
    .profile-info h2 { margin:0; font-size:22px; font-weight:800; }
    .profile-info p { margin:5px 0 0; opacity:0.85; font-size:14px; }
    .banner-rank { margin-left:auto; text-align:right; }

    .summary-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:18px; margin-bottom:24px; }
    .sum-card { background:white; border-radius:16px; padding:22px; display:flex; align-items:center; gap:18px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); }
    .sum-icon { width:54px; height:54px; border-radius:14px; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0; }
    .bg-blue { background:#eff6ff; color:#3b82f6; }
    .bg-green { background:#f0fdf4; color:#10b981; }
    .bg-orange { background:#fff7ed; color:#f97316; }
    .bg-purple { background:#f5f3ff; color:#8b5cf6; }
    .sum-val { font-size:26px; font-weight:800; color:#1e293b; line-height:1.1; }
    .sum-lbl { font-size:12px; color:#64748b; font-weight:700; margin-top:4px; text-transform:uppercase; letter-spacing:0.5px; }

    .ov-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:18px; margin-bottom:24px; }
    .ov-card { background:white; border-radius:16px; padding:20px; text-align:center; box-shadow:var(--shadow-md); border:1px solid var(--border-color); position:relative; overflow:hidden; }
    .ov-card::before { content:''; position:absolute; top:0; left:0; width:100%; height:4px; }
    .border-pass::before { background:#10b981; }
    .border-fail::before { background:#ef4444; }
    .border-rank::before { background:#8b5cf6; }
    .ov-icon { font-size: 22px; margin-bottom: 8px; display:inline-block; }
    .ov-val { font-size:24px; font-weight:800; color:#1e293b; margin-bottom:4px; }
    .ov-lbl { font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase; }

    .alert-section { display: flex; flex-direction: column; gap: 12px; margin-bottom: 24px; }
    .alert-item { padding: 14px 18px; border-radius: 12px; font-size: 14px; font-weight: 600; display: flex; align-items: center; flex-wrap:wrap; gap: 12px; border-left: 5px solid transparent; }
    .al-red { background: #fef2f2; color: #991b1b; border-left-color: #ef4444; }
    .al-yellow { background: #fffbeb; color: #92400e; border-left-color: #f59e0b; }

    .table-box { background:white; border-radius:16px; padding:20px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); }
    .table-title { margin:0 0 15px; font-size:16px; font-weight:800; color:#1e293b; display:flex; align-items:center; gap:8px; }
</style>
</head>
<body>
<div class="main">

    <div class="dash-header">
        <div>
            <div class="dash-title">Student Dashboard</div>
            <p class="dash-subtitle">Welcome back, <b><?= e($sname) ?></b>!</p>
        </div>
        <div style="font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase;"><?= date('l, d M Y') ?></div>
    </div>

    <div class="profile-banner">
        <div class="profile-avatar-big"><?= e($initials) ?></div>
        <div class="profile-info">
            <h2><?= e($sname) ?></h2>
            <p><?= e($dept) ?> Department &nbsp;|&nbsp; Semester <?= (int)$current_sem ?></p>
            <div style="margin-top:10px; display:flex; flex-wrap:wrap; gap:10px;">
                <span style="background:rgba(255,255,255,0.12); padding:4px 12px; border-radius:20px; font-size:12px; font-weight:700;">&#127891; Batch <?= e($batch_year) ?></span>
                <span style="background:rgba(255,255,255,0.12); padding:4px 12px; border-radius:20px; font-size:12px; font-weight:700;">CGPA: <?= e($cgpa) ?></span>
                <span style="background:rgba(255,255,255,0.12); padding:4px 12px; border-radius:20px; font-size:12px; font-weight:700;">SGPA: <?= e($sgpa) ?></span>
            </div>
        </div>
        <div class="banner-rank">
            <div style="font-size:32px; font-weight:800; color:#ff8c00;"><?= e($rank) ?></div>
            <div style="font-size:11px; opacity:0.85; font-weight:700; text-transform:uppercase;">Class Rank</div>
        </div>
    </div>

    <?php if ($backlog_count > 0 || !empty($info['is_detained']) || $mal_count > 0): ?>
    <div class="alert-section">
        <?php if ($backlog_count > 0): ?>
        <div class="alert-item al-red">
            <span>&#9888;</span> You have <b><?= $backlog_count ?></b> active backlog(s).
            <a href="backlogs.php" style="margin-left:auto; color:inherit;">View Details &rarr;</a>
        </div>
        <?php endif; ?>
        <?php if (!empty($info['is_detained'])): ?>
        <div class="alert-item al-red">
            <span>&#128683;</span> <b>DETAINED:</b> You are currently marked as detained. Please contact your department head immediately.
        </div>
        <?php endif; ?>
        <?php if ($mal_count > 0): ?>
        <div class="alert-item al-yellow">
            <span>&#128683;</span> <b><?= $mal_count ?></b> malpractice case(s) on record.
            <a href="malpractice.php" style="margin-left:auto; color:inherit;">View Details &rarr;</a>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="sum-card">
            <div class="sum-icon bg-blue">&#128218;</div>
            <div>
                <div class="sum-val"><?= $total ?></div>
                <div class="sum-lbl">Total Subjects</div>
            </div>
        </div>
        <div class="sum-card">
            <div class="sum-icon bg-green">&#9989;</div>
            <div>
                <div class="sum-val"><?= $pass ?></div>
                <div class="sum-lbl">Passed</div>
            </div>
        </div>
        <div class="sum-card">
            <div class="sum-icon bg-orange">&#128200;</div>
            <div>
                <div class="sum-val"><?= e($avg) ?></div>
                <div class="sum-lbl">Avg Marks</div>
            </div>
        </div>
        <div class="sum-card">
            <div class="sum-icon bg-purple">&#127942;</div>
            <div>
                <div class="sum-val"><?= e($cgpa) ?></div>
                <div class="sum-lbl">Current CGPA</div>
            </div>
        </div>
    </div>

    <div class="ov-grid">
        <div class="ov-card border-pass">
            <span class="ov-icon">&#10024;</span>
            <div class="ov-val"><?= e($highest) ?></div>
            <div class="ov-lbl">Highest Mark</div>
        </div>
        <div class="ov-card border-fail">
            <span class="ov-icon">&#128201;</span>
            <div class="ov-val"><?= e($lowest) ?></div>
            <div class="ov-lbl">Lowest Mark</div>
        </div>
        <div class="ov-card border-rank">
            <span class="ov-icon">&#129351;</span>
            <div class="ov-val"><?= e($rank) ?></div>
            <div class="ov-lbl">Position</div>
        </div>
        <div class="ov-card border-pass">
            <span class="ov-icon">&#10004;</span>
            <div class="ov-val"><?= (int)$pass_perc ?>%</div>
            <div class="ov-lbl">Pass Rate</div>
        </div>
    </div>

    <div class="responsive-2-1">
        <div class="table-box">
            <h3 class="table-title">&#128196; Recent Results</h3>
            <?php if (empty($recentRows)): ?>
            <div style="text-align:center; padding:32px; color:#64748b;">
                No results have been published for your account yet.
            </div>
            <?php else: ?>
            <div class="table-wrap">
                <table style="min-width:420px;">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th style="text-align:center;">Marks</th>
                            <th style="text-align:center;">Grade</th>
                            <th style="text-align:center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentRows as $r): ?>
                        <tr>
                            <td style="font-weight:600;"><?= e($r['course_title']) ?></td>
                            <td style="text-align:center; font-weight:700;"><?= number_format((float)$r['marks'], 2) ?></td>
                            <td style="text-align:center;"><span class="badge badge-none"><?= e($r['grade']) ?></span></td>
                            <td style="text-align:center;"><span class="badge badge-<?= $r['result_status'] === 'PASS' ? 'pass' : 'fail' ?>"><?= e($r['result_status']) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div style="margin-top:15px; text-align:right;">
                <a href="results.php" style="font-size:13px; font-weight:700; color:#3b82f6; text-decoration:none;">View All Results &rarr;</a>
            </div>
            <?php endif; ?>
        </div>
        <div class="table-box">
            <h3 class="table-title">&#128202; Marks Split</h3>
            <?php if ($total === 0): ?>
            <div style="text-align:center; padding:40px 12px; color:#64748b; font-size:14px;">
                Chart will appear once results are published.
            </div>
            <?php else: ?>
            <canvas id="passFailChart" height="230"></canvas>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php if ($total > 0): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('passFailChart'), {
    type: 'doughnut',
    data: {
        labels: ['Pass', 'Fail'],
        datasets: [{
            data: [<?= (int)$pass ?>, <?= (int)$fail ?>],
            backgroundColor: ['#10b981', '#ef4444'],
            borderWidth: 0,
            hoverOffset: 6
        }]
    },
    options: {
        plugins: { legend: { position: 'bottom', labels: { font: { family: 'Outfit', size: 12, weight: 600 } } } },
        cutout: '70%'
    }
});
</script>
<?php endif; ?>
</body>
</html>
