-- Migración HU13: soporte de fotografía para productos del catálogo.
-- Ejecutar una sola vez sobre una base de datos ya instalada.
-- Agrega la columna opcional `imagen_url` a la tabla `producto` para almacenar
-- la ruta relativa de la imagen subida por el administrador y reflejarla
-- de inmediato en el catálogo público web.

SET @existe_columna := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'producto'
    AND COLUMN_NAME = 'imagen_url'
);

SET @sql_alter := IF(
  @existe_columna = 0,
  'ALTER TABLE `producto` ADD COLUMN `imagen_url` VARCHAR(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `unidad`',
  'SELECT 1'
);

PREPARE stmt FROM @sql_alter;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
