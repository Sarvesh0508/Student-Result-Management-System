<?php
require_once __DIR__ . '/../../includes/connect.php';
$root = '../../';
require_once __DIR__ . '/../../includes/teacher_auth.php';

$msgType = '';
$msgText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!require_csrf_post()) {
        $msgType = 'danger';
        $msgText = 'Invalid security token. Please try again.';
    } elseif (isset($_POST['enroll_student'])) {
        $student_id = (int)($_POST['student_id'] ?? 0);
        $course_id  = (int)($_POST['course_id'] ?? 0);
        $faculty_id = (int)($_POST['faculty_id'] ?? 0);
        $status     = 'ENROLLED';

        if ($student_id <= 0 || $course_id <= 0 || $faculty_id <= 0) {
            $msgType = 'danger';
            $msgText = 'Please select a valid student, course, and faculty.';
        } else {
            $conn->begin_transaction();
            try {
                $chk = $conn->prepare("SELECT enroll_id FROM enrollment WHERE student_id = ? AND course_id = ? FOR UPDATE");
                $chk->bind_param('ii', $student_id, $course_id);
                $chk->execute();
                $exists = $chk->get_result()->num_rows > 0;
                $chk->close();

                if ($exists) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'Student is already enrolled in this course!';
                } else {
                    $ins = $conn->prepare("INSERT INTO enrollment (student_id, course_id, faculty_id, enroll_status) VALUES (?, ?, ?, ?)");
                    $ins->bind_param('iiis', $student_id, $course_id, $faculty_id, $status);
                    $ins->execute();
                    $ins->close();
                    $conn->commit();
                    $msgType = 'success';
                    $msgText = 'Student enrolled successfully!';
                }
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Enrollment insert failed: ' . $e->getMessage());
                $msgType = 'danger';
                $msgText = 'Could not complete enrollment.';
            }
        }
    } elseif (isset($_POST['delete_enroll_id'])) {
        $del_id = (int)$_POST['delete_enroll_id'];
        $conn->begin_transaction();
        try {
            $eStmt = $conn->prepare("SELECT student_id, course_id FROM enrollment WHERE enroll_id = ? FOR UPDATE");
            $eStmt->bind_param('i', $del_id);
            $eStmt->execute();
            $eInfo = $eStmt->get_result()->fetch_assoc();
            $eStmt->close();

            if ($eInfo) {
                $sid = (int)$eInfo['student_id'];
                $cid = (int)$eInfo['course_id'];
                $rStmt = $conn->prepare("SELECT result_id FROM result WHERE student_id = ? AND course_id = ? LIMIT 1");
                $rStmt->bind_param('ii', $sid, $cid);
                $rStmt->execute();
                $hasRes = $rStmt->get_result()->num_rows > 0;
                $rStmt->close();

                if ($hasRes) {
                    $conn->rollback();
                    $msgType = 'danger';
                    $msgText = 'Cannot remove enrollment! Marks have already been recorded for this course.';
                } else {
                    $dStmt = $conn->prepare("DELETE FROM enrollment WHERE enroll_id = ?");
                    $dStmt->bind_param('i', $del_id);
                    $dStmt->execute();
                    $dStmt->close();
                    $conn->commit();
                    safe_redirect('enrollment.php?deleted=1');
                }
            } else {
                $conn->rollback();
            }
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Enrollment delete failed: ' . $e->getMessage());
            $msgType = 'danger';
            $msgText = 'Error removing enrollment.';
        }
    }
}

if (isset($_GET['deleted'])) {
    $msgType = 'success';
    $msgText = 'Enrollment removed successfully!';
}

