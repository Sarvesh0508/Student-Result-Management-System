<?php
require_once __DIR__ . '/../includes/connect.php';
$student_root = '../';
require_once __DIR__ . '/nav.php';

$all_ranks      = get_class_rankings($conn);
$total_students = count($all_ranks);
$my_rank        = 0;
$my_row         = null;

foreach ($all_ranks as $ar) {
    if ((int)$ar['student_id'] === $sid) {
        $my_rank = (int)$ar['rank'];
        $my_row  = $ar;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Rank - ScoreHive</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/student_layout.css?v=2.0">
<style>
.rank-card {
    background: linear-gradient(135deg, #1e293b, #0f172a);
    color: white; border-radius: 16px; padding: 30px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
    text-align: center; position: relative; overflow: hidden;
    display: flex; flex-direction: column; justify-content: center;
}
.rank-card::before {
    content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 4px;
    background: linear-gradient(to right, #ff8c00, #facc15);
}
.rank-num {
    font-size: 64px; font-weight: 800; line-height: 1; margin: 10px 0;
    color: #ff8c00;
}
.rank-lbl { font-size: 14px; color: #94a3b8; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; }
.marks-bar-wrap { display: flex; align-items: center; gap: 10px; }
.marks-bar { width: 60px; height: 6px; border-radius: 4px; background: #e2e8f0; overflow: hidden; flex-shrink: 0; }
.marks-bar-fill { height: 100%; border-radius: 4px; }
</style>
</head>
<body>
<div class="main">
<div class="page-title">&#127942; Class Ranking</div>

<div class="responsive-1-2">
    <div class="rank-card">
        <div style="font-size:14px;opacity:0.9;margin-bottom:5px;">Your Class Rank</div>
        <div class="rank-num"><?= $my_rank > 0 ? $my_rank : '-' ?></div>
        <div class="rank-lbl">out of <?= $total_students ?> ranked students</div>
        <?php if ($my_rank === 1): ?>
        <div style="margin-top:14px;font-size:20px;font-weight:800;">&#129351; Topper!</div>
        <?php elseif ($my_rank === 2): ?>
        <div style="margin-top:14px;font-size:20px;font-weight:800;">&#129352; 2nd Place!</div>
        <?php elseif ($my_rank === 3): ?>
        <div style="margin-top:14px;font-size:20px;font-weight:800;">&#129353; 3rd Place!</div>
        <?php elseif ($my_rank > 0 && $total_students > 0 && $my_rank <= max(1, (int)round($total_students * 0.25))): ?>
        <div style="margin-top:14px;font-size:16px;font-weight:700;color:#facc15;">&#11088; Top 25%</div>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0;">
        <h3>&#128202; Your Position</h3>
        <?php if ($my_row): ?>
        <div style="display:flex;gap:24px;flex-wrap:wrap;">
            <div>
                <div style="font-size:28px;font-weight:800;color:#ff8c00;"><?= number_format((float)$my_row['avg_m'], 2) ?></div>
                <div style="font-size:12px;color:#64748b;">Average Marks</div>
            </div>
            <div>
                <div style="font-size:28px;font-weight:800;color:#16a34a;"><?= (int)$my_row['passed'] ?></div>
                <div style="font-size:12px;color:#64748b;">Subjects Passed</div>
            </div>
            <div>
                <div style="font-size:28px;font-weight:800;color:#2563eb;"><?= (int)$my_row['total_r'] ?></div>
                <div style="font-size:12px;color:#64748b;">Total Subjects</div>
            </div>
        </div>
        <?php
        $pct = $total_students > 1
             ? (int)round((($total_students - $my_rank) / ($total_students - 1)) * 100)
             : 100;
        ?>
        <div style="margin-top:24px;">
            <div style="font-size:14px;color:#475569;font-weight:700;margin-bottom:8px;">
                Better than <?= $pct ?>% of ranked students
            </div>
            <div style="background:#e2e8f0;border-radius:6px;height:12px;overflow:hidden;">
                <div style="width:<?= $pct ?>%;background:linear-gradient(to right,#ff8c00,#10b981);height:100%;"></div>
            </div>
        </div>
        <?php else: ?>
        <div style="color:#64748b; padding:20px 0;">
            You are not ranked yet because no exam results have been recorded for your account.
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <h3>&#127942; Class Leaderboard</h3>
    <?php if (empty($all_ranks)): ?>
    <div style="text-align:center; padding:30px; color:#64748b;">No leaderboard data available yet.</div>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Rank</th><th>Name</th><th>Department</th>
                <th>Avg Marks</th><th>Passed / Total</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($all_ranks as $r):
            $is_me = ((int)$r['student_id'] === $sid);
        ?>
        <tr style="<?= $is_me ? 'background:#fff8e1;border-left:3px solid #ff8c00;' : '' ?>">
            <td>
                <b style="font-size:15px;">
                    <?php
                    if     ($r['rank'] === 1) echo '&#129351;';
                    elseif ($r['rank'] === 2) echo '&#129352;';
                    elseif ($r['rank'] === 3) echo '&#129353;';
                    else echo '#' . (int)$r['rank'];
                    ?>
                </b>
            </td>
            <td>
                <b><?= e($r['name']) ?></b>
                <?= $is_me ? ' <span style="background:#ff8c00;color:white;padding:2px 8px;border-radius:10px;font-size:11px;">You</span>' : '' ?>
            </td>
            <td><?= e($r['department']) ?></td>
            <td>
                <div class="marks-bar-wrap">
                    <b style="color:<?= $r['avg_m'] >= 75 ? '#10b981' : ($r['avg_m'] >= 50 ? '#f59e0b' : '#ef4444') ?>;">
                        <?= number_format((float)$r['avg_m'], 2) ?>
                    </b>
                    <div class="marks-bar">
                        <div class="marks-bar-fill" style="width:<?= min((float)$r['avg_m'], 100) ?>%;background:<?= $r['avg_m'] >= 75 ? '#10b981' : ($r['avg_m'] >= 50 ? '#f59e0b' : '#ef4444') ?>;"></div>
                    </div>
                </div>
            </td>
            <td><?= (int)$r['passed'] ?> / <?= (int)$r['total_r'] ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

</div>
</body>
</html>
