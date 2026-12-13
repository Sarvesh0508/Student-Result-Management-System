-- ScoreHive Student Result Management System - Database Schema
-- Compatible with MySQL 8.0+, MariaDB 10.4+, and TiDB Cloud Serverless

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `user_sessions`;
DROP TABLE IF EXISTS `result_audit_log`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `semester_result`;
DROP TABLE IF EXISTS `malpractice`;
DROP TABLE IF EXISTS `result`;
DROP TABLE IF EXISTS `enrollment`;
DROP TABLE IF EXISTS `course`;
DROP TABLE IF EXISTS `faculty`;
DROP TABLE IF EXISTS `student`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'student',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `security_question` varchar(150) DEFAULT NULL,
  `answer` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student` (
  `student_id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `department` varchar(30) NOT NULL,
  `year` int DEFAULT 1,
  `email` varchar(100) NOT NULL,
  `mobile_number` varchar(15) NOT NULL,
  `batch` int DEFAULT NULL,
  `register_number` varchar(30) NOT NULL,
  `is_detained` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `uq_student_email` (`email`),
  UNIQUE KEY `uq_student_register_number` (`register_number`),
  KEY `idx_student_dept_batch` (`department`, `batch`),
  KEY `idx_student_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `faculty` (
  `faculty_id` int NOT NULL AUTO_INCREMENT,
  `faculty_name` varchar(100) NOT NULL,
  `department` varchar(30) NOT NULL,
  `email` varchar(100) NOT NULL,
  `mobile_number` varchar(15) DEFAULT NULL,
  PRIMARY KEY (`faculty_id`),
  UNIQUE KEY `uq_faculty_email` (`email`),
  KEY `idx_faculty_dept` (`department`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `course` (
  `course_id` int NOT NULL AUTO_INCREMENT,
  `course_title` varchar(120) NOT NULL,
  `department` varchar(30) DEFAULT 'CSE',
  `year` int DEFAULT 1,
  `course_code` varchar(20) NOT NULL,
  `credit` int NOT NULL DEFAULT 3,
  `category` varchar(30) NOT NULL DEFAULT 'Core',
  `semester` int NOT NULL,
  PRIMARY KEY (`course_id`),
  UNIQUE KEY `uq_course_code` (`course_code`),
  KEY `idx_course_semester` (`semester`)
) ENGINE=InnoDB AUTO_INCREMENT=114 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment` (
  `enroll_id` int NOT NULL AUTO_INCREMENT,
  `student_id` int NOT NULL,
  `course_id` int NOT NULL,
  `faculty_id` int DEFAULT NULL,
  `enroll_status` varchar(20) NOT NULL DEFAULT 'ENROLLED',
  PRIMARY KEY (`enroll_id`),
  UNIQUE KEY `uq_enrollment_student_course` (`student_id`, `course_id`),
  KEY `idx_enrollment_student` (`student_id`),
  KEY `idx_enrollment_course` (`course_id`),
  KEY `idx_enrollment_faculty` (`faculty_id`),
  CONSTRAINT `fk_enrollment_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_enrollment_course` FOREIGN KEY (`course_id`) REFERENCES `course` (`course_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_enrollment_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `result` (
  `result_id` int NOT NULL AUTO_INCREMENT,
  `student_id` int NOT NULL,
  `course_id` int NOT NULL,
  `marks` decimal(5,2) NOT NULL,
  `grade` varchar(5) NOT NULL,
  `attempt_no` int NOT NULL DEFAULT 1,
  `result_status` varchar(20) NOT NULL,
  `backlog_status` varchar(20) NOT NULL DEFAULT 'NONE',
  `exam_month_year` varchar(30) NOT NULL,
  `faculty_id` int DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`result_id`),
  UNIQUE KEY `uq_result_student_course_attempt` (`student_id`, `course_id`, `attempt_no`),
  KEY `idx_result_student` (`student_id`),
  KEY `idx_result_course` (`course_id`),
  KEY `idx_result_faculty` (`faculty_id`),
  KEY `idx_result_status_backlog` (`result_status`, `backlog_status`),
  CONSTRAINT `fk_result_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_result_course` FOREIGN KEY (`course_id`) REFERENCES `course` (`course_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_result_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `check_marks` CHECK ((`marks` >= 0 AND `marks` <= 100))
) ENGINE=InnoDB AUTO_INCREMENT=52 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `semester_result` (
  `sem_result_id` int NOT NULL AUTO_INCREMENT,
  `student_id` int NOT NULL,
  `semester` int NOT NULL,
  `sgpa` decimal(4,2) NOT NULL DEFAULT 0.00,
  `cgpa` decimal(4,2) NOT NULL DEFAULT 0.00,
  `backlog_count` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`sem_result_id`),
  UNIQUE KEY `uq_semester_result_student_sem` (`student_id`, `semester`),
  KEY `idx_semester_result_student` (`student_id`),
  CONSTRAINT `fk_semester_result_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `malpractice` (
  `malpractice_id` int NOT NULL AUTO_INCREMENT,
  `student_id` int NOT NULL,
  `course_id` int NOT NULL,
  `semester` int NOT NULL,
  `malpractice_type` varchar(80) NOT NULL,
  `action_taken` varchar(80) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`malpractice_id`),
  KEY `idx_malpractice_student` (`student_id`),
  KEY `idx_malpractice_course` (`course_id`),
  CONSTRAINT `fk_malpractice_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_malpractice_course` FOREIGN KEY (`course_id`) REFERENCES `course` (`course_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_resets` (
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

CREATE TABLE `result_audit_log` (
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

CREATE TABLE `user_sessions` (
  `session_id` varchar(128) NOT NULL,
  `data` mediumtext NOT NULL,
  `last_activity` int UNSIGNED NOT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Data: Courses
INSERT INTO `course` (`course_id`, `course_title`, `department`, `year`, `course_code`, `credit`, `category`, `semester`) VALUES
(101, 'Database Management System', 'CSE', 1, 'DBMS101', 4, 'Core', 3),
(102, 'Data Structures', 'CSE', 1, 'DS102', 4, 'Core', 3),
(103, 'Operating Systems', 'CSE', 1, 'OS103', 4, 'Core', 4),
(104, 'Computer Networks', 'CSE', 1, 'CN104', 3, 'Core', 4),
(105, 'Software Engineering', 'CSE', 1, 'SE105', 3, 'Core', 5),
(106, 'Internet Of Things', 'CSE', 1, 'IOT121', 3, 'Core', 3),
(107, 'Engineering Mathematics I', 'CSE', 1, 'MA101', 4, 'Theory', 1),
(108, 'Engineering Physics', 'CSE', 1, 'PH101', 4, 'Theory', 1),
(109, 'Problem Solving & C', 'CSE', 1, 'CS101', 4, 'Theory', 1),
(110, 'Engineering Mathematics II', 'CSE', 1, 'MA201', 4, 'Theory', 2);

-- Seed Data: Faculty
INSERT INTO `faculty` (`faculty_id`, `faculty_name`, `department`, `email`, `mobile_number`) VALUES
(1, 'Dr. Kumar', 'CSE', 'kumar@college.edu', '9876500001'),
(2, 'Dr. Mehta', 'CSE', 'mehta@college.edu', '9876500002'),
(3, 'Dr. Rao', 'CSE', 'rao@college.edu', '9876500003'),
(4, 'Dr. Sharma', 'CSE', 'sharma@college.edu', '9876500004'),
(5, 'Dr.Suresh E', 'CSE', 'esuresh@gmail.com', '9876500005');

-- Seed Data: Students
INSERT INTO `student` (`student_id`, `name`, `department`, `year`, `email`, `mobile_number`, `batch`, `register_number`, `is_detained`) VALUES
(1, 'Rahul Sharma', 'CSE', 1, 'rahul@gmail.com', '9876543210', 2024, 'RA2411003012161', 0),
(2, 'Anita Verma', 'CSE', 1, 'anita@gmail.com', '9876543211', 2024, 'RA2411003012162', 0),
(3, 'Rohit Kumar', 'CSE', 1, 'rohit@gmail.com', '9876543212', 2024, 'RA2411003012163', 0),
(4, 'Priya Singh', 'CSE', 1, 'priya@gmail.com', '9876543213', 2024, 'RA2411003012164', 0),
(5, 'Arjun Patel', 'CSE', 1, 'arjun@gmail.com', '9876543214', 2024, 'RA2411003012165', 0),
(6, 'Kiran Reddy', 'CSE', 1, 'kiran@gmail.com', '9876543220', 2024, 'RA2411003012166', 0),
(7, 'Nithin Reddy', 'CSE', 1, 'nithin@gmail.com', '9876543216', 2024, 'RA2411003012167', 0);

-- Seed Data: Users (bcrypt hashed passwords & security answers)
-- Demo student password: 1234 | security answer: tom
-- Demo teacher password: admin
INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `security_question`, `answer`) VALUES
(1, 'Demo Student', 'student@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(3, 'Rahul Sharma', 'rahul@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(4, 'Anita Verma', 'anita@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(5, 'Rohit Kumar', 'rohit@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(6, 'Priya Singh', 'priya@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(7, 'Arjun Patel', 'arjun@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(8, 'Kiran Reddy', 'kiran@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(10, 'Nithin Reddy', 'nithin@gmail.com', '$2y$10$MFFArTpwo0RYfVeYCfsjm.8CfqQ2hFINonLlnHZjZeQPUdCjsabx2', 'student', 'Your pet name?', '$2y$10$vXLNPeuMFBwKk5x7ubVjtOE29sz1ArONF4lhGSSYASTsuXbrfJgsO'),
(14, 'Academic Admin', 'teacher@gmail.com', '$2y$10$209U7P0cs06Zsow88JA5ouo/JBgMQzFIRqqLUVmxnz3nlW2dD.t/G', 'teacher', NULL, NULL);

-- Seed Data: Enrollments
INSERT INTO `enrollment` (`enroll_id`, `student_id`, `course_id`, `faculty_id`, `enroll_status`) VALUES
(1, 1, 101, 1, 'ENROLLED'),
(3, 3, 102, 2, 'ENROLLED'),
(4, 4, 103, 3, 'ENROLLED'),
(5, 5, 104, 4, 'ENROLLED'),
(7, 6, 101, 1, 'ENROLLED'),
(8, 2, 101, 3, 'ENROLLED'),
(10, 1, 102, 4, 'ENROLLED'),
(17, 1, 107, 1, 'ENROLLED'),
(18, 1, 108, 2, 'ENROLLED'),
(19, 1, 109, 5, 'ENROLLED');

-- Seed Data: Malpractice
INSERT INTO `malpractice` (`malpractice_id`, `student_id`, `course_id`, `semester`, `malpractice_type`, `action_taken`) VALUES
(1, 2, 101, 3, 'Copying in Exam', 'Warning Issued'),
(2, 5, 104, 3, 'Mobile Phone Usage', 'Result Withheld'),
(3, 2, 102, 3, 'Copying in Exam', 'Warning Issued'),
(4, 3, 103, 3, 'Mobile Phone Usage', 'Result Withheld');

-- Seed Data: Results
INSERT INTO `result` (`result_id`, `student_id`, `course_id`, `marks`, `grade`, `attempt_no`, `result_status`, `backlog_status`, `exam_month_year`, `faculty_id`) VALUES
(2, 2, 101, 70.00, 'B', 1, 'PASS', 'NONE', 'Nov 2025', 3),
(3, 3, 102, 90.00, 'O', 1, 'PASS', 'NONE', 'Nov 2025', NULL),
(4, 4, 103, 55.00, 'C', 1, 'PASS', 'NONE', 'May 2026', NULL),
(5, 5, 104, 30.00, 'F', 1, 'FAIL', 'ACTIVE', 'May 2026', NULL),
(10, 1, 101, 85.00, 'A', 1, 'PASS', 'NONE', 'Nov 2025', 3),
(31, 6, 101, 92.50, 'O', 1, 'PASS', 'NONE', 'Nov 2025', NULL),
(32, 2, 102, 40.00, 'F', 1, 'FAIL', 'CLEARED', 'Nov 2025', 1),
(33, 2, 102, 65.00, 'B', 2, 'PASS', 'NONE', 'Nov 2025', 1),
(35, 1, 102, 85.00, 'A', 1, 'PASS', 'NONE', 'Nov 2025', 4),
(42, 2, 107, 78.00, 'A', 1, 'PASS', 'NONE', 'Nov 2024', 1);

-- Seed Data: Semester Results
INSERT INTO `semester_result` (`sem_result_id`, `student_id`, `semester`, `sgpa`, `cgpa`, `backlog_count`) VALUES
(1, 1, 3, 9.00, 9.00, 0),
(2, 2, 3, 8.00, 8.33, 0),
(3, 3, 3, 10.00, 10.00, 0),
(6, 5, 4, 0.00, 0.00, 1),
(7, 6, 3, 10.00, 10.00, 0),
(8, 4, 4, 7.00, 7.00, 0),
(10, 2, 1, 9.00, 9.00, 0);

SET FOREIGN_KEY_CHECKS = 1;