$students_dd = $conn->query("
    SELECT s.student_id, s.name
    FROM student s
    WHERE (SELECT COUNT(*) FROM course) > (SELECT COUNT(*) FROM enrollment e WHERE e.student_id = s.student_id)
    ORDER BY s.name
");
$faculty_dd = $conn->query("SELECT faculty_id, faculty_name FROM faculty ORDER BY faculty_name");

$all_students = $conn->query("
    SELECT s.student_id, s.name, s.department, s.email, COUNT(e.enroll_id) AS enrolled_count
    FROM student s
    LEFT JOIN enrollment e ON s.student_id = e.student_id
    GROUP BY s.student_id, s.name, s.department, s.email
    ORDER BY s.name
");

$enrollments = $conn->query("
    SELECT e.enroll_id, s.name AS student_name, c.course_title,
           c.course_code, COALESCE(f.faculty_name, '-') AS faculty_name, e.enroll_status
    FROM enrollment e
    JOIN student s ON e.student_id = s.student_id
    JOIN course c ON e.course_id = c.course_id
    LEFT JOIN faculty f ON e.faculty_id = f.faculty_id
    ORDER BY e.enroll_id DESC
");

$total_course_count = (int)$conn->query("SELECT COUNT(*) FROM course")->fetch_row()[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enrollment Management - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../assets/css/layout.css?v=2.0">
<style>
.card { background:white; border-radius:16px; box-shadow:var(--shadow-md); border:1px solid var(--border-color); overflow:hidden; margin-bottom:24px; }
.card-header { padding:16px 20px; border-bottom:1px solid #f1f5f9; }
.card-header h3 { margin:0; font-size:16px; color:#1e293b; font-weight:800; }
.form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:15px; padding:20px; }
.form-group label { margin-top:0; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="main">

<div class="page-title">Enrollment Management</div>

<?php if ($msgText !== ''): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'danger' ?>">
    <?= e($msgText) ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>&#10133; New Enrollment</h3></div>
    <form method="POST" id="enrollForm">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label for="student_select">Select Student</label>
                <select name="student_id" id="student_select" required>
                    <option value="">-- Choose Student --</option>
                    <?php while ($s = $students_dd->fetch_assoc()): ?>
                    <option value="<?= (int)$s['student_id'] ?>"><?= e($s['name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="course_select">Select Course</label>
                <select name="course_id" id="course_select" required disabled>
                    <option value="">-- Select Student First --</option>
                </select>
            </div>
            <div class="form-group">
                <label for="faculty_id">Assign Faculty</label>
                <select id="faculty_id" name="faculty_id" required>
                    <option value="">-- Select Faculty --</option>
                    <?php while ($f = $faculty_dd->fetch_assoc()): ?>
                    <option value="<?= (int)$f['faculty_id'] ?>"><?= e($f['faculty_name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
        </div>
        <div style="padding:0 20px 20px;">
            <button type="submit" name="enroll_student" class="btn btn-primary">&#10003; Complete Enrollment</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header"><h3>&#128101; Student Enrollment Progress</h3></div>
    <div class="table-box" style="margin-bottom:0;border:none;box-shadow:none;border-radius:0;">
    <table>
        <thead>
            <tr><th>Student</th><th>Department</th><th>Courses</th><th>Progress</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php while ($s = $all_students->fetch_assoc()):
            $pct = ($total_course_count > 0) ? min(100, ($s['enrolled_count'] / $total_course_count) * 100) : 0;
        ?>
        <tr>
            <td>
                <div style="font-weight:700;"><?= e($s['name']) ?></div>
                <div style="font-size:11px;color:#64748b;"><?= e($s['email']) ?></div>
            </td>
            <td><?= e($s['department']) ?></td>
            <td><b><?= (int)$s['enrolled_count'] ?></b> / <?= $total_course_count ?></td>
            <td style="width:180px;">
                <div style="background:#f1f5f9;border-radius:10px;height:8px;overflow:hidden;">
                    <div style="background:#3b82f6;width:<?= $pct ?>%;height:100%;"></div>
                </div>
            </td>
            <td>
                <?php if ($total_course_count > 0 && $s['enrolled_count'] >= $total_course_count): ?>
                    <span class="badge badge-pass">FULLY ENROLLED</span>
                <?php else: ?>
                    <span class="badge badge-none"><?= max(0, $total_course_count - (int)$s['enrolled_count']) ?> Left</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>&#128203; Enrollment History</h3></div>
    <div class="table-box" style="margin-bottom:0;border:none;box-shadow:none;border-radius:0;">
    <table>
        <thead>
            <tr><th>#</th><th>Student</th><th>Course</th><th>Faculty</th><th style="text-align:right;">Action</th></tr>
        </thead>
        <tbody>
        <?php $i = 1; while ($eRow = $enrollments->fetch_assoc()): ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><b><?= e($eRow['student_name']) ?></b></td>
            <td>
                <div style="font-weight:600;"><?= e($eRow['course_title']) ?></div>
                <div style="font-size:11px;color:#64748b;"><?= e($eRow['course_code']) ?></div>
            </td>
            <td><?= e($eRow['faculty_name']) ?></td>
            <td style="text-align:right;">
                <form method="POST" class="inline-form" onsubmit="return confirm('Delete this enrollment?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="delete_enroll_id" value="<?= (int)$eRow['enroll_id'] ?>">
                    <button type="submit" class="btn btn-danger" style="padding:5px 12px;font-size:12px;">Remove</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>

</div>

<script>
document.getElementById('student_select').addEventListener('change', function() {
    const studentId = this.value;
    const courseSelect = document.getElementById('course_select');
    courseSelect.innerHTML = '<option value="">-- Loading Courses... --</option>';
    courseSelect.disabled = true;

    if (!studentId) {
        courseSelect.innerHTML = '<option value="">-- Select Student First --</option>';
        return;
    }

    fetch('get_available_courses.php?student_id=' + encodeURIComponent(studentId))
        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(data => {
            courseSelect.innerHTML = '<option value="">-- Select Course --</option>';
            if (Array.isArray(data) && data.length > 0) {
                data.forEach(course => {
                    const opt = document.createElement('option');
                    opt.value = course.course_id;
                    opt.textContent = course.course_title + ' (' + course.course_code + ')';
                    courseSelect.appendChild(opt);
                });
                courseSelect.disabled = false;
            } else {
                courseSelect.innerHTML = '<option value="">-- All Courses Enrolled --</option>';
            }
        })
        .catch(() => {
            courseSelect.innerHTML = '<option value="">-- Error Loading Courses --</option>';
        });
});
</script>
</body>
</html>
