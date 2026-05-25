-- ============================================================
--  Compliance Tracker — STEM OPT Migration
--  Run AFTER migration.sql and migration_work_history.sql
-- ============================================================

USE `compliance_tracker`;

-- ── Add STEM OPT fields to employees ─────────────────────────────────────────

ALTER TABLE `employees`
  ADD COLUMN IF NOT EXISTS `stem_application_status`
    ENUM('none','applied','approved') NOT NULL DEFAULT 'none'
    AFTER `status`,
  ADD COLUMN IF NOT EXISTS `stem_uscis_number`  VARCHAR(100)  DEFAULT NULL AFTER `stem_application_status`,
  ADD COLUMN IF NOT EXISTS `stem_ead_number`    VARCHAR(100)  DEFAULT NULL AFTER `stem_uscis_number`,
  ADD COLUMN IF NOT EXISTS `stem_start_date`    DATE          DEFAULT NULL AFTER `stem_ead_number`,
  ADD COLUMN IF NOT EXISTS `stem_expiry_date`   DATE          DEFAULT NULL AFTER `stem_start_date`,
  ADD COLUMN IF NOT EXISTS `stem_notes`         TEXT                       AFTER `stem_expiry_date`,
  ADD COLUMN IF NOT EXISTS `stem_file_path`     VARCHAR(500)  DEFAULT NULL AFTER `stem_notes`,
  ADD COLUMN IF NOT EXISTS `stem_file_name`     VARCHAR(255)  DEFAULT NULL AFTER `stem_file_path`,
  ADD COLUMN IF NOT EXISTS `stem_mime_type`     VARCHAR(100)  DEFAULT NULL AFTER `stem_file_name`;

-- ── Backfill: existing STEM_OPT employees are already approved ───────────────
-- NOTE: stem_uscis_number is intentionally left blank — admin must enter it
--       separately since it differs from the OPT uscis_number.

UPDATE `employees`
SET `stem_application_status` = 'approved'
WHERE `category` = 'STEM_OPT'
  AND `stem_application_status` = 'none';

-- ── Add vsp_signed_date to i983_documents ────────────────────────────────────
ALTER TABLE `i983_documents`
  ADD COLUMN IF NOT EXISTS `vsp_signed_date` DATE DEFAULT NULL AFTER `new_expiry_date`;

-- ── Remove pending STEM_OPT visa history entries (apply_stem no longer inserts them) ──
-- These were created by the old apply_stem.php for employees with status='applied'.
-- The entry is now only inserted on approval. Safe to delete the stale pending rows.
DELETE vsh FROM `visa_status_history` vsh
JOIN `employees` e ON e.id = vsh.employee_id
WHERE vsh.category = 'STEM_OPT'
  AND vsh.end_date IS NULL
  AND e.stem_application_status = 'applied';
