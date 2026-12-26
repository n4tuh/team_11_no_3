-- Non-destructive CRM migration for MySQL 8.0+ / MariaDB.
-- Requires the existing project admins and users tables. For a new empty database,
-- first import init_fresh_database.sql, then this file, then seed.sql.
-- This migration never drops, recreates, or alters admins/users.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT(10) UNSIGNED NOT NULL,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(100) NOT NULL,
  customer_type TINYINT(1) NOT NULL DEFAULT 1,
  email VARCHAR(100) NULL,
  phone VARCHAR(11) NULL,
  facebook_url VARCHAR(255) NULL,
  note TEXT NULL,
  next_contact_at DATETIME NULL,
  converted_at DATETIME NULL,
  updated DATETIME NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customers_user_code (user_id, code),
  UNIQUE KEY uq_customers_user_id_id (user_id, id),
  UNIQUE KEY uq_customers_user_email (user_id, email),
  UNIQUE KEY uq_customers_user_phone (user_id, phone),
  KEY idx_customers_user_id (user_id),
  KEY idx_customers_next_contact (user_id, next_contact_at),
  CONSTRAINT fk_customers_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_customers_type CHECK (customer_type IN (1, 2))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_activities (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT(10) UNSIGNED NOT NULL,
  customer_id INT(10) UNSIGNED NOT NULL,
  activity_type TINYINT(1) NOT NULL,
  activity_at DATETIME NOT NULL,
  content VARCHAR(1000) NOT NULL,
  next_contact_at DATETIME NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_activities_user_id (user_id),
  KEY idx_customer_activities_customer_id (customer_id),
  KEY idx_customer_activities_user_customer_at (user_id, customer_id, activity_at),
  CONSTRAINT fk_customer_activities_customer_owner
    FOREIGN KEY (user_id, customer_id) REFERENCES customers (user_id, id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_customer_activities_type CHECK (activity_type IN (1, 2, 3, 4, 5))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT(10) UNSIGNED NOT NULL,
  customer_id INT(10) UNSIGNED NOT NULL,
  order_code VARCHAR(20) NOT NULL,
  order_date DATE NOT NULL,
  product_name VARCHAR(200) NOT NULL,
  quantity INT(6) UNSIGNED NOT NULL,
  unit_price DECIMAL(12, 0) UNSIGNED NOT NULL,
  total_amount DECIMAL(15, 0) UNSIGNED NOT NULL,
  payment_status TINYINT(1) NOT NULL DEFAULT 1,
  paid_amount DECIMAL(15, 0) UNSIGNED NOT NULL DEFAULT 0,
  note TEXT NULL,
  updated DATETIME NULL,
  created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_user_order_code (user_id, order_code),
  KEY idx_orders_user_id (user_id),
  KEY idx_orders_customer_id (customer_id),
  KEY idx_orders_user_customer (user_id, customer_id),
  KEY idx_orders_user_date (user_id, order_date),
  KEY idx_orders_user_payment_status (user_id, payment_status),
  CONSTRAINT fk_orders_customer_owner
    FOREIGN KEY (user_id, customer_id) REFERENCES customers (user_id, id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_orders_payment_status CHECK (payment_status IN (1, 2, 3, 4)),
  CONSTRAINT chk_orders_quantity CHECK (quantity > 0),
  CONSTRAINT chk_orders_paid_amount CHECK (paid_amount <= total_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;