-- Non-destructive Migration 001: Security, Integrity, Audit Trail & Session Storage
-- Run `php database/migrate.php` for idempotent execution (recommended) or apply carefully on an existing DB.

-- 1. Widen users columns for password_hash() and hashed security answers
ALTER TABLE `users`
  MODIFY COLUMN `email` varchar(100) NOT NULL,
  MODIFY COLUMN `password` varchar(255) NOT NULL,
  MODIFY COLUMN `role` varchar(20) NOT NULL DEFAULT 'student',
  MODIFY COLUMN `security_question` varchar(150) DEFAULT NULL,
  MODIFY COLUMN `answer` varchar(255) DEFAULT NULL;

-- Add display name & timestamps to users if upgrading from legacy schema
-- (Handled idempotently by database/migrate.php; raw SQL below for MySQL 8+ / TiDB)
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `name` varchar(100) DEFAULT NULL AFTER `id`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `is_active` tinyint(1) NOT NULL DEFAULT 1 AFTER `role`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- 2. Add missing faculty.mobile_number column
ALTER TABLE `faculty` ADD COLUMN IF NOT EXISTS `mobile_number` varchar(15) DEFAULT NULL;

-- 3. Strengthen column sizes & defaults
ALTER TABLE `student`
  MODIFY COLUMN `name` varchar(100) NOT NULL,
  MODIFY COLUMN `email` varchar(100) NOT NULL,
  MODIFY COLUMN `register_number` varchar(30) NOT NULL;

ALTER TABLE `course`
  MODIFY COLUMN `course_title` varchar(120) NOT NULL,
  MODIFY COLUMN `course_code` varchar(20) NOT NULL;

-- 4. Unique constraints & referential integrity
ALTER TABLE `users` ADD UNIQUE INDEX `uq_users_email` (`email`);
ALTER TABLE `student` ADD UNIQUE INDEX `uq_student_email` (`email`);
ALTER TABLE `student` ADD UNIQUE INDEX `uq_student_register_number` (`register_number`);
ALTER TABLE `faculty` ADD UNIQUE INDEX `uq_faculty_email` (`email`);
ALTER TABLE `course` ADD UNIQUE INDEX `uq_course_code` (`course_code`);
ALTER TABLE `enrollment` ADD UNIQUE INDEX `uq_enrollment_student_course` (`student_id`, `course_id`);
ALTER TABLE `result` ADD UNIQUE INDEX `uq_result_student_course_attempt` (`student_id`, `course_id`, `attempt_no`);
ALTER TABLE `semester_result` ADD UNIQUE INDEX `uq_semester_result_student_sem` (`student_id`, `semester`);

ALTER TABLE `enrollment`
  ADD CONSTRAINT `fk_enrollment_course` FOREIGN KEY (`course_id`) REFERENCES `course` (`course_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

-- 5. New supporting tables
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_sessions` (
  `session_id` varchar(128) NOT NULL,
  `data` mediumtext NOT NULL,
  `last_activity` int UNSIGNED NOT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
