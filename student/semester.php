<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$sel_sem = (int)($_GET['sem'] ?? 0);

$semesters = [];
foreach ($latestForNav as $lr) {
    $s = (int)$lr['semester'];
    if ($s > 0 && !in_array($s, $semesters, true)) {
        $semesters[] = $s;
    }
}
sort($semesters);

if ($sel_sem === 0 && !empty($semesters)) {
    $sel_sem = $semesters[0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Semester Results - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
.marks-bar-wrap { display:flex; align-items:center; gap:8px; }
.marks-bar { width:52px; height:6px; border-radius:3px; background:#e5e7eb; overflow:hidden; flex-shrink:0; }
.marks-bar-fill { height:100%; border-radius:3px; }
.badge-o { background:#ede9fe; color:#5b21b6; }
.badge-a { background:#d1fae5; color:#065f46; }
.badge-b { background:#dbeafe; color:#1e40af; }
.badge-c { background:#fef3c7; color:#92400e; }
.badge-f { background:#fee2e2; color:#991b1b; }
.sem-tabs { display: flex; gap: 10px; margin-bottom: 24px; overflow-x: auto; padding-bottom: 6px; }
.sem-tab {
    padding: 10px 20px; background: white; border-radius: 12px;
    color: #475569; text-decoration: none; font-weight: 700; font-size: 14px;
    border: 1px solid #e2e8f0; transition: all 0.2s ease; white-space: nowrap;
}
.sem-tab:hover { color: #ff8c00; border-color: #ff8c00; }
.sem-tab.active { background: #ff8c00; color: white; border-color: #ff8c00; box-shadow: 0 4px 12px rgba(255, 140, 0, 0.28); }
</style>
</head>
<body>
<div class="main">
<div class="page-title">Semester-wise Results</div>

<?php if (empty($semesters)): ?>
<div class="card" style="text-align:center; padding:42px; color:#64748b;">
    No semester results have been published yet.
</div>
<?php else: ?>

<div class="sem-tabs">
    <?php foreach ($semesters as $s): ?>
    <a href="?sem=<?= (int)$s ?>" class="sem-tab <?= $sel_sem === $s ? 'active' : '' ?>">
        Semester <?= (int)$s ?>
    </a>
    <?php endforeach; ?>
</div>

<?php
    $semStmt = $conn->prepare("SELECT sgpa, cgpa, backlog_count FROM semester_result WHERE student_id = ? AND semester = ? LIMIT 1");
    $semStmt->bind_param('ii', $sid, $sel_sem);
    $semStmt->execute();
    $sem_info = $semStmt->get_result()->fetch_assoc();
    $semStmt->close();

    $all_rows = get_student_latest_results($conn, $sid, $sel_sem);

    $total_marks = 0.0;
    $count       = count($all_rows);
    $pass_count  = 0;
    $fail_count  = 0;
    foreach ($all_rows as $r) {
        $total_marks += (float)$r['marks'];
        if ($r['result_status'] === 'PASS') {
            $pass_count++;
        } else {
            $fail_count++;
        }
    }
    $backlog_count = $sem_info ? (int)$sem_info['backlog_count'] : $fail_count;
?>

<div class="stat-grid stat-grid-4">
    <div class="stat-card">
        <div class="stat-icon blue">&#128197;</div>
        <div>
            <div class="stat-val"><?= $sel_sem ?></div>
            <div class="stat-lbl">Semester</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon orange">&#11088;</div>
        <div>
            <div class="stat-val" style="color:#ff8c00;"><?= $sem_info ? number_format((float)$sem_info['sgpa'], 2) : '-' ?></div>
            <div class="stat-lbl">SGPA</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon purple">&#128202;</div>
        <div>
            <div class="stat-val" style="color:#6f42c1;"><?= $sem_info ? number_format((float)$sem_info['cgpa'], 2) : '-' ?></div>
            <div class="stat-lbl">CGPA</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red">&#9888;</div>
        <div>
            <div class="stat-val" style="color:<?= $backlog_count > 0 ? '#dc3545' : '#10b981' ?>;"><?= $backlog_count ?></div>
            <div class="stat-lbl">Backlogs</div>
        </div>
    </div>
</div>

<div class="card">
    <h3>&#128196; Semester <?= $sel_sem ?> &mdash; Subject Results</h3>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>#</th><th>Subject</th><th>Code</th>
                <th>Credits</th><th>Marks</th><th>Grade</th>
                <th>Status</th><th>Attempt</th><th>Exam</th>
            </tr>
        </thead>
        <tbody>
        <?php $i = 1; foreach ($all_rows as $r):
            $pct       = (float)$r['marks'];
            $bar_color = $pct >= 75 ? '#10b981' : ($pct >= 50 ? '#f59e0b' : '#ef4444');
            $gradeClass = strtolower((string)$r['grade']);
            if (!in_array($gradeClass, ['o','a','b','c','f'], true)) $gradeClass = 'none';
        ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><b><?= e($r['course_title']) ?></b></td>
            <td style="color:#64748b;font-size:12px;"><?= e($r['course_code']) ?></td>
            <td style="text-align:center;"><?= (int)$r['credit'] ?></td>
            <td>
                <div class="marks-bar-wrap">
                    <span style="min-width:44px;font-weight:700;color:<?= $bar_color ?>;"><?= number_format($pct, 2) ?></span>
                    <div class="marks-bar">
                        <div class="marks-bar-fill" style="width:<?= min(100, max(0, $pct)) ?>%;background:<?= $bar_color ?>;"></div>
                    </div>
                </div>
            </td>
            <td><span class="badge badge-<?= e($gradeClass) ?>"><?= e($r['grade']) ?></span></td>
            <td><span class="badge badge-<?= $r['result_status'] === 'PASS' ? 'pass' : 'fail' ?>"><?= e($r['result_status']) ?></span></td>
            <td style="text-align:center;"><?= (int)$r['attempt_no'] ?></td>
            <td style="font-size:12px;"><?= e($r['exam_month_year'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>

        <?php if ($count > 0): ?>
        <tr style="background:#f8fafc;font-weight:bold;">
            <td colspan="4" style="text-align:right;color:#475569;">Summary:</td>
            <td style="color:#2563eb;">Avg: <?= round($total_marks / $count, 1) ?></td>
            <td></td>
            <td>
                <span style="color:#16a34a;"><?= $pass_count ?> Pass</span> /
                <span style="color:#dc2626;"><?= $fail_count ?> Fail</span>
            </td>
            <td colspan="2"></td>
        </tr>
        <?php else: ?>
        <tr><td colspan="9" style="text-align:center;color:#64748b;padding:30px;">No subjects found for this semester.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php endif; ?>
</div>
</body>
</html>
