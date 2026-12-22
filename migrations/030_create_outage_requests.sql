-- Migration: Power outage requests (Αίτηση Διακοπής)
-- Date: 2026-12-22

CREATE TABLE IF NOT EXISTS `outage_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `business_name` VARCHAR(255) NOT NULL,
    `business_address` VARCHAR(255) NOT NULL,
    `supply_number` VARCHAR(100) NOT NULL,
    `request_date` DATE NOT NULL,
    `date_from` DATE NOT NULL,
    `time_from` TIME NOT NULL,
    `date_to` DATE NOT NULL,
    `time_to` TIME NOT NULL,
    `comments` TEXT NULL,
    `reason` TEXT NOT NULL,
    `recipient_email` VARCHAR(255) NOT NULL,
    `sent_at` DATETIME NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
