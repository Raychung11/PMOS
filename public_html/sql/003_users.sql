CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `property_id` INT NOT NULL,
  `unit_id` INT DEFAULT NULL,
  `role` ENUM('resident','guard','manager','jmb','superadmin') NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(100) UNIQUE,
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

-- Default superadmin (password: Admin@123)
INSERT INTO `users` (`property_id`, `unit_id`, `role`, `full_name`, `email`, `phone`, `password_hash`, `status`)
VALUES
(1, NULL, 'superadmin', 'Super Admin', 'admin@buildingops.my', '0123456789', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active'),
(1, NULL, 'manager', 'Building Manager', 'manager@demo.my', '0123456780', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active'),
(1, NULL, 'guard', 'Guard Ahmad', 'guard@demo.my', '0123456781', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active'),
(1, 1, 'resident', 'Resident Ali', 'resident@demo.my', '0123456782', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active');
-- Default password for all demo accounts: password
