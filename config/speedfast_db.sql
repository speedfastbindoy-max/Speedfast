CREATE DATABASE IF NOT EXISTS speedfast_db CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE speedfast_db;

CREATE TABLE IF NOT EXISTS users (
  user_id INT NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(100) DEFAULT NULL,
  username VARCHAR(50) DEFAULT NULL,
  password VARCHAR(255) DEFAULT NULL,
  role ENUM('Admin','Cashier') DEFAULT NULL,
  password_changed TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id),
  UNIQUE KEY username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

-- No default accounts are seeded. Create the first administrator after import.

CREATE TABLE IF NOT EXISTS customers (
  customer_id INT NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  address TEXT,
  contact_no VARCHAR(20) DEFAULT NULL,
  email VARCHAR(100) DEFAULT NULL,
  date_created TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  status ENUM('active','inactive') DEFAULT 'active',
  birthdate DATE NOT NULL,
  PRIMARY KEY (customer_id),
  KEY idx_customers_name (full_name),
  KEY idx_customers_email (email),
  KEY idx_customers_contact (contact_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS services (
  service_id INT NOT NULL AUTO_INCREMENT,
  service_name VARCHAR(100) DEFAULT NULL,
  monthly_rate DECIMAL(10,2) DEFAULT NULL,
  description TEXT,
  PRIMARY KEY (service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS accounts (
  account_id INT NOT NULL AUTO_INCREMENT,
  customer_id INT NOT NULL,
  service_id INT NOT NULL,
  account_number VARCHAR(50) DEFAULT NULL,
  start_date DATE DEFAULT NULL,
  status ENUM('Pending','Active','Rejected','Inactive') NOT NULL DEFAULT 'Pending',
  application_status ENUM('Pending','Under Review','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  submitted_at DATETIME DEFAULT NULL,
  reviewed_by INT DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  decision_remarks TEXT,
  rejection_reason TEXT,
  activated_at DATETIME DEFAULT NULL,
  PRIMARY KEY (account_id),
  UNIQUE KEY account_number (account_number),
  KEY idx_accounts_customer (customer_id),
  KEY idx_accounts_service (service_id),
  KEY idx_accounts_application_status (application_status, submitted_at),
  KEY idx_accounts_reviewed_by (reviewed_by),
  CONSTRAINT accounts_ibfk_1 FOREIGN KEY (customer_id) REFERENCES customers (customer_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT accounts_ibfk_2 FOREIGN KEY (service_id) REFERENCES services (service_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT accounts_reviewed_by_fk FOREIGN KEY (reviewed_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS billing_schedules (
  schedule_id INT NOT NULL AUTO_INCREMENT,
  account_id INT NOT NULL,
  billing_day INT NOT NULL,
  PRIMARY KEY (schedule_id),
  KEY idx_schedules_account (account_id),
  CONSTRAINT billing_schedules_ibfk_1 FOREIGN KEY (account_id) REFERENCES accounts (account_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS bills (
  bill_id INT NOT NULL AUTO_INCREMENT,
  account_id INT NOT NULL,
  bill_date DATE DEFAULT NULL,
  amount_due DECIMAL(10,2) DEFAULT NULL,
  balance_forward DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  amount_paid DECIMAL(10,2) NOT NULL DEFAULT '0.00',
  status ENUM('Unpaid','Partially Paid','Paid') DEFAULT 'Unpaid',
  total_amount DECIMAL(10,2) NOT NULL,
  remaining_balance DECIMAL(10,2) NOT NULL,
  due_date DATE GENERATED ALWAYS AS ((bill_date + INTERVAL 30 DAY)) STORED,
  PRIMARY KEY (bill_id),
  KEY idx_bills_account_date (account_id, bill_date),
  KEY idx_bills_status_due (status, due_date),
  CONSTRAINT bills_ibfk_1 FOREIGN KEY (account_id) REFERENCES accounts (account_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS payments (
  payment_id INT NOT NULL AUTO_INCREMENT,
  bill_id INT NOT NULL,
  amount_paid DECIMAL(10,2) DEFAULT NULL,
  payment_date TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  payment_method VARCHAR(50) DEFAULT NULL,
  processed_by INT DEFAULT NULL,
  reference_no VARCHAR(100) DEFAULT NULL,
  payment_source VARCHAR(20) NOT NULL DEFAULT 'manual',
  gateway VARCHAR(30) DEFAULT NULL,
  gateway_txn_id VARCHAR(191) DEFAULT NULL,
  verified_by INT DEFAULT NULL,
  verified_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (payment_id),
  KEY idx_payments_bill (bill_id),
  KEY idx_payments_date (payment_date),
  KEY idx_payments_processed_by (processed_by),
  KEY idx_payments_reference (reference_no),
  UNIQUE KEY uniq_payments_gateway_txn (gateway, gateway_txn_id),
  KEY idx_payments_verified_by (verified_by),
  CONSTRAINT payments_ibfk_1 FOREIGN KEY (bill_id) REFERENCES bills (bill_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT payments_ibfk_2 FOREIGN KEY (processed_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT payments_verified_by_fk FOREIGN KEY (verified_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS payment_receipts (
  receipt_id INT NOT NULL AUTO_INCREMENT,
  payment_id INT NOT NULL,
  receipt_number VARCHAR(50) NOT NULL,
  issued_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (receipt_id),
  UNIQUE KEY receipt_number (receipt_number),
  UNIQUE KEY unique_receipt_per_payment (payment_id),
  CONSTRAINT payment_receipts_ibfk_1 FOREIGN KEY (payment_id) REFERENCES payments (payment_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS online_checkouts (
  checkout_id INT NOT NULL AUTO_INCREMENT,
  bill_id INT NOT NULL,
  provider VARCHAR(30) NOT NULL,
  reference_no VARCHAR(64) NOT NULL,
  provider_session_id VARCHAR(191) DEFAULT NULL,
  provider_payment_id VARCHAR(191) DEFAULT NULL,
  checkout_url VARCHAR(1000) DEFAULT NULL,
  amount DECIMAL(10,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'PHP',
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  payment_id INT DEFAULT NULL,
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  expires_at TIMESTAMP NULL DEFAULT NULL,
  paid_at TIMESTAMP NULL DEFAULT NULL,
  failure_reason VARCHAR(500) DEFAULT NULL,
  metadata LONGTEXT DEFAULT NULL,
  PRIMARY KEY (checkout_id),
  UNIQUE KEY uniq_checkout_reference (reference_no),
  UNIQUE KEY uniq_checkout_provider_session (provider, provider_session_id),
  KEY idx_checkout_bill_status (bill_id, status),
  KEY idx_checkout_payment (payment_id),
  KEY idx_checkout_created_by (created_by),
  CONSTRAINT online_checkouts_ibfk_1 FOREIGN KEY (bill_id) REFERENCES bills (bill_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT online_checkouts_ibfk_2 FOREIGN KEY (payment_id) REFERENCES payments (payment_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT online_checkouts_ibfk_3 FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS payment_events (
  event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(30) NOT NULL,
  provider_event_id VARCHAR(191) NOT NULL,
  event_type VARCHAR(100) NOT NULL,
  reference_no VARCHAR(64) DEFAULT NULL,
  checkout_id INT DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'received',
  payload LONGTEXT NOT NULL,
  error_message VARCHAR(500) DEFAULT NULL,
  received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (event_id),
  UNIQUE KEY uniq_payment_event (provider, provider_event_id),
  KEY idx_payment_events_checkout (checkout_id),
  KEY idx_payment_events_reference (reference_no),
  CONSTRAINT payment_events_ibfk_1 FOREIGN KEY (checkout_id) REFERENCES online_checkouts (checkout_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  log_id INT NOT NULL AUTO_INCREMENT,
  user_id INT NOT NULL,
  action VARCHAR(50) NOT NULL,
  details TEXT NOT NULL,
  log_time TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_audit_user_time (user_id, log_time),
  CONSTRAINT audit_log_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS application_notifications (
  notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id INT NOT NULL,
  event_type ENUM('approved','rejected') NOT NULL,
  channel ENUM('email','sms') NOT NULL,
  recipient VARCHAR(191) NOT NULL,
  status ENUM('pending','sending','sent','simulated','failed','skipped') NOT NULL DEFAULT 'pending',
  provider VARCHAR(50) NOT NULL,
  subject VARCHAR(255) DEFAULT NULL,
  body MEDIUMTEXT,
  alt_body MEDIUMTEXT,
  provider_message_id VARCHAR(191) DEFAULT NULL,
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  error_message VARCHAR(1000) DEFAULT NULL,
  queued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_attempt_at TIMESTAMP NULL DEFAULT NULL,
  sent_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  UNIQUE KEY uniq_application_notification (account_id, event_type, channel),
  KEY idx_application_notifications_status (status),
  KEY idx_application_notifications_queued (queued_at),
  CONSTRAINT application_notifications_account_fk FOREIGN KEY (account_id) REFERENCES accounts (account_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO services (service_id, service_name, monthly_rate, description) VALUES
  (1, 'Postpaid Plan 700', 700.00, 'For browsing, messaging, and daily essentials.'),
  (2, 'Fiber Internet 900', 900.00, 'For busy homes, online learning, and streaming.'),
  (3, 'Postpaid Plan 1100', 1100.00, 'For households with more connected devices.');