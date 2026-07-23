-- ============================================================
-- BuildingOps — Dahua DEPP Integration (scaffold)
-- Run AFTER 000_INSTALL_ALL.sql. Safe to re-run.
-- Stores connection config, registered devices, and an event log.
-- The Dahua wire format (endpoints/auth/payload) is filled in
-- config/dahua.php once the DEPP protocol doc is obtained.
-- ============================================================

CREATE TABLE IF NOT EXISTS `dahua_config` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `base_url` VARCHAR(255) DEFAULT NULL,
  `app_id` VARCHAR(120) DEFAULT NULL,
  `app_key` VARCHAR(255) DEFAULT NULL,
  `app_secret` VARCHAR(255) DEFAULT NULL,
  `webhook_secret` VARCHAR(255) DEFAULT NULL,
  `enabled` TINYINT(1) DEFAULT 0,
  `auto_checkin_anpr` TINYINT(1) DEFAULT 0,
  `auto_open_barrier` TINYINT(1) DEFAULT 0,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_property` (`property_id`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `dahua_devices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `device_sn` VARCHAR(120) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `type` ENUM('access','anpr','intercom','camera','other') DEFAULT 'access',
  `location` VARCHAR(120) DEFAULT NULL,
  `channel` INT DEFAULT 0,
  `active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `idx_property_sn` (`property_id`,`device_sn`),
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_type` (`type`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `dahua_events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `device_id` INT DEFAULT NULL,
  `device_sn` VARCHAR(120) DEFAULT NULL,
  `event_type` ENUM('anpr','access_grant','access_deny','door_open','alarm','other') DEFAULT 'other',
  `plate_no` VARCHAR(20) DEFAULT NULL,
  `card_no` VARCHAR(60) DEFAULT NULL,
  `person_name` VARCHAR(120) DEFAULT NULL,
  `direction` ENUM('in','out','unknown') DEFAULT 'unknown',
  `event_time` DATETIME DEFAULT NULL,
  `matched_visitor_id` INT DEFAULT NULL,
  `action_taken` VARCHAR(60) DEFAULT NULL,
  `raw_json` MEDIUMTEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_plate_no` (`plate_no`),
  INDEX `idx_event_time` (`event_time`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`device_id`) REFERENCES `dahua_devices`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`matched_visitor_id`) REFERENCES `visitors`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
