<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$stmt = $conn->prepare("SELECT * FROM student WHERE student_id = ? LIMIT 1");
$stmt->bind_param('i', $sid);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

$all_available_sems = [];
foreach ($latestForNav as $lr) {
    $s = (int)$lr['semester'];
    if ($s > 0 && !in_array($s, $all_available_sems, true)) {
        $all_available_sems[] = $s;
    }
}
sort($all_available_sems);

$selected_sem = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
$semesters = $selected_sem > 0 ? [$selected_sem] : $all_available_sems;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Marksheet - <?= e($sname) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
@media print {
    .no-print, .topbar, .sidebar { display:none !important; }
    .main {
        margin:0 !important;
        padding:0 !important;
        width: 100% !important;
        position: static !important;
    }
    .marksheet {
        box-shadow:none !important;
        border:none !important;
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    body { background: white !important; }
}
.marksheet {
    background:white; max-width:820px; margin:0 auto;
    padding:30px; border-radius:14px;
    box-shadow:0 2px 10px rgba(0,0,0,0.08);
    border: 1px solid var(--border-color);
}
.ms-header {
    text-align:center; border-bottom:2px solid #0f2027;
    padding-bottom:15px; margin-bottom:20px;
}
.ms-logo { font-size:24px; font-weight:800; }
.ms-sub  { font-size:13px; color:#64748b; margin-top:4px; }
.ms-title{ font-size:18px; font-weight:800; margin-top:10px; color:#0f2027; letter-spacing:2px; }
.ms-info {
    display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));
    gap:15px; margin-bottom:20px;
    background:#f8fafc; padding:18px; border-radius:8px; border:1px solid #e2e8f0;
}
.ms-info-row { font-size:13px; }
.ms-info-label { color:#64748b; font-size:12px; }
.sem-block { margin-bottom:22px; }
.sem-heading {
    background:#0f2027; color:white;
    padding:8px 15px; border-radius:6px 6px 0 0;
    font-size:14px; font-weight:700;
}
.sem-table { width:100%; border-collapse:collapse; min-width:520px; }
.sem-table th {
    background:#1e293b; color:#ffffff; padding:8px 10px;
    font-size:12px; text-align:left; border:1px solid #cbd5e1;
}
.sem-table td { padding:8px 10px; font-size:13px; border:1px solid #cbd5e1; }
.sem-table tr:nth-child(even) td { background:#f8fafc; }
.sem-footer {
    background:#f8fafc; padding:10px 15px;
    display:flex; flex-wrap:wrap; gap:18px; font-size:13px;
    border:1px solid #cbd5e1; border-top:none;
    border-radius:0 0 6px 6px;
}
.ms-footer {
    text-align:center; margin-top:28px;
    padding-top:15px; border-top:1px solid #cbd5e1;
    font-size:12px; color:#64748b;
}
</style>
</head>
<body>
<div class="main">

<div class="no-print" style="margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; background:white; padding:15px; border-radius:12px; box-shadow:var(--shadow-sm); border:1px solid var(--border-color);">
    <form method="GET" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <label style="font-size:13px; font-weight:700; color:#475569; margin:0;">Select Semester:</label>
        <select name="semester" onchange="this.form.submit()" style="width:auto; min-width:160px; padding:8px 12px;">
            <option value="0">All Semesters</option>
            <?php foreach ($all_available_sems as $s): ?>
                <option value="<?= (int)$s ?>" <?= $selected_sem === $s ? 'selected' : '' ?>>Semester <?= (int)$s ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div style="display:flex; gap:10px;">
        <button type="button" onclick="window.print()" class="btn btn-print">&#128424; Print Marksheet</button>
        <a href="results.php" class="btn btn-dark">&larr; Back</a>
    </div>
</div>

<div class="marksheet" id="marksheet">

    <div class="ms-header">
        <div class="ms-logo">
            <span style="color:#0f2027;">Score</span><span style="color:#ff8c00;">Hive</span>
        </div>
        <div class="ms-sub">Student Result Management System</div>
        <div class="ms-title">OFFICIAL MARK SHEET</div>
    </div>

    <div class="ms-info">
        <div class="ms-info-row">
            <div class="ms-info-label">Student Name</div>
            <b><?= e($student['name']) ?></b>
        </div>
        <div class="ms-info-row">
            <div class="ms-info-label">Register Number</div>
            <b><?= e($student['register_number'] ?? $sid) ?></b>
        </div>
        <div class="ms-info-row">
            <div class="ms-info-label">Department</div>
            <b><?= e($student['department']) ?></b>
        </div>
        <div class="ms-info-row">
            <div class="ms-info-label">Email</div>
            <b><?= e($student['email']) ?></b>
        </div>
        <div class="ms-info-row">
            <div class="ms-info-label">Mobile</div>
            <b><?= e($student['mobile_number']) ?></b>
        </div>
        <div class="ms-info-row">
            <div class="ms-info-label">Date Printed</div>
            <b><?= date('d-m-Y') ?></b>
        </div>
    </div>

    <?php if (empty($semesters)): ?>
    <div style="text-align:center; padding:32px; color:#64748b;">
        No published results available to generate a marksheet.
    </div>
    <?php else: ?>
    <?php foreach ($semesters as $sem):
        $all = get_student_latest_results($conn, $sid, (int)$sem);
        if (empty($all)) continue;

        $semStmt = $conn->prepare("SELECT sgpa, cgpa, backlog_count FROM semester_result WHERE student_id = ? AND semester = ? LIMIT 1");
        $semStmt->bind_param('ii', $sid, $sem);
        $semStmt->execute();
        $sem_info = $semStmt->get_result()->fetch_assoc();
        $semStmt->close();

        $total_marks = 0.0; $count = 0; $pass_c = 0; $fail_c = 0;
        foreach ($all as $r) {
            $total_marks += (float)$r['marks'];
            $count++;
            if ($r['result_status'] === 'PASS') $pass_c++; else $fail_c++;
        }
    ?>
    <div class="sem-block">
        <div class="sem-heading">Semester <?= (int)$sem ?></div>
        <div style="overflow-x:auto;">
        <table class="sem-table">
            <thead>
                <tr>
                    <th>#</th><th>Subject Code</th><th>Subject Title</th>
                    <th>Credits</th><th>Marks</th><th>Grade</th>
                    <th>Status</th><th>Attempt</th>
                </tr>
            </thead>
            <tbody>
            <?php $i = 1; foreach ($all as $r): ?>
            <tr>
                <td><?= $i++ ?></td>
                <td><?= e($r['course_code']) ?></td>
                <td><?= e($r['course_title']) ?></td>
                <td style="text-align:center;"><?= (int)$r['credit'] ?></td>
                <td style="text-align:center;font-weight:bold;"><?= number_format((float)$r['marks'], 2) ?></td>
                <td style="text-align:center;">
                    <b style="color:<?= $r['result_status'] === 'PASS' ? '#166534' : '#991b1b' ?>;">
                        <?= e($r['grade']) ?>
                    </b>
                </td>
                <td style="text-align:center;">
                    <b style="color:<?= $r['result_status'] === 'PASS' ? '#166534' : '#991b1b' ?>;">
                        <?= e($r['result_status']) ?>
                    </b>
                </td>
                <td style="text-align:center;"><?= (int)$r['attempt_no'] ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <div class="sem-footer">
            <span>Total Subjects: <b><?= $count ?></b></span>
            <span style="color:#16a34a;">Passed: <b><?= $pass_c ?></b></span>
            <span style="color:#dc2626;">Failed: <b><?= $fail_c ?></b></span>
            <span>Avg: <b><?= $count > 0 ? round($total_marks / $count, 1) : 0 ?></b></span>
            <?php if ($sem_info): ?>
            <span>SGPA: <b style="color:#ff8c00;"><?= number_format((float)$sem_info['sgpa'], 2) ?></b></span>
            <span>CGPA: <b style="color:#2563eb;"><?= number_format((float)$sem_info['cgpa'], 2) ?></b></span>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <div class="ms-footer">
        This is a computer-generated marksheet from ScoreHive Result Management System.<br>
        Printed on: <?= date('d M Y, h:i A') ?>
    </div>

</div>
</div>
</body>
</html>
