<?php
/**
 * Teacher/Admin Authorization Guard
 * Must be required at the top of every teacher portal endpoint BEFORE any mutation or output.
 */
$root = $root ?? '../';
$authTeacher = require_role($conn, ['teacher', 'admin'], $root . 'teacher/login.php');
$teacherUserId    = (int)$authTeacher['id'];
$teacherUserEmail = (string)$authTeacher['email'];
$teacherDisplayName = trim((string)($authTeacher['name'] ?? ''));
if ($teacherDisplayName === '') {
    $teacherDisplayName = $teacherUserEmail;
}
