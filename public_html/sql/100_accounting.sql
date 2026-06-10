-- BuildingOps Accounting Module - Double Entry GL + Strata Billing
-- Run AFTER 000_INSTALL_ALL.sql
-- Select your database first, then Import this file

SET FOREIGN_KEY_CHECKS = 0;

-- CHART OF ACCOUNTS
CREATE TABLE IF NOT EXISTS `coa` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `type` ENUM('asset','liability','equity','income','expense') NOT NULL,
  `fund` ENUM('operating','sinking','both') DEFAULT 'operating',
  `is_system` TINYINT(1) DEFAULT 0,
  `active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_prop_code` (`property_id`,`code`),
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_type` (`type`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- JOURNAL ENTRIES (header)
CREATE TABLE IF NOT EXISTS `journal_entries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `entry_date` DATE NOT NULL,
  `reference` VARCHAR(50),
  `description` VARCHAR(255),
  `source_type` ENUM('manual','invoice','receipt','opening','adjustment') DEFAULT 'manual',
  `source_id` INT DEFAULT NULL,
  `fund` ENUM('operating','sinking') DEFAULT 'operating',
  `total_debit` DECIMAL(12,2) DEFAULT 0,
  `total_credit` DECIMAL(12,2) DEFAULT 0,
  `created_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_entry_date` (`entry_date`),
  INDEX `idx_source` (`source_type`,`source_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- JOURNAL LINES (debit/credit)
CREATE TABLE IF NOT EXISTS `journal_lines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `journal_id` INT NOT NULL,
  `coa_id` INT NOT NULL,
  `debit` DECIMAL(12,2) DEFAULT 0,
  `credit` DECIMAL(12,2) DEFAULT 0,
  `unit_id` INT DEFAULT NULL,
  `memo` VARCHAR(255),
  INDEX `idx_journal_id` (`journal_id`),
  INDEX `idx_coa_id` (`coa_id`),
  FOREIGN KEY (`journal_id`) REFERENCES `journal_entries`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`coa_id`) REFERENCES `coa`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FEE TYPES (what can be billed)
