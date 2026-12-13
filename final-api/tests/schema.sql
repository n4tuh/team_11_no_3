-- Test-only tables for the account tests (admins, users, customers).
-- The official SQL file with all 5 tables and sample data is issue #13.
-- Columns follow docs/No3_quan_ly_khach_hang_crm.md, section DB.
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS admins;

CREATE TABLE admins (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  login_id VARCHAR(20) NOT NULL UNIQUE,
  password VARCHAR(64) NOT NULL,
  actived_flag INT(1) NOT NULL DEFAULT 1,
  reset_password_token VARCHAR(100) NULL,
  updated DATETIME NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  name VARCHAR(50) NOT NULL,
  avatar VARCHAR(250) NOT NULL DEFAULT '',
  status INT(1) NOT NULL DEFAULT 0,
  activation_token VARCHAR(64) NOT NULL DEFAULT '',
  token_expired DATETIME NULL,
  last_login DATETIME NULL,
  reset_requested INT(1) NOT NULL DEFAULT 0,
  reset_requested_at DATETIME NULL,
  updated DATETIME NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT(10) UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(100) NOT NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customers_user_code (user_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
