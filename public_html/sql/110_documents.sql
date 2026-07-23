-- ============================================================
-- BuildingOps — Document Library
-- Run AFTER 000_INSTALL_ALL.sql. Safe to re-run.
-- ============================================================

CREATE TABLE IF NOT EXISTS `documents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `category` ENUM('bylaws','financial','minutes','notice','form','other') DEFAULT 'other',
  `file_path` VARCHAR(255) NOT NULL,
  `file_name` VARCHAR(200) NOT NULL,
  `file_type` VARCHAR(20),
  `file_size` INT DEFAULT 0,
  `visibility` ENUM('managers','all') DEFAULT 'all',
  `uploaded_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_category` (`category`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
