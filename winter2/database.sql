CREATE DATABASE IF NOT EXISTS aifla_winter_classes
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE aifla_winter_classes;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(150) NOT NULL DEFAULT 'Administrator',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registration_no VARCHAR(40) NOT NULL UNIQUE,
  student_name VARCHAR(160) NOT NULL,
  father_name VARCHAR(160) NOT NULL,
  gender VARCHAR(20) DEFAULT NULL,
  dob DATE DEFAULT NULL,
  phone VARCHAR(30) NOT NULL,
  whatsapp VARCHAR(30) DEFAULT NULL,
  email VARCHAR(160) DEFAULT NULL,
  qualification VARCHAR(160) DEFAULT NULL,
  institute VARCHAR(180) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  admission_date DATE NOT NULL,
  photo VARCHAR(255) DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_student_name (student_name),
  INDEX idx_student_phone (phone),
  INDEX idx_admission_date (admission_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fee_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(50) NOT NULL UNIQUE,
  student_id BIGINT UNSIGNED NOT NULL,
  fee_category ENUM('admission','course') NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  payment_date DATE NOT NULL,
  payment_method ENUM('Cash','Bank Transfer','Easypaisa','NayaPay','Other') NOT NULL DEFAULT 'Cash',
  transaction_reference VARCHAR(120) DEFAULT NULL,
  remarks VARCHAR(500) DEFAULT NULL,
  collected_by VARCHAR(150) NOT NULL,
  status ENUM('valid','void') NOT NULL DEFAULT 'valid',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_transaction_student FOREIGN KEY (student_id) REFERENCES students(id),
  INDEX idx_payment_date (payment_date),
  INDEX idx_student_category (student_id, fee_category),
  INDEX idx_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(100) NOT NULL,
  details TEXT DEFAULT NULL,
  ip_address VARCHAR(64) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_log_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB;

INSERT INTO settings (setting_key, setting_value) VALUES
('academy_name', 'AI FUTURE LEADERS ACADEMY'),
('program_name', 'WINTER CLASSES'),
('course_duration', '2 Months'),
('admission_fee', '1000'),
('course_fee', '8000')
ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key);
