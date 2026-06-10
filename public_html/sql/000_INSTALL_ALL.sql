-- ============================================================
-- BuildingOps Platform — Master SQL Installer
-- Run this single file in phpMyAdmin or MySQL CLI
-- Database: create your DB first, then run this
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET sql_mode = '';

-- 1. PROPERTIES
CREATE TABLE IF NOT EXISTS `properties` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `address` TEXT,
  `state` VARCHAR(80),
  `property_code` VARCHAR(20) UNIQUE,
  `total_units` INT DEFAULT 0,
  `logo_path` VARCHAR(255),
  `status` ENUM('active','inactive') DEFAULT 'active',
  `openai_api_key` VARCHAR(255) DEFAULT NULL,
  `whatsapp_token` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. UNITS
CREATE TABLE IF NOT EXISTS `units` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `unit_no` VARCHAR(20) NOT NULL,
  `floor` INT DEFAULT NULL,
  `block` VARCHAR(10) DEFAULT NULL,
  `unit_type` VARCHAR(30) DEFAULT NULL,
  `ownership_type` ENUM('owner','tenant') DEFAULT 'owner',
  `status` ENUM('occupied','vacant') DEFAULT 'vacant',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. USERS
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `unit_id` INT DEFAULT NULL,
  `role` ENUM('resident','guard','manager','jmb','superadmin') NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(100),
  `phone` VARCHAR(20),
  `whatsapp_no` VARCHAR(20),
  `password_hash` VARCHAR(255) NOT NULL,
  `ic_no` VARCHAR(20),
  `vehicle_no` VARCHAR(20),
  `profile_photo` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','inactive','pending') DEFAULT 'pending',
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_role` (`role`),
  INDEX `idx_email` (`email`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. VISITORS
CREATE TABLE IF NOT EXISTS `visitors` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `resident_user_id` INT NOT NULL,
  `unit_id` INT NOT NULL,
  `visitor_type` ENUM('normal','contractor','delivery') DEFAULT 'normal',
  `full_name` VARCHAR(120) NOT NULL,
  `mobile` VARCHAR(20),
  `id_no` VARCHAR(30),
  `vehicle_no` VARCHAR(20),
  `company_name` VARCHAR(120),
  `purpose` VARCHAR(255),
  `visit_date` DATE NOT NULL,
  `expected_arrival` TIME DEFAULT NULL,
  `expected_exit` TIME DEFAULT NULL,
  `num_visitors` INT DEFAULT 1,
  `status` ENUM('pending','approved','checked_in','checked_out','rejected','expired','cancelled') DEFAULT 'approved',
  `qr_token` VARCHAR(64) UNIQUE NOT NULL,
  `approval_code` VARCHAR(10) UNIQUE NOT NULL,
  `remarks` TEXT,
  `work_permit_ref` VARCHAR(100),
  `tools_carried` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_visit_date` (`visit_date`),
  INDEX `idx_status` (`status`),
  INDEX `idx_approval_code` (`approval_code`),
  INDEX `idx_qr_token` (`qr_token`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`resident_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. VISITOR CHECKINS
CREATE TABLE IF NOT EXISTS `visitor_checkins` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `visitor_id` INT NOT NULL,
  `checked_in_at` DATETIME DEFAULT NULL,
  `checked_in_by` INT DEFAULT NULL,
  `checked_out_at` DATETIME DEFAULT NULL,
  `checked_out_by` INT DEFAULT NULL,
  `guard_remark` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_visitor_id` (`visitor_id`),
  FOREIGN KEY (`visitor_id`) REFERENCES `visitors`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`checked_in_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`checked_out_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. VISITOR BLACKLIST
CREATE TABLE IF NOT EXISTS `visitor_blacklist` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `full_name` VARCHAR(120),
  `mobile` VARCHAR(20),
  `id_no` VARCHAR(30),
  `vehicle_no` VARCHAR(20),
  `reason` TEXT NOT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_mobile` (`mobile`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. VISITOR ATTACHMENTS
CREATE TABLE IF NOT EXISTS `visitor_attachments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `visitor_id` INT NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(30),
  `label` VARCHAR(80),
  `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`visitor_id`) REFERENCES `visitors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. COMPLAINTS
CREATE TABLE IF NOT EXISTS `complaints` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `resident_user_id` INT NOT NULL,
  `unit_id` INT NOT NULL,
  `category` VARCHAR(50) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT,
  `status` ENUM('open','in_progress','resolved','closed') DEFAULT 'open',
  `priority` ENUM('low','medium','high','urgent') DEFAULT 'medium',
  `manager_remark` TEXT,
  `handled_by` INT DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_status` (`status`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`resident_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`handled_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. COMPLAINT ATTACHMENTS
CREATE TABLE IF NOT EXISTS `complaint_attachments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `complaint_id` INT NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`complaint_id`) REFERENCES `complaints`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. ANNOUNCEMENTS
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `posted_by` INT NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `body` TEXT NOT NULL,
  `category` ENUM('general','maintenance','emergency','event','jmb') DEFAULT 'general',
  `publish_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `expire_at` DATETIME DEFAULT NULL,
  `is_pinned` TINYINT(1) DEFAULT 0,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`posted_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. AI SETTINGS (OpenAI / future AI features)
CREATE TABLE IF NOT EXISTS `ai_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `provider` ENUM('openai','anthropic') DEFAULT 'openai',
  `api_key` VARCHAR(255) DEFAULT NULL,
  `model` VARCHAR(60) DEFAULT 'gpt-4o-mini',
  `feature` VARCHAR(60) NOT NULL,
  `enabled` TINYINT(1) DEFAULT 0,
  `settings_json` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_property_feature` (`property_id`, `feature`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- SEED DATA
-- ============================================================

INSERT IGNORE INTO `properties` (`name`, `address`, `state`, `property_code`, `total_units`)
VALUES ('Demo Residences', '123 Jalan Demo, Petaling Jaya', 'Selangor', 'DEMO01', 50);

INSERT IGNORE INTO `units` (`property_id`, `unit_no`, `floor`, `block`, `unit_type`, `status`) VALUES
(1,'A-01-01',1,'A','3 Bedroom','occupied'),
(1,'A-01-02',1,'A','2 Bedroom','occupied'),
(1,'A-02-01',2,'A','Studio','vacant'),
(1,'B-01-01',1,'B','3 Bedroom','occupied'),
(1,'B-02-01',2,'B','2 Bedroom','vacant');

-- Default password for all: "password"
INSERT IGNORE INTO `users` (`property_id`,`unit_id`,`role`,`full_name`,`email`,`phone`,`password_hash`,`status`) VALUES
(1,NULL,'manager','Building Manager','manager@demo.my','0123456780','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','active'),
(1,NULL,'guard','Guard Ahmad','guard@demo.my','0123456781','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','active'),
(1,1,'resident','Ali Hassan','resident@demo.my','0123456782','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','active');

INSERT IGNORE INTO `announcements` (`property_id`,`posted_by`,`title`,`body`,`category`,`is_pinned`) VALUES
(1,1,'Welcome to BuildingOps!','Welcome residents. Register visitors easily, submit complaints, and stay informed.','general',1),
(1,1,'Water Maintenance Notice','Water supply interrupted on 5 Jan 9am–1pm at Block A.','maintenance',0);

SET FOREIGN_KEY_CHECKS = 1;
