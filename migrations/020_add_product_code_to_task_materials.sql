-- Add product_code column to task_materials for reliable aggregation across delivery notes
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'task_materials'
      AND COLUMN_NAME = 'product_code'
);

SET @sql := IF(
    @col_exists = 0,
    'ALTER TABLE `task_materials` ADD COLUMN `product_code` VARCHAR(80) NULL DEFAULT NULL AFTER `catalog_material_id`, ADD INDEX `idx_tm_product_code` (`product_code`)',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
