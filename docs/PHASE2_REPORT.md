# Phase 2 Report

## Created files
database/clinic_pharmacy_management.sql, DATABASE_SETUP.md, README.md (rewritten), docs/PHASE2_REPORT.md,
config/database.example.php, includes/schedule_helpers.php, modules/auth/change_password.php,
modules/doctors/schedules/{create,store,edit,update,toggle_status,delete,exceptions,exception_store,exception_delete,_schedule_form}.php,
assets/images/.gitkeep

## Modified files
- config/app.php: BASE_URL auto-detected from folder; time zone Asia/Dhaka
- modules/doctors/schedules/index.php: all-doctors view, filters, break/limit columns, actions, flash messages
- modules/admin/audit_logs/index.php: action filter list extended (doctor, patient update, schedule, password actions)
- modules/admin/dashboard.php: links (patients, doctors, schedules, change password)
- index.php: role-based quick links
Phase 1 files (doctors/index.php, dashboard links) unchanged except as listed.

## Removed from package
test_db.php (dev connection test), modules/admin/audit_logs/index_backup.php (older copy of the live viewer; diff checked).

## Database (10 tables)
users <- created_by (self) | login_attempts (username+ip unique) | audit_logs.user_id -> users |
patients.created_by/updated_by -> users | patient_change_history -> patients, users |
doctors.user_id (unique) -> users | doctor_schedules.doctor_id -> doctors |
doctor_schedule_breaks.schedule_id -> doctor_schedules (cascade) |
doctor_schedule_exceptions.doctor_id -> doctors | doctor_daily_limits (doctor_id, limit_date unique) -> doctors

Schema was derived from every SQL statement in the PHP code (SELECT/INSERT/UPDATE/DELETE reviewed). One mismatch found by testing and fixed: doctors.professional_bio must allow NULL (doctors/update.php stores empty bio as NULL).

## Tests (executed, 139 checks, 139 passed; MariaDB 10.11, PHP 8.3, real HTTP login sessions, clean DB imported from the delivered SQL file)
Import + idempotent re-import; login/rate limit/deactivated user; staff, doctor, patient modules against the new schema;
schedule create/edit/toggle/delete; overlap, duplicate, bad time, break, limit, doctor-existence validation;
leave / special hours / date limits and their conflicts; availability engine (break, leave, special hours, duration, limits);
roles (receptionist, doctor own-only, pharmacist blocked, unauthenticated), CSRF on every POST handler, GET on POST-only handlers (405),
SQL-injection-style params, XSS escaping, audit rows (user + IP), change password.

## Not tested / limitations
- Not run on XAMPP itself (Windows); run on Linux PHP 8.3 + MariaDB 10.11. XAMPP needs PHP 8.0+ (str_starts_with used by existing code).
- Browser rendering/responsiveness not visually checked (HTML/CSS unchanged style; pages are simple tables/forms).
- True concurrent requests not tested (row locking via SELECT ... FOR UPDATE is implemented).
- No appointments table yet: schedule delete is a hard delete with confirmation; when appointments exist, add a check/foreign key and prefer deactivation.
- Default admin password is documented and not forced to change at first login (a Change Password page is provided).
- Importing over an old database with different tables is not supported (see DATABASE_SETUP.md).
- Existing modules (staff/patients/doctor profiles) were only exercised through the happy paths needed to build test data.
