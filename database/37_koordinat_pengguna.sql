-- =============================================================================
--  37_koordinat_pengguna.sql
--
--  Titik peta di profil akun (pembeli). Sebelumnya hanya alamat teks dan
--  wilayah yang tersimpan, jadi titik yang dipilih di peta hilang setelah
--  disimpan dan halaman menebak ulang dari alamat (bisa meleset jauh).
--
--  Untuk MySQL 8 / MariaDB. Aman dijalankan berulang. CADANGKAN DULU.
--  Klien SQL tanpa dukungan DELIMITER: pakai 37_koordinat_pengguna_mariadb.sql.
-- =============================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS _kolom37;
DELIMITER $$
CREATE PROCEDURE _kolom37(IN t VARCHAR(64), IN c VARCHAR(64), IN def TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
    SET @q = CONCAT('ALTER TABLE `', t, '` ADD COLUMN `', c, '` ', def);
    PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
  END IF;
END$$
DELIMITER ;

CALL _kolom37('users', 'latitude',  'DECIMAL(10,7) NULL');
CALL _kolom37('users', 'longitude', 'DECIMAL(10,7) NULL');

DROP PROCEDURE IF EXISTS _kolom37;
