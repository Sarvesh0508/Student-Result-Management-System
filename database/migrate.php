<?php
/**
 * Non-destructive Database & Password Migration Runner (CLI only)
 *
 * Usage:
 *   php database/migrate.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/includes/connect.php';
require_once dirname(__DIR__) . '/includes/calculations.php';

$dbName = $db_name;

function columnExists(mysqli $conn, string $db, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $stmt->bind_param('sss', $db, $table, $column);
    $stmt->execute();
    $c = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $c > 0;
}

function indexExists(mysqli $conn, string $db, string $table, string $indexName): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?"
    );
    $stmt->bind_param('sss', $db, $table, $indexName);
    $stmt->execute();
    $c = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $c > 0;
}

function fkExists(mysqli $conn, string $db, string $table, string $fkName): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
    );
    $stmt->bind_param('sss', $db, $table, $fkName);
    $stmt->execute();
    $c = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $c > 0;
}

echo "Starting ScoreHive non-destructive migration...\n";

// 1. Widen users columns safely
$conn->query("ALTER TABLE `users` MODIFY COLUMN `email` varchar(100) NOT NULL, MODIFY COLUMN `password` varchar(255) NOT NULL, MODIFY COLUMN `role` varchar(20) NOT NULL DEFAULT 'student', MODIFY COLUMN `security_question` varchar(150) DEFAULT NULL, MODIFY COLUMN `answer` varchar(255) DEFAULT NULL");
if (!columnExists($conn, $dbName, 'users', 'name')) {
    $conn->query("ALTER TABLE `users` ADD COLUMN `name` varchar(100) DEFAULT NULL AFTER `id`");
}
if (!columnExists($conn, $dbName, 'users', 'created_at')) {
    $conn->query("ALTER TABLE `users` ADD COLUMN `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP");
}
if (!columnExists($conn, $dbName, 'users', 'updated_at')) {
    $conn->query("ALTER TABLE `users` ADD COLUMN `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
}

// 2. Ensure faculty.mobile_number exists
if (!columnExists($conn, $dbName, 'faculty', 'mobile_number')) {
    $conn->query("ALTER TABLE `faculty` ADD COLUMN `mobile_number` varchar(15) DEFAULT NULL");
    echo "Added faculty.mobile_number column.\n";
}

// 3. Unique indexes (checked before creation)
$uniqueChecks = [
    ['users', 'uq_users_email', 'ALTER TABLE `users` ADD UNIQUE INDEX `uq_users_email` (`email`)'],
    ['student', 'uq_student_email', 'ALTER TABLE `student` ADD UNIQUE INDEX `uq_student_email` (`email`)'],
    ['student', 'uq_student_register_number', 'ALTER TABLE `student` ADD UNIQUE INDEX `uq_student_register_number` (`register_number`)'],
    ['faculty', 'uq_faculty_email', 'ALTER TABLE `faculty` ADD UNIQUE INDEX `uq_faculty_email` (`email`)'],
    ['course', 'uq_course_code', 'ALTER TABLE `course` ADD UNIQUE INDEX `uq_course_code` (`course_code`)'],
    ['enrollment', 'uq_enrollment_student_course', 'ALTER TABLE `enrollment` ADD UNIQUE INDEX `uq_enrollment_student_course` (`student_id`, `course_id`)'],
    ['result', 'uq_result_student_course_attempt', 'ALTER TABLE `result` ADD UNIQUE INDEX `uq_result_student_course_attempt` (`student_id`, `course_id`, `attempt_no`)'],
    ['semester_result', 'uq_semester_result_student_sem', 'ALTER TABLE `semester_result` ADD UNIQUE INDEX `uq_semester_result_student_sem` (`student_id`, `semester`)'],
];

foreach ($uniqueChecks as [$table, $idx, $sql]) {
    if (!indexExists($conn, $dbName, $table, $idx)) {
        $conn->query($sql);
        echo "Added unique index $idx on $table.\n";
    }
}

// 4. Missing FK on enrollment.course_id
if (!fkExists($conn, $dbName, 'enrollment', 'fk_enrollment_course')) {
    $conn->query("ALTER TABLE `enrollment` ADD CONSTRAINT `fk_enrollment_course` FOREIGN KEY (`course_id`) REFERENCES `course` (`course_id`) ON DELETE RESTRICT ON UPDATE CASCADE");
    echo "Added foreign key fk_enrollment_course.\n";
}

// 5. Supporting tables
$conn->query("
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  KEY `idx_password_resets_user` (`user_id`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$conn->query("
CREATE TABLE IF NOT EXISTS `result_audit_log` (
  `audit_id` int NOT NULL AUTO_INCREMENT,
  `result_id` int DEFAULT NULL,
  `student_id` int NOT NULL,
  `course_id` int NOT NULL,
  `changed_by_user_id` int DEFAULT NULL,
  `changed_by_email` varchar(100) NOT NULL,
  `action_type` varchar(20) NOT NULL,
  `old_marks` decimal(5,2) DEFAULT NULL,
  `new_marks` decimal(5,2) DEFAULT NULL,
  `old_status` varchar(20) DEFAULT NULL,
  `new_status` varchar(20) DEFAULT NULL,
  `old_grade` varchar(5) DEFAULT NULL,
  `new_grade` varchar(5) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `changed_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_student_time` (`student_id`, `changed_at`),
  KEY `idx_audit_result` (`result_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$conn->query("
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `session_id` varchar(128) NOT NULL,
  `data` mediumtext NOT NULL,
  `last_activity` int UNSIGNED NOT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// 6. Safely hash any remaining plaintext passwords and security answers in-place
$usersRes = $conn->query("SELECT id, password, answer FROM users");
$migratedPasswords = 0;
$migratedAnswers = 0;

while ($u = $usersRes->fetch_assoc()) {
    $uid = (int)$u['id'];
    $pw  = (string)$u['password'];
    $ans = $u['answer'];

    if ($pw !== '' && !is_hashed_password($pw)) {
        $hashedPw = hash_password_secure($pw);
        $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $upd->bind_param('si', $hashedPw, $uid);
        $upd->execute();
        $upd->close();
        $migratedPasswords++;
    }

    if ($ans !== null && trim((string)$ans) !== '' && !is_hashed_password((string)$ans)) {
        $hashedAns = hash_security_answer((string)$ans);
        $upd = $conn->prepare("UPDATE users SET answer = ? WHERE id = ?");
        $upd->bind_param('si', $hashedAns, $uid);
        $upd->execute();
        $upd->close();
        $migratedAnswers++;
    }
}

echo "Password migration complete: $migratedPasswords password(s) and $migratedAnswers security answer(s) hashed.\n";

// 7. Recalculate semester_result for all students to guarantee consistency
$stRes = $conn->query("SELECT student_id FROM student");
$recalcCount = 0;
while ($st = $stRes->fetch_assoc()) {
    recalculate_all_semesters($conn, (int)$st['student_id']);
    $recalcCount++;
}
echo "Recalculated semester summaries for $recalcCount student(s).\n";
echo "Migration finished successfully.\n";
