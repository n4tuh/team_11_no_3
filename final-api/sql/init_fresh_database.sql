-- Fresh-install bootstrap only. This creates the configured default database and
-- the account tables required by the existing authentication code.
-- Never use this file to upgrade an existing deployment; use schema.sql for CRM.
-- No existing database or table is dropped.

CREATE DATABASE IF NOT EXISTS final_course
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE final_course;

CREATE TABLE IF NOT EXISTS admins (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  login_id VARCHAR(20) NOT NULL,
  password VARCHAR(64) NOT NULL,
  actived_flag INT(1) NOT NULL DEFAULT 1,
  reset_password_token VARCHAR(100) NULL,
  updated DATETIME NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_login_id (login_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(100) NOT NULL,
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
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;