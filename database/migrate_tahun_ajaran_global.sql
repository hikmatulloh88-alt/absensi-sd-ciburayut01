-- Tahun Ajaran Global: izinkan satu tahun memiliki Gasal dan Genap.
-- Jalankan sekali pada database lama.
SET @idx := (SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tahun_ajaran' AND NON_UNIQUE=0 AND INDEX_NAME<>'PRIMARY' AND COLUMN_NAME='tahun_ajaran' LIMIT 1);
SET @sql := IF(@idx IS NULL, 'SELECT 1', CONCAT('ALTER TABLE tahun_ajaran DROP INDEX `', @idx, '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
ALTER TABLE tahun_ajaran ADD UNIQUE KEY uq_tahun_semester (tahun_ajaran, semester);
