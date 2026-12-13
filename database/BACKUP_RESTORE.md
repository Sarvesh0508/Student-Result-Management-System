# ScoreHive Database Backup, Restore & Migration Guide

## 1. Fresh Installation
1. Configure `.env` (copy `.env.example` to `.env`) or export `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and `DB_SSL` in your shell.
2. Run the CLI installer:
   ```bash
   php database/install.php
   ```
   Or import `database/schema.sql` directly via `mysql` CLI / phpMyAdmin / TiDB SQL Editor.

## 2. Non-Destructive Upgrade (Existing Databases)
If you already have student, course, or result data from an earlier version of ScoreHive:
```bash
php database/migrate.php
```
This script safely:
- Widens `users.password` and `users.answer` columns to `VARCHAR(255)`
- Adds `faculty.mobile_number` and `users.name`
- Adds unique constraints (`student.register_number`, `student.email`, `course.course_code`, `enrollment(student_id, course_id)`, `result(student_id, course_id, attempt_no)`)
- Creates `password_resets`, `result_audit_log`, and `user_sessions` tables
- Hashes any existing plaintext passwords & security answers in-place using `password_hash(..., PASSWORD_DEFAULT)` without resetting passwords
- Recalculates `semester_result` SGPA, CGPA, and backlog counts for all students

## 3. Backup Procedures

### Logical Backup (mysqldump)
For local MySQL or cloud MySQL (including TiDB Cloud with TLS):
```bash
mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p \
  --ssl-mode=VERIFY_CA --single-transaction --routines --triggers \
  "$DB_NAME" > "backup_$(date +%Y%m%d_%H%M%S).sql"
```
> Note: On TiDB Cloud Serverless, remove `--routines --triggers` if not supported and use `--set-gtid-purged=OFF --column-statistics=0`.

### Important Security Rules for Backups
- **Never commit `.sql` backups containing real student/faculty personal data to Git.**
- Store backups encrypted or in private cloud storage with restricted IAM access.

## 4. Restore Procedures
```bash
mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p --ssl-mode=VERIFY_CA "$DB_NAME" < backup_file.sql
```
After restoring an older dump, run:
```bash
php database/migrate.php
```
to ensure all security hashes, constraints, and calculated `semester_result` summaries are up to date.
