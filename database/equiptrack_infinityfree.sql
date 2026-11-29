-- EquipTrack final fresh-install schema for InfinityFree / phpMyAdmin
-- In phpMyAdmin, select the database assigned by InfinityFree, then import this file.
-- This file creates tables and default settings only; it does not create accounts or demo records.
-- Import into a newly created, empty InfinityFree database.


CREATE TABLE IF NOT EXISTS users (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role ENUM('admin','student','staff') NOT NULL DEFAULT 'student',
  borrower_id INT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  email VARCHAR(150) NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_users_email (email),
  KEY idx_users_borrower_role (borrower_id, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NULL,
  role ENUM('admin','super_admin') NOT NULL DEFAULT 'admin',
  active TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login DATETIME NULL,
  two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0,
  two_factor_secret TEXT NULL,
  two_factor_enabled_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_admins_email (email),
  KEY idx_admins_active_role (active, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS borrowers (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  id_number VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  type ENUM('Student','Teacher','Staff') NOT NULL DEFAULT 'Student',
  grade_section VARCHAR(50) NULL,
  contact VARCHAR(50) NULL,
  birthday DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS equipment (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  category VARCHAR(50) NOT NULL,
  total_qty INT NOT NULL DEFAULT 1,
  available_qty INT NOT NULL DEFAULT 1,
  location VARCHAR(100) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_equipment_category_name (category, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transactions (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  equipment_id INT NOT NULL,
  borrower_id INT NOT NULL,
  borrower_type ENUM('student','instructor','staff') NOT NULL DEFAULT 'student',
  qty INT NOT NULL DEFAULT 1,
  date_borrowed DATE NOT NULL,
  due_date DATE NOT NULL,
  date_returned DATE NULL,
  status ENUM('Pending','Borrowed','Returned','Rejected','Cancelled') NOT NULL DEFAULT 'Borrowed',
  return_condition ENUM('Good','Damaged','Lost') NULL,
  remarks VARCHAR(255) NULL,
  issued_by INT NULL,
  requested_at DATETIME NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  rejected_by INT NULL,
  rejected_at DATETIME NULL,
  rejection_reason VARCHAR(255) NULL,
  purpose TEXT NULL,
  subject_class VARCHAR(255) NULL,
  date_needed DATE NULL,
  time_needed TIME NULL,
  KEY idx_transactions_borrower (borrower_type, borrower_id),
  KEY idx_transactions_status_due (status, due_date),
  KEY idx_transactions_equipment_status (equipment_id, status),
  CONSTRAINT fk_transactions_equipment FOREIGN KEY (equipment_id) REFERENCES equipment(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS instructors (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id VARCHAR(50) NOT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  department VARCHAR(100) NOT NULL,
  email VARCHAR(150) NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('pending','active','inactive','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  phone VARCHAR(20) NULL,
  rejection_reason VARCHAR(255) NULL,
  birthday DATE NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_instructors_email (email),
  KEY idx_instructors_status_name (status, full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id VARCHAR(50) NOT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  office_department VARCHAR(100) NOT NULL,
  position VARCHAR(100) NOT NULL,
  email VARCHAR(150) NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('pending','active','inactive','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  rejection_reason VARCHAR(255) NULL,
  phone VARCHAR(20) NULL,
  birthday DATE NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_staff_email (email),
  KEY idx_staff_status_name (status, full_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS borrower_rules (
  borrower_type ENUM('student','instructor','staff') NOT NULL PRIMARY KEY,
  max_items_per_request INT NOT NULL,
  max_borrow_days INT NOT NULL,
  auto_approve TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS registration_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_registration_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('student','instructor','staff','admin') NOT NULL,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_password_resets_token (token_hash),
  KEY idx_password_resets_user (user_type, user_id),
  KEY idx_password_resets_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_reset_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  user_type ENUM('student','instructor','staff','admin') NULL,
  user_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reset_attempts_ip_time (ip_address, created_at),
  KEY idx_reset_attempts_user_time (user_type, user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_backup_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_admin_backup_codes_admin (admin_id, used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_trusted_devices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admin_trusted_token (token_hash),
  KEY idx_admin_trusted_admin (admin_id, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  action VARCHAR(64) NOT NULL,
  target_admin_id INT NULL,
  details VARCHAR(255) NULL,
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_admin_audit_actor_time (admin_id, created_at),
  KEY idx_admin_audit_target_time (target_admin_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('instructor_auto_approve', '0'),
  ('staff_auto_approve', '0'),
  ('require_2fa_for_admins', '0');

INSERT IGNORE INTO borrower_rules
  (borrower_type, max_items_per_request, max_borrow_days, auto_approve)
VALUES
  ('student', 3, 3, 0),
  ('instructor', 10, 14, 0),
  ('staff', 5, 7, 0);
