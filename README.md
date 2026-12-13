# ScoreHive | Student Result Management System

ScoreHive is a PHP 8.x & MySQL Academic Result Management Portal with distinct **Student** and **Teacher/Admin** portals for managing enrollments, entering marks, tracking backlogs, computing credit-weighted SGPA/CGPA, generating printable marksheets, and visualizing academic analytics.

---

## Key Features

### Student Portal (`/student/`)
- **Dashboard:** Real-time SGPA, CGPA, pass rate, class rank, backlog alerts, and marks split chart.
- **Results & Semester Explorer:** Filterable subject results and semester-wise credit/grade breakdown.
- **Arrears / Backlogs:** Active backlog alerts and cleared backlog progression history.
- **Printable Marksheet:** Official print-ready marksheet for any semester or all semesters.
- **Performance Analytics & Class Rank:** Subject-wise bar chart, grade distribution, SGPA/CGPA trend, and competition-ranked leaderboard.
- **Account Security:** Password updates (`password_hash`) and security recovery question management.

### Teacher / Admin Portal (`/teacher/`)
- **Dashboard & Analytics:** Latest-attempt pass/fail overview, grade distribution, department-wise analytics, and class topper summary.
- **Student, Course & Faculty Management:** Atomic student + account creation, duplicate email/register-number protection, enrollment tracking, and course/faculty assignments.
- **Bulk Marks Entry & Re-exams:** Supports both first-time enrollments and arrear retake entries (`attempt_no > 1`) inside ACID transactions.
- **Result Modification & Audit Trail:** Revaluation/score edits with automatic backlog synchronization, SGPA/CGPA recalculation, and persistent `result_audit_log`.
- **Malpractice Registry:** Record and manage academic integrity cases.

---

## Security & Architecture Highlights

- **Password Hashing:** `password_hash(..., PASSWORD_DEFAULT)` and `password_verify()`, with safe in-place migration for legacy accounts.
- **SQL Injection Prevention:** MySQLi prepared statements (`prepare()` / `bind_param()`) across queries and calculations.
- **Role-Based Access Control:** Server-side `require_role()` checks executed before any mutation or output, backed by DB verification, session ID regeneration, `HttpOnly`/`SameSite`/`Secure` cookies, and idle session timeout.
- **CSRF & XSS Protection:** Per-session CSRF tokens on all state-changing `POST` forms (including delete/unenroll actions), `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` output escaping, and HTTP security headers (`CSP`, `X-Frame-Options`, `X-Content-Type-Options`).
- **Password Recovery:** Single-use, 15-minute expiring SHA-256 reset tokens (`password_resets`), zero account enumeration, hashed security answers, and configurable mail delivery (`MAIL_DRIVER=none|mail|webhook`).
- **Stateless Container Sessions:** MySQL-backed `ScoreHiveSessionHandler` (`user_sessions` table) so logins persist across Vercel container restarts/scaling.

---

## Local Setup

1. **Configure Environment**
   ```bash
   cp .env.example .env
   ```
   Edit `.env` with your local MySQL credentials (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`).

2. **Install Database**
   ```bash
   php database/install.php
   ```
   Or import `database/schema.sql` using MySQL / phpMyAdmin.
   For existing databases, run the non-destructive migration script:
   ```bash
   php database/migrate.php
   ```

3. **Run Locally**
   ```bash
   php -S localhost:8000
   ```
   Open `http://localhost:8000/`.

   Default seeded demo credentials (change in production):
   - **Teacher:** `teacher@gmail.com` / `admin`
   - **Student:** `rahul@gmail.com` / `1234` (security answer: `tom`)

---

## Vercel Deployment (Free Container Architecture)

ScoreHive uses Vercel's supported **Docker Container** runtime with **FrankenPHP** (`dunglas/frankenphp:1-php8.3-alpine`), defined in `Dockerfile`, `Caddyfile`, and `vercel.json`.

### Vercel Hosting & Free-Tier Notes
- **Vercel Hobby Plan:** Container deployments run on Vercel Fluid Compute with Active CPU metering (4 CPU-hours, 360 GB-hours provisioned memory, and 100 GB Fast Data Transfer/month on Hobby; deployments hard-pause if monthly limits are exceeded rather than incurring surprise charges).
- **Read-only Container Filesystem:** Only `/tmp` is writable at runtime; `XDG_DATA_HOME`/`XDG_CONFIG_HOME` point to `/tmp`, `persist_config off` is set in `Caddyfile`, and PHP sessions are persisted in MySQL (`user_sessions`).

### Free External MySQL Database: TiDB Cloud Starter
Vercel containers are stateless and cannot connect to a local XAMPP MySQL server. **TiDB Cloud Starter** provides a permanent free tier (up to 5 GiB row storage + 5 GiB columnar storage + 50 million Request Units/month per instance, up to 400 concurrent connections, 340s AWS idle timeout, no credit card required, MySQL 8.0 wire protocol, TLS/SSL enabled). When monthly free RUs or storage are exhausted, new connections are rejected until reset rather than charging overage fees when spend limit is `$0`.

1. Create a free cluster at [TiDB Cloud](https://tidbcloud.com/).
2. In the TiDB Cloud SQL Editor (or via MySQL client with TLS), create database `student_result_db` and import `database/schema.sql`.
3. Note your TiDB connection details: `DB_HOST`, `DB_PORT` (`4000`), `DB_USER`, `DB_PASSWORD`, `DB_NAME`, and set `DB_SSL=true`.

### Vercel Environment Variables
In your Vercel Project Settings -> **Environment Variables**, configure:
- `APP_ENV=production`
- `APP_URL=https://your-project.vercel.app`
- `DB_HOST=...`
- `DB_PORT=4000`
- `DB_NAME=student_result_db`
- `DB_USER=...`
- `DB_PASSWORD=...`
- `DB_SSL=true`
- `SESSION_DRIVER=database`
- `SESSION_TIMEOUT=1800`
- `MAIL_DRIVER=none` (or `webhook` with `MAIL_WEBHOOK_URL` & `MAIL_WEBHOOK_SECRET` for outbound password reset emails)

### Password Reset Email Limitation
When `MAIL_DRIVER=none` (default free setup without an SMTP/email relay), outbound reset emails are not sent. Users with a configured security question can still reset via the **Security Question** tab on `forgot_password.php`, or you can connect a free-tier email relay webhook (`MAIL_DRIVER=webhook`).

---

## Running Automated Tests

```bash
php tests/SyntaxAndAuditCheck.php
php tests/CalculationEngineTest.php
php tests/SecurityUnitTest.php
# With MySQL running and .env configured:
php tests/IntegrationTest.php
```
