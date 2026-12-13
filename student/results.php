<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$filter_sem    = isset($_GET['semester']) && $_GET['semester'] !== '' ? (int)$_GET['semester'] : 0;
$filter_status = strtoupper(trim((string)($_GET['status'] ?? '')));
if (!in_array($filter_status, ['', 'PASS', 'FAIL', 'WITHHELD', 'INCOMPLETE'], true)) {
    $filter_status = '';
}
$search = trim((string)($_GET['search'] ?? ''));

$completed_sems = [];
foreach ($latestForNav as $lr) {
    $s = (int)$lr['semester'];
    if ($s > 0 && !in_array($s, $completed_sems, true)) {
        $completed_sems[] = $s;
    }
}
sort($completed_sems);
$max_sem = 8;

$filteredRows = array_values(array_filter($latestForNav, function (array $r) use ($filter_sem, $filter_status, $search): bool {
    if ($filter_sem > 0 && (int)$r['semester'] !== $filter_sem) {
        return false;
    }
    if ($filter_status !== '' && strtoupper((string)$r['result_status']) !== $filter_status) {
        return false;
    }
    if ($search !== '') {
        $hay = strtolower($r['course_title'] . ' ' . $r['course_code']);
        if (!str_contains($hay, strtolower($search))) {
            return false;
        }
    }
    return true;
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Results - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
.sem-tabs { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:18px; }
.sem-tab {
    padding:7px 14px; border-radius:20px; font-size:12px; font-weight:600;
    border:1px solid #d1d5db; color:#475569; background:#fff;
    text-decoration:none; transition:all 0.15s; display:inline-block;
}
.sem-tab:hover { border-color:#ff8c00; color:#ff8c00; }
.sem-tab.active { background:#1e293b; color:#fff !important; border-color:#1e293b; }
.sem-tab.no-data { opacity:0.45; }
.marks-bar-wrap { display:flex; align-items:center; gap:8px; }
.marks-bar { width:52px; height:6px; border-radius:3px; background:#e5e7eb; overflow:hidden; flex-shrink:0; }
.marks-bar-fill { height:100%; border-radius:3px; }
.badge-o       { background:#ede9fe; color:#5b21b6; }
.badge-a       { background:#d1fae5; color:#065f46; }
.badge-b       { background:#dbeafe; color:#1e40af; }
.badge-c       { background:#fef3c7; color:#92400e; }
.badge-f       { background:#fee2e2; color:#991b1b; }
@media print { .no-print { display:none !important; } }
</style>
</head>
<body>
<div class="main">

<div class="page-title">
    <span>My Results</span>
    <a href="marksheet.php" class="btn btn-print no-print">&#128424; Print Marksheet</a>
</div>

<div class="sem-tabs no-print">
    <a href="results.php" class="sem-tab <?= $filter_sem === 0 ? 'active' : '' ?>">All</a>
    <?php for ($sem = 1; $sem <= $max_sem; $sem++):
        $has_data  = in_array($sem, $completed_sems, true);
        $is_active = ($filter_sem === $sem);
    ?>
        <a href="results.php?semester=<?= $sem ?>"
           class="sem-tab <?= $is_active ? 'active' : '' ?> <?= !$has_data ? 'no-data' : '' ?>">
            Sem <?= $sem ?>
        </a>
    <?php endfor; ?>
</div>

<div class="card no-print" style="padding:16px; margin-bottom:20px;">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        <?php if ($filter_sem > 0): ?>
        <input type="hidden" name="semester" value="<?= $filter_sem ?>">
        <?php endif; ?>
        <input type="text" name="search" placeholder="Search subject or code..."
               value="<?= e($search) ?>" style="flex:1;min-width:180px;">
        <select name="status" style="width:auto;min-width:150px;">
            <option value="">All Status</option>
            <option value="PASS" <?= $filter_status === 'PASS' ? 'selected' : '' ?>>Pass Only</option>
            <option value="FAIL" <?= $filter_status === 'FAIL' ? 'selected' : '' ?>>Fail Only</option>
            <option value="WITHHELD" <?= $filter_status === 'WITHHELD' ? 'selected' : '' ?>>Withheld</option>
            <option value="INCOMPLETE" <?= $filter_status === 'INCOMPLETE' ? 'selected' : '' ?>>Incomplete</option>
        </select>
        <button type="submit" class="btn btn-orange">Search</button>
        <a href="results.php" class="btn btn-dark">Reset</a>
    </form>
</div>

<div class="card">
<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>#</th><th>Subject</th><th>Code</th><th>Sem</th><th>Credits</th>
            <th>Marks / 100</th><th>Grade</th><th>Status</th><th>Attempt</th>
            <th>Backlog</th><th>Faculty</th><th>Exam</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; foreach ($filteredRows as $r):
        $pct       = (float)$r['marks'];
        $bar_color = $pct >= 75 ? '#10b981' : ($pct >= 50 ? '#f59e0b' : '#ef4444');
        $backlog_val   = strtolower(trim((string)($r['backlog_status'] ?? '')));
        $backlog_class = ($backlog_val === 'cleared') ? 'cleared' : (($backlog_val === 'active') ? 'active' : 'none');
        $backlog_label = strtoupper((string)($r['backlog_status'] ?? 'NONE'));
        $faculty = trim((string)($r['faculty_name'] ?? ''));
        if ($faculty === '') $faculty = '-';
        $statusClass = ($r['result_status'] === 'PASS') ? 'pass' : 'fail';
        $gradeClass  = strtolower((string)$r['grade']);
        if (!in_array($gradeClass, ['o','a','b','c','f'], true)) $gradeClass = 'none';
    ?>
    <tr>
        <td><?= $i++ ?></td>
        <td><b><?= e($r['course_title']) ?></b></td>
        <td style="color:#64748b;font-size:12px;"><?= e($r['course_code']) ?></td>
        <td>Sem <?= (int)$r['semester'] ?></td>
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
        <td><span class="badge badge-<?= $statusClass ?>"><?= e($r['result_status']) ?></span></td>
        <td style="text-align:center;"><?= (int)$r['attempt_no'] ?></td>
        <td><span class="badge badge-<?= $backlog_class ?>"><?= e($backlog_label) ?></span></td>
        <td style="font-size:12px;color:#475569;"><?= e($faculty) ?></td>
        <td style="font-size:12px;"><?= e($r['exam_month_year'] ?? '') ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($filteredRows)): ?>
    <tr>
        <td colspan="12" style="text-align:center;color:#64748b;padding:36px;">No results found matching your filter.</td>
    </tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</div>

</div>
</body>
</html>
