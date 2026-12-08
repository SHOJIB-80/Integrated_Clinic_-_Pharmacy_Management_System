-- ============================================================================
-- Integrated Clinic & Pharmacy Management System
-- Database: clinic_pharmacy_db   (MySQL 5.7+/MariaDB 10.3+, XAMPP compatible)
-- Engine: InnoDB   Charset: utf8mb4
--
-- SAFE TO IMPORT: nothing is dropped or deleted. Every table uses
-- CREATE TABLE IF NOT EXISTS. If you already have this database with data,
-- BACK IT UP FIRST and read DATABASE_SETUP.md ("Existing database" section).
--
-- Tables
--   users, login_attempts, audit_logs               (authentication / audit)
--   patients, patient_change_history                (patient module)
--   doctors                                         (doctor profiles)
--   doctor_schedules, doctor_schedule_breaks        (weekly schedule)
--   doctor_schedule_exceptions                      (leave / special hours)
--   doctor_daily_limits                             (date-specific limits)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `clinic_pharmacy_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `clinic_pharmacy_db`;

-- ----------------------------------------------------------------------------
-- users: staff accounts (admin, receptionist, doctor, pharmacist)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `user_id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(50)  NOT NULL,
  `email`         VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role`          ENUM('admin','receptionist','doctor','pharmacist') NOT NULL,
  `status`        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_by`    INT UNSIGNED NULL DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`,`status`),
  KEY `idx_users_created_by` (`created_by`),
  CONSTRAINT `fk_users_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- login_attempts: login rate limiting (one row per username + IP)
-- Times are stored in UTC (the code uses UTC_TIMESTAMP()).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `attempt_id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`          VARCHAR(50)  NOT NULL,
  `ip_address`        VARCHAR(45)  NOT NULL,
  `failed_attempts`   INT UNSIGNED NOT NULL DEFAULT 0,
  `window_started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `locked_until`      DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`attempt_id`),
  UNIQUE KEY `uq_login_attempts_user_ip` (`username`,`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- audit_logs: who did what (user_id is NULL for failed logins)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `log_id`      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NULL DEFAULT NULL,
  `action`      VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(50)  NULL DEFAULT NULL,
  `entity_id`   INT UNSIGNED NULL DEFAULT NULL,
  `description` TEXT NULL,
  `ip_address`  VARCHAR(45) NULL DEFAULT NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- patients: patient code PT-000001 is built from patient_id by the PHP code.
