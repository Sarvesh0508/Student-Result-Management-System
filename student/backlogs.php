<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$active_rows = array_values(array_filter($latestForNav, fn($r) => strtoupper((string)$r['result_status']) !== 'PASS'));
$active_count = count($active_rows);

// Cleared backlogs: courses where latest attempt passed after at least one earlier failed attempt
$clearedStmt = $conn->prepare("
    SELECT
        p.result_id, p.student_id, p.course_id,
        c.course_title, c.course_code, c.semester, c.credit, c.category,
        f.marks             AS marks,
        f.grade             AS grade,
        f.attempt_no        AS attempt_no,
        f.exam_month_year   AS exam_month_year,
        p.marks             AS cleared_marks,
        p.attempt_no        AS cleared_attempt,
        p.exam_month_year   AS cleared_exam
    FROM result p
    JOIN course c ON p.course_id = c.course_id
    JOIN result f
        ON f.student_id = p.student_id
       AND f.course_id = p.course_id
       AND f.attempt_no < p.attempt_no
       AND f.result_status != 'PASS'
    WHERE p.student_id = ?
      AND p.result_status = 'PASS'
      AND p.attempt_no = (
          SELECT MAX(r2.attempt_no) FROM result r2
          WHERE r2.student_id = p.student_id AND r2.course_id = p.course_id
      )
    ORDER BY c.semester, f.attempt_no
");
$clearedStmt->bind_param('i', $sid);
$clearedStmt->execute();
$clearedRes = $clearedStmt->get_result();
$cleared_rows = [];
while ($r = $clearedRes->fetch_assoc()) {
    $cleared_rows[] = $r;
}
$clearedStmt->close();
$cleared_count = count($cleared_rows);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Arrears / Backlogs - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
.modal-overlay {
    display:none; position:fixed; top:0; left:0;
    width:100%; height:100%; background:rgba(0,0,0,0.5);
    z-index:9999; justify-content:center; align-items:center; padding:16px;
}
.modal-overlay.active { display:flex; }
.modal-box {
    background:white; border-radius:16px; padding:28px;
    max-width:500px; width:100%; box-shadow:0 8px 30px rgba(0,0,0,0.2);
    position:relative;
}
.modal-close {
    position:absolute; top:12px; right:16px;
    font-size:20px; cursor:pointer; color:#64748b; background:none; border:none;
}
.modal-title { font-size:18px; font-weight:800; margin-bottom:16px; padding-bottom:10px; border-bottom:2px solid #f1f5f9; }
.detail-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:16px; }
.detail-item label { font-size:11px; color:#64748b; display:block; text-transform:uppercase; margin:0 0 3px; }
.detail-item span { font-size:14px; font-weight:700; color:#1e293b; }
.subject-link { color:#dc2626; font-weight:700; cursor:pointer; text-decoration:underline dotted; }
.subject-link-cleared { color:#15803d; font-weight:700; cursor:pointer; text-decoration:underline dotted; }
.marks-journey { display:flex; align-items:center; gap:8px; font-size:13px; }
.marks-journey .fail-m { color:#dc2626; font-weight:700; font-size:15px; }
.marks-journey .pass-m { color:#16a34a; font-weight:700; font-size:15px; }
</style>
</head>
<body>
<div class="main">
<div class="page-title">&#9888; Arrears / Backlogs</div>

<div class="stat-grid stat-grid-2">
    <div class="stat-card">
        <div class="stat-icon red">&#9888;</div>
        <div>
            <div class="stat-val" style="color:#dc2626;"><?= $active_count ?></div>
            <div class="stat-lbl">Active Backlogs</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">&#9989;</div>
        <div>
            <div class="stat-val" style="color:#16a34a;"><?= $cleared_count ?></div>
            <div class="stat-lbl">Cleared Backlogs</div>
        </div>
    </div>
</div>

<div class="card">
    <h3>&#128308; Active Backlogs (<?= $active_count ?>)</h3>
    <?php if ($active_count === 0): ?>
    <div class="alert alert-success">&#9989; Great! You have no active backlogs.</div>
    <?php else: ?>
    <div class="alert alert-danger">
        &#9888; You must clear these subjects. Register for re-exam at the earliest.
    </div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>#</th><th>Subject</th><th>Code</th>
                <th>Semester</th><th>Marks Scored</th>
                <th>Grade</th><th>Attempt</th><th>Exam</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($active_rows as $i => $r): ?>
        <tr style="background:#fff5f5;">
            <td><?= $i + 1 ?></td>
            <td>
                <span class="subject-link" onclick="showDetail('active', <?= (int)$i ?>)">
                    <?= e($r['course_title']) ?>
                </span>
            </td>
            <td style="color:#64748b;font-size:12px;"><?= e($r['course_code']) ?></td>
            <td>Semester <?= (int)$r['semester'] ?></td>
            <td>
                <span style="color:#dc2626;font-weight:700;font-size:16px;"><?= e($r['marks']) ?></span>
                <span style="color:#64748b;font-size:12px;"> / 100</span>
            </td>
            <td><span class="badge badge-fail"><?= e($r['grade']) ?></span></td>
            <td style="text-align:center;"><?= (int)$r['attempt_no'] ?></td>
            <td style="font-size:12px;"><?= e($r['exam_month_year'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($cleared_count > 0): ?>
<div class="card">
    <h3>&#9989; Cleared Backlogs (<?= $cleared_count ?>)</h3>
    <div class="alert alert-success" style="font-size:13px;">
        &#9989; These backlogs have been cleared by passing in a later attempt.
    </div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>#</th><th>Subject</th><th>Semester</th>
                <th>Fail Marks</th><th>Cleared By</th><th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($cleared_rows as $i => $r): ?>
        <tr>
            <td><?= $i + 1 ?></td>
            <td>
                <span class="subject-link-cleared" onclick="showDetail('cleared', <?= (int)$i ?>)">
                    <?= e($r['course_title']) ?>
                </span>
            </td>
            <td>Semester <?= (int)$r['semester'] ?></td>
            <td>
                <div class="marks-journey">
                    <span class="fail-m"><?= e($r['marks']) ?></span>
                    <small style="color:#64748b;">(Attempt <?= (int)$r['attempt_no'] ?>)</small>
                </div>
            </td>
            <td>
                <div class="marks-journey">
                    <span style="color:#64748b;">&rarr;</span>
                    <span class="pass-m"><?= e($r['cleared_marks']) ?></span>
                    <small style="color:#64748b;">
                        (Attempt <?= (int)$r['cleared_attempt'] ?><?= $r['cleared_exam'] ? ', ' . e($r['cleared_exam']) : '' ?>)
                    </small>
                </div>
            </td>
            <td><span class="badge badge-cleared">CLEARED</span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

</div>

<div class="modal-overlay" id="detailModal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeModal()" aria-label="Close">&times;</button>
        <div class="modal-title" id="modalTitle">Subject Details</div>
        <div class="detail-grid" id="modalBody"></div>
        <div id="modalStatus"></div>
    </div>
</div>

<script>
const activeData  = <?= json_encode($active_rows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const clearedData = <?= json_encode($cleared_rows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function addDetailItem(container, labelText, valueText, color, fullWidth) {
    const item = document.createElement('div');
    item.className = 'detail-item';
    if (fullWidth) item.style.gridColumn = '1 / -1';
    const lbl = document.createElement('label');
    lbl.textContent = labelText;
    const span = document.createElement('span');
    span.textContent = valueText;
    if (color) span.style.color = color;
    item.appendChild(lbl);
    item.appendChild(span);
    container.appendChild(item);
}

function showDetail(type, index) {
    const r = (type === 'active') ? activeData[index] : clearedData[index];
    if (!r) return;
    const isActive = (type === 'active');

    document.getElementById('modalTitle').textContent = r.course_title;
    const body = document.getElementById('modalBody');
    body.innerHTML = '';

    addDetailItem(body, 'Subject Code', String(r.course_code || ''));
    addDetailItem(body, 'Semester', 'Semester ' + String(r.semester || ''));
    addDetailItem(body, 'Credits', String(r.credit || ''));
    addDetailItem(body, 'Category', String(r.category || ''));
    addDetailItem(body, 'Marks Scored (Failed Attempt)', String(r.marks || '0') + ' / 100', '#dc2626');
    addDetailItem(body, 'Grade', String(r.grade || 'F'), '#dc2626');
    addDetailItem(body, 'Attempt No', String(r.attempt_no || '1'));
    addDetailItem(body, 'Exam Month/Year', String(r.exam_month_year || '-'));

    if (!isActive && r.cleared_marks !== null) {
        const suffix = r.cleared_exam ? ' (' + r.cleared_exam + ')' : '';
        addDetailItem(body, 'Cleared By (Passing Attempt)', r.cleared_marks + ' marks - Attempt #' + r.cleared_attempt + suffix, '#16a34a', true);
    }

    const statusWrap = document.getElementById('modalStatus');
    statusWrap.innerHTML = '';
    const box = document.createElement('div');
    box.style.marginTop = '10px';
    box.style.paddingTop = '10px';
    box.style.borderTop = '1px solid #e2e8f0';
    const badge = document.createElement('span');
    badge.className = 'badge ' + (isActive ? 'badge-active' : 'badge-cleared');
    badge.textContent = isActive ? 'ACTIVE BACKLOG' : 'CLEARED';
    box.appendChild(badge);
    statusWrap.appendChild(box);

    document.getElementById('detailModal').classList.add('active');
}

function closeModal() {
    document.getElementById('detailModal').classList.remove('active');
}
document.getElementById('detailModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
</script>
</body>
</html>
