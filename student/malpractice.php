<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$stmt = $conn->prepare("
    SELECT m.*, c.course_title, c.course_code
    FROM malpractice m
    JOIN course c ON m.course_id = c.course_id
    WHERE m.student_id = ?
    ORDER BY m.malpractice_id DESC
");
$stmt->bind_param('i', $sid);
$stmt->execute();
$rows = $stmt->get_result();
$cases = [];
while ($r = $rows->fetch_assoc()) {
    $cases[] = $r;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Malpractice - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
</head>
<body>
<div class="main">
<div class="page-title">&#128683; Malpractice Cases</div>

<?php if (empty($cases)): ?>
<div class="card">
    <div class="alert alert-success" style="margin-bottom:0;">
        &#9989; You have no malpractice cases recorded against your name.
    </div>
</div>
<?php else: ?>
<div class="alert alert-danger">
    &#9888; The following malpractice case(s) are recorded against your name.
    Contact your department for clarification.
</div>

<div class="card">
<div class="table-wrap">
<table>
    <thead>
        <tr>
            <th>#</th><th>Subject</th><th>Semester</th>
            <th>Type</th><th>Action Taken</th>
        </tr>
    </thead>
    <tbody>
    <?php $i = 1; foreach ($cases as $r): ?>
    <tr style="background:#fff5f5;">
        <td><?= $i++ ?></td>
        <td>
            <b><?= e($r['course_title']) ?></b><br>
            <small style="color:#64748b;"><?= e($r['course_code']) ?></small>
        </td>
        <td>Semester <?= (int)$r['semester'] ?></td>
        <td><span class="badge badge-fail"><?= e($r['malpractice_type']) ?></span></td>
        <td style="color:#92400e;font-weight:bold;"><?= e($r['action_taken']) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>
<?php endif; ?>

</div>
</body>
</html>
