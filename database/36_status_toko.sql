-- =============================================================================
--  36_status_toko.sql
--
--  Status persetujuan toko yang terpisah dari sekadar aktif/nonaktif:
--    menunggu  - toko baru, belum diperiksa admin
--    aktif     - disetujui, tampil & bisa berjualan
--    ditolak   - pengajuan ditolak (dengan alasan); penjual bisa memperbaiki
--                lalu mengajukan ulang
--    nonaktif  - pernah aktif, dinonaktifkan admin (dengan alasan)
--
--  stores.is_active tetap dipakai seluruh aplikasi untuk tampil/tidaknya
--  toko, dan selalu = (status = 'aktif').
--
--  Untuk MySQL 8 / MariaDB. Aman dijalankan berulang. CADANGKAN DULU.
-- =============================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS _kolom36;
DELIMITER $$
CREATE PROCEDURE _kolom36(IN t VARCHAR(64), IN c VARCHAR(64), IN def TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
    SET @q = CONCAT('ALTER TABLE `', t, '` ADD COLUMN `', c, '` ', def);
    PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
    -- Isi awal hanya sekali, saat kolom status baru dibuat.
    IF c = 'status_toko' THEN
      UPDATE stores SET status_toko = 'aktif' WHERE is_active = 1;
      /* Toko nonaktif yang sudah punya produk atau pesanan berarti pernah
         berjualan -> 'nonaktif'. Sisanya belum pernah aktif -> 'menunggu'. */
      UPDATE stores s SET s.status_toko =
        CASE WHEN EXISTS (SELECT 1 FROM products p WHERE p.store_id = s.id)
               OR EXISTS (SELECT 1 FROM orders o WHERE o.store_id = s.id)
             THEN 'nonaktif' ELSE 'menunggu' END
       WHERE s.is_active = 0;
    END IF;
  END IF;
END$$
DELIMITER ;

CALL _kolom36('stores', 'status_toko',   "ENUM('menunggu','aktif','ditolak','nonaktif') NOT NULL DEFAULT 'aktif' AFTER is_active");
CALL _kolom36('stores', 'status_alasan', 'VARCHAR(255) NULL AFTER status_toko');
CALL _kolom36('stores', 'status_at',     'DATETIME NULL AFTER status_alasan');

DROP PROCEDURE IF EXISTS _kolom36;
