# Database & Installation Guide (XAMPP on Windows)

Database name used everywhere: **clinic_pharmacy_db**

## 1. Put the project in XAMPP
1. Extract `Clinic_Pharmacy_Management_System.zip` into `C:\xampp\htdocs\`
2. You must now have: `C:\xampp\htdocs\Clinic_Pharmacy_Management_System\index.php`
   (The folder can have any name. The web address is detected automatically.)

## 2. Start XAMPP
1. Open **XAMPP Control Panel**.
2. Click **Start** next to **Apache**.
3. Click **Start** next to **MySQL**. Both must turn green.

## 3. Import the database
1. Open http://localhost/phpmyadmin
2. Click the **Import** tab (top menu). Do not select a database first.
3. Click **Choose File** and select
   `C:\xampp\htdocs\Clinic_Pharmacy_Management_System\database\clinic_pharmacy_management.sql`
4. Leave all options as they are. Click **Import** (bottom of the page).
5. You should see a green message. The database `clinic_pharmacy_db` now has 10 tables.

The file never deletes anything. It creates the database and tables only if they do not exist.

### If you already have a clinic_pharmacy_db database
Importing does NOT change tables that already exist, so old tables with a different structure will make the new pages fail.
1. In phpMyAdmin select `clinic_pharmacy_db` -> **Export** -> **Go** (this is your backup).
2. If it only contains test data: select the database -> **Operations** -> **Rename** to `clinic_pharmacy_db_old`
   (or **Drop** it after you have the backup), then do step 3 above.
3. If it contains real data you must keep, ask a developer to migrate it. Do not import over it.

## 4. Database connection
File: `config/database.php`. XAMPP defaults are already set:

| Setting  | Value |
|----------|-------|
| host     | localhost |
| username | root |
| password | *(empty)* |
| database | clinic_pharmacy_db |

Change them only if you set a MySQL password. `config/database.example.php` is a clean copy for reference.

## 5. Open the application
http://localhost/Clinic_Pharmacy_Management_System/

The SQL file creates the tables but does not create a default account. To create
the first administrator, generate a password hash locally with PHP:

```powershell
C:\xampp\php\php.exe -r "echo password_hash('YOUR_PRIVATE_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
```

In phpMyAdmin, select `clinic_pharmacy_db` -> **SQL** and run the following,
replacing `<generated-password-hash>` with the hash from the previous command:

```sql
INSERT INTO users (username, email, password_hash, role, status)
VALUES ('admin', 'admin@clinic.local', '<generated-password-hash>', 'admin', 'active');
```

Keep the password and generated hash private. After logging in, create staff
accounts from Admin Dashboard -> Staff Management.

## 6. Verify the import worked
- phpMyAdmin -> `clinic_pharmacy_db` shows these 10 tables:
  `audit_logs, doctor_daily_limits, doctor_schedule_breaks, doctor_schedule_exceptions,
  doctor_schedules, doctors, login_attempts, patient_change_history, patients, users`
- `SELECT username, role FROM users;` returns the administrator account you created.
- The login page opens and the admin login works.
- After login: Doctors and Doctor Schedules pages open without errors.

## Troubleshooting
| Problem | Fix |
|---------|-----|
| "Database connection failed" | MySQL not started, or wrong values in `config/database.php`. |
| MySQL will not start (red) | Port 3306 in use, or damaged data. Back up `C:\xampp\mysql\data` first, then read `C:\xampp\mysql\data\mysql_error.log`. |
| Page not found / wrong links | Project must be directly inside `htdocs`, and you must open it through `http://localhost/...` (not by double-clicking files). |
| Blank page | Open `C:\xampp\apache\logs\error.log` and read the last lines. |
| Import error on `CREATE TABLE ... FOREIGN KEY` | You are importing over an old database with different tables. See "If you already have..." above. |
| Locked out after 5 wrong passwords | Wait 15 minutes. |
