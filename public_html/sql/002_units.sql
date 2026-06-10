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
  INDEX `idx_unit_no` (`unit_no`),
  FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `units` (`property_id`, `unit_no`, `floor`, `block`, `unit_type`, `status`)
VALUES
(1, 'A-01-01', 1, 'A', '3 Bedroom', 'occupied'),
(1, 'A-01-02', 1, 'A', '2 Bedroom', 'occupied'),
(1, 'B-02-01', 2, 'B', '3 Bedroom', 'vacant'),
(1, 'B-03-01', 3, 'B', 'Studio', 'occupied');
