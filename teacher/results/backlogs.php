<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

$rows = $conn->query("
    SELECT s.name, s.department,
           c.course_title, c.course_code, c.semester,
           r.marks, r.attempt_no, r.result_status, r.exam_month_year, r.result_id
    FROM result r
    INNER JOIN (
        SELECT student_id, course_id, MAX(attempt_no) AS max_attempt
        FROM result
        GROUP BY student_id, course_id
    ) la ON r.student_id = la.student_id AND r.course_id = la.course_id AND r.attempt_no = la.max_attempt
    JOIN student s ON r.student_id = s.student_id
    JOIN course c ON r.course_id = c.course_id
    WHERE r.result_status != 'PASS'
    ORDER BY s.name, c.semester
");
$total = $rows->num_rows;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Backlogs - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">
    <span>Active Backlogs</span>
    <a href="enter.php" class="btn btn-primary">+ Enter Re-exam Marks</a>
</div>

<div class="alert alert-<?= $total > 0 ? 'warn' : 'success' ?>">
    &#9888; <b><?= $total ?></b> active backlog(s) found across latest student attempts.
</div>

<div class="table-box">
<table>
    <thead>
        <tr>
            <th>#</th><th>Student</th><th>Department</th>
            <th>Course</th><th>Sem</th><th>Marks</th><th>Status</th><th>Attempt</th><th>Exam</th><th>Action</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; while ($r = $rows->fetch_assoc()): ?>
    <tr>
        <td><?= $i++ ?></td>
        <td><b><?= e($r['name']) ?></b></td>
        <td><?= e($r['department']) ?></td>
        <td>
            <?= e($r['course_title']) ?><br>
            <small style="color:#64748b;"><?= e($r['course_code']) ?></small>
        </td>
        <td>Sem <?= (int)$r['semester'] ?></td>
        <td style="color:#dc2626;font-weight:bold;"><?= number_format((float)$r['marks'], 2) ?></td>
        <td><span class="badge badge-fail"><?= e($r['result_status']) ?></span></td>
        <td><?= (int)$r['attempt_no'] ?></td>
        <td><?= e($r['exam_month_year']) ?></td>
        <td>
            <a href="edit.php?id=<?= (int)$r['result_id'] ?>" class="btn btn-warning" style="padding:5px 10px;font-size:12px;">Edit</a>
        </td>
    </tr>
    <?php endwhile; ?>
    <?php if ($i === 1): ?>
    <tr><td colspan="10" class="empty-state">No active backlogs!</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

</div>
</body>
</html>
