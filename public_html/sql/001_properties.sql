CREATE TABLE IF NOT EXISTS `properties` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `address` TEXT,
  `state` VARCHAR(80),
  `property_code` VARCHAR(20) UNIQUE,
  `total_units` INT DEFAULT 0,
  `logo_path` VARCHAR(255),
  `status` ENUM('active','inactive') DEFAULT 'active',
  `openai_api_key` VARCHAR(255) DEFAULT NULL COMMENT 'Per-property OpenAI API key for future AI features',
  `whatsapp_token` VARCHAR(255) DEFAULT NULL COMMENT 'WhatsApp Business API token',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_property_code` (`property_code`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `properties` (`name`, `address`, `state`, `property_code`, `total_units`, `status`)
VALUES ('Demo Residences', '123 Jalan Demo, Petaling Jaya', 'Selangor', 'DEMO01', 100, 'active');