CREATE TABLE IF NOT EXISTS `fee_types` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `fund` ENUM('operating','sinking') DEFAULT 'operating',
  `income_coa_id` INT DEFAULT NULL,
  `default_amount` DECIMAL(10,2) DEFAULT 0,
  `rate_per_sqft` DECIMAL(8,4) DEFAULT NULL,
  `taxable` TINYINT(1) DEFAULT 0,
  `active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- UNIT FINANCIAL INFO (extends units, e.g. share units / sqft)
CREATE TABLE IF NOT EXISTS `unit_billing` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `unit_id` INT NOT NULL,
  `property_id` INT NOT NULL,
  `built_up_sqft` DECIMAL(10,2) DEFAULT 0,
  `share_units` DECIMAL(10,2) DEFAULT 0,
  `monthly_maintenance` DECIMAL(10,2) DEFAULT 0,
  `monthly_sinking` DECIMAL(10,2) DEFAULT 0,
  `owner_name` VARCHAR(120),
  `owner_email` VARCHAR(120),
  `owner_phone` VARCHAR(30),
  `opening_balance` DECIMAL(12,2) DEFAULT 0,
  UNIQUE KEY `idx_unit` (`unit_id`),
  INDEX `idx_property_id` (`property_id`),
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- INVOICES
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `unit_id` INT NOT NULL,
  `invoice_no` VARCHAR(40) NOT NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `billing_period` VARCHAR(20),
  `subtotal` DECIMAL(12,2) DEFAULT 0,
  `tax_amount` DECIMAL(12,2) DEFAULT 0,
  `total` DECIMAL(12,2) DEFAULT 0,
  `amount_paid` DECIMAL(12,2) DEFAULT 0,
  `balance` DECIMAL(12,2) DEFAULT 0,
  `status` ENUM('draft','issued','partial','paid','overdue','void') DEFAULT 'issued',
  `einvoice_status` ENUM('none','pending','submitted','validated','failed') DEFAULT 'none',
  `einvoice_uuid` VARCHAR(100) DEFAULT NULL,
  `journal_id` INT DEFAULT NULL,
  `notes` VARCHAR(255),
  `created_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_prop_invno` (`property_id`,`invoice_no`),
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_unit_id` (`unit_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_due_date` (`due_date`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- INVOICE LINES
CREATE TABLE IF NOT EXISTS `invoice_lines` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `invoice_id` INT NOT NULL,
  `fee_type_id` INT DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `quantity` DECIMAL(10,2) DEFAULT 1,
  `unit_price` DECIMAL(12,2) DEFAULT 0,
  `amount` DECIMAL(12,2) DEFAULT 0,
  `fund` ENUM('operating','sinking') DEFAULT 'operating',
  INDEX `idx_invoice_id` (`invoice_id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- RECEIPTS
CREATE TABLE IF NOT EXISTS `receipts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `unit_id` INT NOT NULL,
  `receipt_no` VARCHAR(40) NOT NULL,
  `receipt_date` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `unallocated` DECIMAL(12,2) DEFAULT 0,
  `method` ENUM('cash','cheque','bank_transfer','online','card','other') DEFAULT 'bank_transfer',
  `reference` VARCHAR(100),
  `bank_coa_id` INT DEFAULT NULL,
  `journal_id` INT DEFAULT NULL,
  `notes` VARCHAR(255),
  `created_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_prop_rcptno` (`property_id`,`receipt_no`),
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_unit_id` (`unit_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- RECEIPT ALLOCATIONS (which receipt pays which invoice)
CREATE TABLE IF NOT EXISTS `receipt_allocations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `receipt_id` INT NOT NULL,
  `invoice_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  INDEX `idx_receipt_id` (`receipt_id`),
  INDEX `idx_invoice_id` (`invoice_id`),
  FOREIGN KEY (`receipt_id`) REFERENCES `receipts`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- DOCUMENT NUMBER COUNTERS
CREATE TABLE IF NOT EXISTS `doc_counters` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `doc_type` VARCHAR(20) NOT NULL,
  `prefix` VARCHAR(20) DEFAULT '',
  `next_number` INT DEFAULT 1,
  `padding` INT DEFAULT 5,
  UNIQUE KEY `idx_prop_doctype` (`property_id`,`doc_type`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- DEFAULT CHART OF ACCOUNTS for property 1 (standard Malaysian strata)
INSERT IGNORE INTO `coa` (`property_id`,`code`,`name`,`type`,`fund`,`is_system`) VALUES
(1,'1000','Operating Bank Account','asset','operating',1),
(1,'1010','Sinking Fund Bank Account','asset','sinking',1),
(1,'1100','Accounts Receivable - Maintenance','asset','operating',1),
(1,'1110','Accounts Receivable - Sinking Fund','asset','sinking',1),
(1,'2000','Accounts Payable','liability','operating',1),
(1,'2100','Advance Payments (Unearned)','liability','operating',1),
(1,'3000','Accumulated Fund','equity','operating',1),
(1,'3010','Sinking Fund Reserve','equity','sinking',1),
(1,'4000','Maintenance Fee Income','income','operating',1),
(1,'4010','Sinking Fund Contribution','income','sinking',1),
(1,'4020','Late Payment Penalty','income','operating',1),
(1,'4030','Facility Booking Income','income','operating',1),
(1,'4040','Other Income','income','operating',1),
(1,'5000','Cleaning & Sanitation','expense','operating',1),
(1,'5010','Security Services','expense','operating',1),
(1,'5020','Electricity (Common Area)','expense','operating',1),
(1,'5030','Water (Common Area)','expense','operating',1),
(1,'5040','Lift Maintenance','expense','operating',1),
(1,'5050','Repairs & Maintenance','expense','operating',1),
(1,'5060','Insurance','expense','operating',1),
(1,'5070','Management Fee','expense','operating',1),
(1,'5080','Landscaping','expense','operating',1),
(1,'5090','Administrative Expenses','expense','operating',1);

-- DEFAULT FEE TYPES
INSERT IGNORE INTO `fee_types` (`property_id`,`name`,`fund`,`default_amount`,`taxable`) VALUES
(1,'Monthly Maintenance Fee','operating',0,0),
(1,'Sinking Fund Contribution','sinking',0,0),
(1,'Late Payment Penalty','operating',0,0);

-- DOC COUNTERS
INSERT IGNORE INTO `doc_counters` (`property_id`,`doc_type`,`prefix`,`next_number`,`padding`) VALUES
(1,'invoice','INV-',1,5),
(1,'receipt','RCP-',1,5),
(1,'journal','JE-',1,5);

-- SAMPLE unit_billing for existing demo units
INSERT IGNORE INTO `unit_billing` (`unit_id`,`property_id`,`built_up_sqft`,`monthly_maintenance`,`monthly_sinking`,`owner_name`) VALUES
(1,1,1100,250.00,25.00,'Ali Hassan'),
(2,1,900,210.00,21.00,'Siti Aminah'),
(3,1,650,165.00,16.50,'Tan Wei Ming'),
(4,1,1100,250.00,25.00,'Raj Kumar'),
(5,1,900,210.00,21.00,'Lim Mei Ling');
