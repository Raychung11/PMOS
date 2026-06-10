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
  `work_permit_ref` VARCHAR(100) COMMENT 'Contractor: work permit reference',
  `tools_carried` TEXT COMMENT 'Contractor: tools/items brought in',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_property_id` (`property_id`),
  INDEX `idx_resident_user_id` (`resident_user_id`),
  INDEX `idx_visit_date` (`visit_date`),
  INDEX `idx_status` (`status`),
  INDEX `idx_approval_code` (`approval_code`),
  INDEX `idx_qr_token` (`qr_token`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`resident_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`unit_id`) REFERENCES `units`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
  INDEX `idx_id_no` (`id_no`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `visitor_attachments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `visitor_id` INT NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(30),
  `label` VARCHAR(80),
  `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`visitor_id`) REFERENCES `visitors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
