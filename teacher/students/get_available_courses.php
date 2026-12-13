<?php
require_once __DIR__ . '/../../includes/connect.php';
require_role($conn, ['teacher', 'admin'], '../../teacher/login.php', true);

header('Content-Type: application/json; charset=UTF-8');

$student_id = (int)($_GET['student_id'] ?? 0);
if ($student_id <= 0) {
    echo json_encode([]);
    exit();
}

$stmt = $conn->prepare("
    SELECT course_id, course_title, course_code
    FROM course
    WHERE course_id NOT IN (
        SELECT course_id FROM enrollment WHERE student_id = ?
    )
    ORDER BY course_title
");
$stmt->bind_param('i', $student_id);
$stmt->execute();
$res = $stmt->get_result();

$courses = [];
while ($row = $res->fetch_assoc()) {
    $courses[] = $row;
}
$stmt->close();

echo json_encode($courses);
