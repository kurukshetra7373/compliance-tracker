-- ============================================================
--  Compliance Tracker — Migration v2
--  Run this in phpMyAdmin SQL tab on existing installs.
--  Safe to run once; use schema.sql for fresh installs.
-- ============================================================

USE `compliance_tracker`;

-- ── employees table ───────────────────────────────────────────────────────────

-- Rename ead_number → uscis_number
ALTER TABLE `employees`
  CHANGE COLUMN `ead_number` `uscis_number` VARCHAR(100) NOT NULL DEFAULT '';

-- Add new columns
ALTER TABLE `employees`
  ADD COLUMN `date_of_birth`   DATE         DEFAULT NULL  AFTER `last_name`,
  ADD COLUMN `country_code`    VARCHAR(10)  DEFAULT '+1'  AFTER `phone`,
  ADD COLUMN `current_address` TEXT         DEFAULT NULL  AFTER `country_code`;

-- ── employee_documents table ──────────────────────────────────────────────────

-- Drop unique constraint to support document history
ALTER TABLE `employee_documents`
  DROP INDEX IF EXISTS `unique_emp_doc`;

-- Some MySQL versions need this syntax instead:
-- ALTER TABLE `employee_documents` DROP INDEX `unique_emp_doc`;

-- Add i94 to document_type enum + history / N/A columns
ALTER TABLE `employee_documents`
  MODIFY COLUMN `document_type` ENUM(
    'driving_license',
    'passport',
    'ssn_card',
    'visa_copy',
    'i20_certificate',
    'i94',
    'company_joining'
  ) NOT NULL,
  ADD COLUMN `is_current`        TINYINT(1) DEFAULT 1  AFTER `status`,
  ADD COLUMN `is_not_applicable` TINYINT(1) DEFAULT 0  AFTER `is_current`,
  ADD COLUMN `version`           INT        DEFAULT 1  AFTER `is_not_applicable`;

-- Mark all existing records as current (safe default)
UPDATE `employee_documents` SET `is_current` = 1 WHERE `is_current` IS NULL;

-- ── Fresh index (no unique — allows history rows) ─────────────────────────────
CREATE INDEX IF NOT EXISTS `idx_documents_current`
  ON `employee_documents` (`employee_id`, `document_type`, `is_current`);

-- ── EAD Card document type + start_date column ───────────────────────────────
ALTER TABLE `employee_documents`
  MODIFY COLUMN `document_type` ENUM(
    'driving_license',
    'passport',
    'ssn_card',
    'visa_copy',
    'i20_certificate',
    'i94',
    'company_joining',
    'ead_card'
  ) NOT NULL,
  ADD COLUMN IF NOT EXISTS `start_date` DATE DEFAULT NULL AFTER `document_number`;

-- ── Visa status history ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `visa_status_history` (
  `id`               INT     AUTO_INCREMENT PRIMARY KEY,
  `employee_id`      INT     NOT NULL,
  `category`         ENUM('OPT','STEM_OPT','CPT') NOT NULL,
  `start_date`       DATE    NOT NULL,
  `end_date`         DATE    DEFAULT NULL,
  `notes`            TEXT,
  `transitioned_to`  ENUM('OPT','STEM_OPT','CPT') DEFAULT NULL,
  `created_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_visa_emp` (`employee_id`)
) ENGINE=InnoDB;

-- ── I-983 documents (STEM OPT) ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `i983_documents` (
  `id`                  INT           AUTO_INCREMENT PRIMARY KEY,
  `employee_id`         INT           NOT NULL,
  `file_path`           VARCHAR(500)  NOT NULL,
  `file_name`           VARCHAR(255)  NOT NULL,
  `mime_type`           VARCHAR(100)  DEFAULT NULL,
  `reason`              ENUM(
                          'initial_stem_opt',
                          'rate_change',
                          'location_change',
                          'client_change',
                          'hours_change',
                          '6_month_review',
                          '12_month_review',
                          '18_month_review',
                          '24_month_review'
                        ) NOT NULL,
  `new_expiry_date`     DATE          DEFAULT NULL,
  `offer_letter_path`   VARCHAR(500)  DEFAULT NULL,
  `offer_letter_name`   VARCHAR(255)  DEFAULT NULL,
  `notes`               TEXT,
  `version`             INT           DEFAULT 1,
  `created_at`          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_i983_emp` (`employee_id`)
) ENGINE=InnoDB;

-- ── admin_sessions (multiple simultaneous logins) ─────────────────────────────
CREATE TABLE IF NOT EXISTS `admin_sessions` (
  `id`         INT           AUTO_INCREMENT PRIMARY KEY,
  `admin_id`   INT           NOT NULL,
  `token`      VARCHAR(255)  NOT NULL UNIQUE,
  `expires_at` TIMESTAMP     NOT NULL,
  `created_at` TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE,
  INDEX `idx_token` (`token`),
  INDEX `idx_expires` (`expires_at`)
) ENGINE=InnoDB;
