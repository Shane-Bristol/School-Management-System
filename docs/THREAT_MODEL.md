# Threat Model: School Management System (Version 1)

Last updated: 2026-11-28

## 1. What we are protecting

| Asset | Why it matters |
|---|---|
| Student records (names, dates of birth, class) | Personal data about minors |
| Attendance records | Official school records; tampering has real consequences |
| Staff accounts and credentials | Gateway to everything else |
| Audit log | Evidence of who changed what; must be trustworthy |
| Application secrets (`.env`: app key, database passwords) | Compromise exposes everything |

## 2. Who uses the system

| Role | Can do |
|---|---|
| **Admin** | Create and disable staff accounts, manage classes and student records, assign teachers, view the audit log |
| **Teacher** | View students and record attendance **only for classes they are assigned to** |
| **Anonymous visitor** | Reach the login page only |

Version 1 has staff accounts only. Students and parents have no logins.

## 3. Trust boundaries

1. Browser to web application (untrusted input crosses here)
2. Web application to MySQL (only through the restricted `sms_app` account)
3. Developer machine to GitHub (SSH key, no secrets in the repo)

## 4. Threats and mitigations

| # | Threat | Mitigation | Status |
|---|---|---|---|
| 1 | Stranger creates an account | Public registration disabled; accounts created by admins only | Done |
| 2 | Password guessing / credential stuffing | Login limited to 5 attempts per minute per email and IP, and 20 per minute per IP across all emails; two-factor and passkeys available | Done (required admin two-factor planned) |
| 3 | Stolen or weak passwords | Passwords hashed by Laravel; teachers set their own through an emailed link; two-factor and passkeys available | Done |
| 4 | Teacher reads or edits another class's students | Policies keyed to `class_teacher`; list queries limited to the teacher's classes; tested per role | Done |
| 5 | Privilege escalation (teacher acts as admin) | Role checked on the server for every admin action; `role` and `is_active` are not mass-assignable; tested | Done |
| 6 | SQL injection | Eloquent and query-builder parameter binding only; no string-built SQL in application code | Done (keep checking in code review) |
| 7 | Cross-site scripting (XSS) | Blade escapes output; a test confirms stored markup is shown as text | Done |
| 8 | Cross-site request forgery | Laravel CSRF protection on all forms | Framework default; keep enabled |
| 9 | Silent tampering with attendance or student records | Every create, update, withdraw, and correction writes an audit entry | Done |
| 10 | Audit log altered after the fact | Application only inserts; database triggers reject UPDATE and DELETE; the app's database account cannot drop them | Done |
| 11 | Secrets leaked in the repository | `.env`, `vendor/`, `node_modules/` are git-ignored; checked before each commit | Done |
| 12 | Database over-privilege if the app is compromised | App connects as `sms_app` (data access only); migrations use a separate account | Done |
| 13 | Default admin credentials | First admin created by a seeder that reads its password from `.env` (14+ characters); no hard-coded password | Done |
| 14 | Former staff keep access | Disabling ends sessions and signs the user out on their next request; checked on every request | Done |
| 15 | Real student data exposed in development | Development and demos use generated fake data only; the demo seeder refuses to run outside a local environment | Policy and control |
| 16 | Developer account takeover | GitHub SSH key with passphrase; FileVault on the laptop; two-factor on GitHub | In progress |
| 17 | Vulnerable dependencies | `composer audit` and `npm audit` run regularly; advisories fixed by updating | Done (repeat before each release) |
| 18 | Many-account guessing from one IP address | Per-IP login limit (20 per minute) in addition to the per-email limit; tested | Done |
| 19 | Sensitive details copied into the audit log | Dates of birth and attendance notes are never logged, only that they changed | Done |

## 5. Out of scope for version 1

- Student and parent logins (parent portal comes later)
- Denial-of-service protection beyond basic rate limiting
- Backups and disaster recovery (to be designed before any real deployment)

## 6. Before any real deployment

- Threat model reviewed again, including hosting on AWS
- HTTPS enforced; secure cookie settings reviewed; trusted proxy settings configured
- Dependencies checked again with `composer audit` and `npm audit`
- Two-factor required for administrators
- Legal and privacy requirements for student data confirmed with the school and Ministry
- Backups and a restore test in place
