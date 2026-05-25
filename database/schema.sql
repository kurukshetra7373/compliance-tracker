-- ============================================================
--  Compliance Tracker — Full Database Schema v2
--  Use this for fresh installs.
--  For existing installs run: database/migration.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS `compliance_tracker`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `compliance_tracker`;

-- ── admins ────────────────────────────────────────────────────────────────────
CREATE TABLE `admins` (
  `id`               INT           AUTO_INCREMENT PRIMARY KEY,
  `username`         VARCHAR(100)  NOT NULL UNIQUE,
  `email`            VARCHAR(255)  NOT NULL UNIQUE,
  `password`         VARCHAR(255)  NOT NULL,
  `created_at`       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── admin_sessions ────────────────────────────────────────────────────────────
CREATE TABLE `admin_sessions` (
  `id`         INT           AUTO_INCREMENT PRIMARY KEY,
  `admin_id`   INT           NOT NULL,
  `token`      VARCHAR(255)  NOT NULL UNIQUE,
  `expires_at` TIMESTAMP     NOT NULL,
  `created_at` TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE,
  INDEX `idx_token` (`token`),
  INDEX `idx_expires` (`expires_at`)
) ENGINE=InnoDB;

-- ── employees ─────────────────────────────────────────────────────────────────
CREATE TABLE `employees` (
  `id`              INT            AUTO_INCREMENT PRIMARY KEY,
  `first_name`      VARCHAR(100)   NOT NULL,
  `last_name`       VARCHAR(100)   NOT NULL,
  `date_of_birth`   DATE           DEFAULT NULL,
  `email`           VARCHAR(255)   NOT NULL UNIQUE,
  `phone`           VARCHAR(20)    NOT NULL,
  `country_code`    VARCHAR(10)    NOT NULL DEFAULT '+1',
  `current_address` TEXT           DEFAULT NULL,
  `category`        ENUM('OPT','STEM_OPT','CPT') NOT NULL,
  `uscis_number`    VARCHAR(100)   NOT NULL,
  `ead_expiry_date` DATE           NOT NULL,
  `status`          ENUM('active','inactive') DEFAULT 'active',
  `created_at`      TIMESTAMP      DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── employee_documents ────────────────────────────────────────────────────────
-- No UNIQUE on (employee_id, document_type) — multiple rows per type = history
CREATE TABLE `employee_documents` (
  `id`                INT    AUTO_INCREMENT PRIMARY KEY,
  `employee_id`       INT    NOT NULL,
  `document_type`     ENUM(
                        'driving_license',
                        'passport',
                        'ssn_card',
                        'visa_copy',
                        'i20_certificate',
                        'i94',
                        'company_joining'
                      ) NOT NULL,
  `document_number`   VARCHAR(100)  DEFAULT NULL,
  `expiry_date`       DATE          DEFAULT NULL,
  `file_path`         VARCHAR(500)  DEFAULT NULL,
  `file_name`         VARCHAR(255)  DEFAULT NULL,
  `file_size`         INT           DEFAULT NULL,
  `mime_type`         VARCHAR(100)  DEFAULT NULL,
  `additional_data`   JSON          DEFAULT NULL,
  `status`            ENUM('pending','uploaded') DEFAULT 'pending',
  `is_current`        TINYINT(1)    DEFAULT 1,
  `is_not_applicable` TINYINT(1)    DEFAULT 0,
  `version`           INT           DEFAULT 1,
  `created_at`        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_doc_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── alerts ────────────────────────────────────────────────────────────────────
CREATE TABLE `alerts` (
  `id`            INT    AUTO_INCREMENT PRIMARY KEY,
  `employee_id`   INT    NOT NULL,
  `document_id`   INT    DEFAULT NULL,
  `alert_type`    ENUM('expiring_90','expiring_60','expiring_30','expired','missing') NOT NULL,
  `document_type` VARCHAR(50)  DEFAULT NULL,
  `message`       TEXT         DEFAULT NULL,
  `is_read`       TINYINT(1)   DEFAULT 0,
  `created_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_alert_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alert_document`
    FOREIGN KEY (`document_id`) REFERENCES `employee_documents` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ── Indexes ───────────────────────────────────────────────────────────────────
CREATE INDEX `idx_employees_category` ON `employees` (`category`);
CREATE INDEX `idx_employees_status`   ON `employees` (`status`);
CREATE INDEX `idx_documents_employee` ON `employee_documents` (`employee_id`);
CREATE INDEX `idx_documents_current`  ON `employee_documents` (`employee_id`, `document_type`, `is_current`);
CREATE INDEX `idx_documents_expiry`   ON `employee_documents` (`expiry_date`);
CREATE INDEX `idx_alerts_employee`    ON `alerts` (`employee_id`);

-- ── Default admin ─────────────────────────────────────────────────────────────
-- Password: Admin@2026
INSERT INTO `admins` (`username`, `email`, `password`) VALUES
('admin','admin@company.com','$2y$10$lD5HaaPH3l7MgIEYh85Dd.AIIcS1MiDiNJ/z4gv1YziEsv4JaqK6a');
