# Integrated Clinic & Pharmacy Management System

PHP + MySQL (XAMPP), Bangladesh context. See **DATABASE_SETUP.md** to install in 5 steps.

## Status
| Module | Status |
|---|---|
| Authentication, sessions, CSRF, login rate limit | Done |
| Staff management, audit logs | Done |
| Patients (+ change history) | Done |
| Doctor profiles | Done |
| **Doctor schedules** (weekly sessions, breaks, leave, special hours, date limits) | **Done (Phase 2)** |
| Appointments, queue, prescriptions, pharmacy, inventory, billing, reports | Not started (`modules/<name>/` are placeholders) |

## Roles
admin (everything), receptionist (patients, view doctors + schedules), doctor (own schedule, doctor list), pharmacist (reserved for the pharmacy module).

## Folder structure
```
config/        app.php (auto BASE_URL, Asia/Dhaka time), database.php, database.example.php
includes/      session, auth_check (require_role), audit (log_audit), schedule_helpers
database/      clinic_pharmacy_management.sql  (import this)
modules/auth, admin, patients, doctors, doctors/schedules
assets/        css, js, images
```

## Schedule module (modules/doctors/schedules/)
| File | Purpose |
|---|---|
| index.php | List/filter weekly sessions (admin, receptionist; doctor = own only) |
| create.php, store.php | Add a session (admin) |
| edit.php, update.php | Change a session (admin) |
| toggle_status.php | Activate / deactivate (admin) |
| delete.php | Delete after confirmation (admin) |
| exceptions.php, exception_store.php, exception_delete.php | Leave, special hours, date-specific limits |

Rules: day 1=Monday..7=Sunday. Several non-overlapping active sessions per day are allowed. Breaks must be inside the session. Special hours REPLACE the weekly hours of that date. Leave blocks the whole date. A date limit overrides the normal limit for that date. Session limit cannot exceed the doctor's daily limit.

For the future Appointment module use `includes/schedule_helpers.php`:
`doctor_get_availability($conn, $doctorId, 'YYYY-MM-DD')` and `doctor_is_available($conn, $doctorId, $date, 'HH:MM', $durationMinutes)`.
These check the schedule only; counting booked appointments against the limit is the appointment module's job.

## Security pattern (every state-changing page)
`require_role` -> POST -> CSRF -> validate -> prepared statement -> transaction -> `log_audit`


new update coming
