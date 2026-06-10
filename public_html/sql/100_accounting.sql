-- ============================================================
-- BuildingOps — Accounts & Billing Module (double-entry GL)
-- Run AFTER 000_INSTALL_ALL.sql
-- Safe to re-run: uses IF NOT EXISTS / INSERT IGNORE.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET sql_mode = '';

-- ── Per-unit billing rates (monthly) ────────────────────────
ALTER TABLE `units`
  ADD COLUMN IF NOT EXISTS `maintenance_rate` DECIMAL(10,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `sinking_fund_rate` DECIMAL(10,2) NOT NULL DEFAULT 0;

-- ── Property-level default rates (used when a unit rate is 0) ─
ALTER TABLE `properties`
  ADD COLUMN IF NOT EXISTS `default_maintenance_rate` DECIMAL(10,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `default_sinking_fund_rate` DECIMAL(10,2) NOT NULL DEFAULT 0;

-- ── Chart of Accounts ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `gl_accounts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `code` VARCHAR(10) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `type` ENUM('asset','liability','equity','income','expense') NOT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_property_code` (`property_id`,`code`),
  INDEX `idx_property_id` (`property_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Journal entry header ────────────────────────────────────
CREATE TABLE IF NOT EXISTS `gl_journal` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `entry_date` DATE NOT NULL,
  `memo` VARCHAR(255),
  `source_type` ENUM('manual','invoice','payment','expense') DEFAULT 'manual',
  `source_id` INT DEFAULT NULL,
  `posted_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_entry_date` (`entry_date`),
  INDEX `idx_source` (`source_type`,`source_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`posted_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Journal lines (debit/credit) ────────────────────────────
CREATE TABLE IF NOT EXISTS `gl_journal_lines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `journal_id` INT NOT NULL,
  `account_id` INT NOT NULL,
  `debit` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `credit` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `memo` VARCHAR(255),
  INDEX `idx_journal_id` (`journal_id`),
  INDEX `idx_account_id` (`account_id`),
  FOREIGN KEY (`journal_id`) REFERENCES `gl_journal`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`account_id`) REFERENCES `gl_accounts`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Invoices (accounts receivable) ──────────────────────────
CREATE TABLE IF NOT EXISTS `billing_invoices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `unit_id` INT NOT NULL,
  `resident_user_id` INT DEFAULT NULL,
  `invoice_no` VARCHAR(40) NOT NULL,
  `period` VARCHAR(7) DEFAULT NULL,            -- 'YYYY-MM' for recurring runs
  `issue_date` DATE NOT NULL,
  `due_date` DATE DEFAULT NULL,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` ENUM('unpaid','partial','paid','void') DEFAULT 'unpaid',
  `notes` VARCHAR(255),
  `journal_id` INT DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_property_invoiceno` (`property_id`,`invoice_no`),
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_unit_id` (`unit_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_period` (`period`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`resident_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`journal_id`) REFERENCES `gl_journal`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Invoice line items ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `billing_invoice_lines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `invoice_id` INT NOT NULL,
  `charge_type` ENUM('maintenance','sinking_fund','late_fee','other') DEFAULT 'other',
  `description` VARCHAR(200) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  INDEX `idx_invoice_id` (`invoice_id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `billing_invoices`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Payments ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `billing_payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `invoice_id` INT DEFAULT NULL,
  `unit_id` INT DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `method` ENUM('cash','bank_transfer','cheque','online') DEFAULT 'bank_transfer',
  `reference` VARCHAR(100),
  `paid_at` DATE NOT NULL,
  `journal_id` INT DEFAULT NULL,
  `recorded_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_invoice_id` (`invoice_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`invoice_id`) REFERENCES `billing_invoices`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`journal_id`) REFERENCES `gl_journal`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Default chart of accounts for the demo property (id 1) ───
-- The app also seeds these automatically per property on first use.
INSERT IGNORE INTO `gl_accounts` (`property_id`,`code`,`name`,`type`) VALUES
(1,'1000','Cash in Hand','asset'),
(1,'1010','Bank — Maintenance Account','asset'),
(1,'1020','Bank — Sinking Fund Account','asset'),
(1,'1100','Accounts Receivable','asset'),
(1,'2000','Accounts Payable','liability'),
(1,'3000','Accumulated Funds','equity'),
(1,'4000','Maintenance Fee Income','income'),
(1,'4010','Sinking Fund Contribution','income'),
(1,'4020','Other Income','income'),
(1,'5000','Repairs & Maintenance','expense'),
(1,'5010','Utilities','expense'),
(1,'5020','Salaries & Wages','expense'),
(1,'5030','Security','expense'),
(1,'5040','Cleaning','expense'),
(1,'5900','Other Expenses','expense');

SET FOREIGN_KEY_CHECKS = 1;