-- Duplicate phone numbers are allowed (the code only warns).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `patients` (
  `patient_id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name`           VARCHAR(150) NOT NULL,
  `date_of_birth`       DATE NOT NULL,
  `gender`              ENUM('male','female','other','prefer_not_to_say') NOT NULL,
  `phone_number`        VARCHAR(20)  NOT NULL,
  `email`               VARCHAR(100) NULL DEFAULT NULL,
  `address`             TEXT NULL,
  `status`              ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `registration_source` VARCHAR(30) NOT NULL DEFAULT 'receptionist',
  `created_by`          INT UNSIGNED NULL DEFAULT NULL,
  `updated_by`          INT UNSIGNED NULL DEFAULT NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`patient_id`),
  KEY `idx_patients_phone` (`phone_number`),
  KEY `idx_patients_name` (`full_name`),
  KEY `idx_patients_created_by` (`created_by`),
  KEY `idx_patients_updated_by` (`updated_by`),
  CONSTRAINT `fk_patients_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_patients_updated_by` FOREIGN KEY (`updated_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- patient_change_history: which field changed, who changed it, when
-- (old/new values are intentionally NOT stored)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `patient_change_history` (
  `history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` INT UNSIGNED NOT NULL,
  `changed_by` INT UNSIGNED NULL DEFAULT NULL,
  `field_name` VARCHAR(50) NOT NULL,
  `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`history_id`),
  KEY `idx_pch_patient` (`patient_id`,`changed_at`),
  KEY `idx_pch_changed_by` (`changed_by`),
  CONSTRAINT `fk_pch_patient` FOREIGN KEY (`patient_id`)
    REFERENCES `patients` (`patient_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pch_user` FOREIGN KEY (`changed_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- doctors: professional profile. One profile per staff account (user_id UNIQUE).
-- Doctor code DOC-000001 is built from doctor_id by the PHP code.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctors` (
  `doctor_id`                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`                      INT UNSIGNED NOT NULL,
  `full_name`                    VARCHAR(150) NOT NULL,
  `specialization`               VARCHAR(150) NOT NULL,
  `qualification`                VARCHAR(255) NOT NULL,
  `experience_years`             SMALLINT UNSIGNED NULL DEFAULT NULL,
  `consultation_fee`             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `default_consultation_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  `daily_appointment_limit`      SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `professional_bio`             TEXT NULL,
  `created_at`                   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`                   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`doctor_id`),
  UNIQUE KEY `uq_doctors_user` (`user_id`),
  KEY `idx_doctors_name` (`full_name`),
  KEY `idx_doctors_specialization` (`specialization`),
  CONSTRAINT `fk_doctors_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- doctor_schedules: weekly working sessions.
--   day_of_week: 1 = Monday ... 7 = Sunday (same as PHP date('N'))
--   A doctor may have several sessions on one day, but active sessions of the
--   same doctor + day must not overlap (enforced by the PHP code).
--   daily_appointment_limit: max appointments for THIS session
--   (NULL = use doctors.daily_appointment_limit).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctor_schedules` (
  `schedule_id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doctor_id`               INT UNSIGNED NOT NULL,
  `day_of_week`             TINYINT UNSIGNED NOT NULL,
  `start_time`              TIME NOT NULL,
  `end_time`                TIME NOT NULL,
  `daily_appointment_limit` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `is_active`               TINYINT(1) NOT NULL DEFAULT 1,
  `created_by`              INT UNSIGNED NULL DEFAULT NULL,
  `created_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`schedule_id`),
  KEY `idx_ds_doctor_day` (`doctor_id`,`day_of_week`,`is_active`),
  KEY `idx_ds_created_by` (`created_by`),
  CONSTRAINT `fk_ds_doctor` FOREIGN KEY (`doctor_id`)
    REFERENCES `doctors` (`doctor_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ds_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_ds_day` CHECK (`day_of_week` BETWEEN 1 AND 7),
  CONSTRAINT `chk_ds_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- doctor_schedule_breaks: breaks inside one weekly session (deleted together
-- with the session)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctor_schedule_breaks` (
  `break_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `schedule_id` INT UNSIGNED NOT NULL,
  `break_start` TIME NOT NULL,
  `break_end`   TIME NOT NULL,
  PRIMARY KEY (`break_id`),
  KEY `idx_dsb_schedule` (`schedule_id`),
  CONSTRAINT `fk_dsb_schedule` FOREIGN KEY (`schedule_id`)
    REFERENCES `doctor_schedules` (`schedule_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_dsb_time` CHECK (`break_end` > `break_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- doctor_schedule_exceptions: leave and special working hours.
--   leave         : start_date..end_date, whole day unavailable (times NULL)
--   special_hours : one date (start_date = end_date); start_time/end_time
--                   REPLACE the regular weekly sessions for that date
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctor_schedule_exceptions` (
  `exception_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doctor_id`      INT UNSIGNED NOT NULL,
  `exception_type` ENUM('leave','special_hours') NOT NULL,
  `start_date`     DATE NOT NULL,
  `end_date`       DATE NOT NULL,
  `start_time`     TIME NULL DEFAULT NULL,
  `end_time`       TIME NULL DEFAULT NULL,
  `reason`         VARCHAR(255) NULL DEFAULT NULL,
  `created_by`     INT UNSIGNED NULL DEFAULT NULL,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`exception_id`),
  KEY `idx_dse_doctor_dates` (`doctor_id`,`start_date`,`end_date`),
  KEY `idx_dse_created_by` (`created_by`),
  CONSTRAINT `fk_dse_doctor` FOREIGN KEY (`doctor_id`)
    REFERENCES `doctors` (`doctor_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_dse_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_dse_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- doctor_daily_limits: appointment limit for ONE specific date. Overrides the
-- weekly/session limits for that date. (Used by the future appointment module.)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctor_daily_limits` (
  `limit_id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doctor_id`        INT UNSIGNED NOT NULL,
  `limit_date`       DATE NOT NULL,
  `max_appointments` SMALLINT UNSIGNED NOT NULL,
  `created_by`       INT UNSIGNED NULL DEFAULT NULL,
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`limit_id`),
  UNIQUE KEY `uq_ddl_doctor_date` (`doctor_id`,`limit_date`),
  KEY `idx_ddl_created_by` (`created_by`),
  CONSTRAINT `fk_ddl_doctor` FOREIGN KEY (`doctor_id`)
    REFERENCES `doctors` (`doctor_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ddl_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_ddl_max` CHECK (`max_appointments` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

