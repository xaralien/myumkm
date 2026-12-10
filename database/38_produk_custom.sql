-- =============================================================================
--  38_produk_custom.sql
--
--  Produk custom (bunga papan, kue tulisan, sablon, undangan, ...):
--    products.is_custom    toggle di form produk
--    products.pertanyaan   daftar pertanyaan dari penjual (JSON, maks 5),
--                          mis. ["Tulisan di papan", "Dari (nama pengirim)"]
--    order_items.jawaban   jawaban pembeli saat checkout (JSON),
--                          [{"t":"Tulisan di papan","j":"Selamat & Sukses"}]
--
--  Untuk MySQL 8 / MariaDB. Aman dijalankan berulang. CADANGKAN DULU.
--  Klien SQL tanpa dukungan DELIMITER: pakai 38_produk_custom_mariadb.sql.
-- =============================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS _kolom38;
DELIMITER $$
CREATE PROCEDURE _kolom38(IN t VARCHAR(64), IN c VARCHAR(64), IN def TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
    SET @q = CONCAT('ALTER TABLE `', t, '` ADD COLUMN `', c, '` ', def);
    PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
  END IF;
END$$
DELIMITER ;

CALL _kolom38('products',    'is_custom',  'TINYINT(1) NOT NULL DEFAULT 0');
CALL _kolom38('products',    'pertanyaan', 'TEXT NULL');
CALL _kolom38('order_items', 'jawaban',    'TEXT NULL');

DROP PROCEDURE IF EXISTS _kolom38;
