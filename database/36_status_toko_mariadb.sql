-- =============================================================================
--  36_status_toko_mariadb.sql
--
--  Isi sama dengan 36_status_toko.sql, tapi tanpa DELIMITER/prosedur.
--  Khusus MariaDB 10.3+. Aman dijalankan berulang.
--  Jalankan SELURUH isi file, bersamaan dengan upload kode persetujuan toko.
--  CADANGKAN DULU.
-- =============================================================================

SET NAMES utf8mb4;

ALTER TABLE stores
  ADD COLUMN IF NOT EXISTS status_toko ENUM('menunggu','aktif','ditolak','nonaktif') NOT NULL DEFAULT 'aktif' AFTER is_active,
  ADD COLUMN IF NOT EXISTS status_alasan VARCHAR(255) NULL AFTER status_toko,
  ADD COLUMN IF NOT EXISTS status_at DATETIME NULL AFTER status_alasan;

/* Isi awal untuk toko lama. Toko yang statusnya pernah diubah lewat aplikasi
   selalu punya status_at, jadi baris itu tidak disentuh saat file ini
   dijalankan ulang. */
UPDATE stores SET status_toko = 'aktif' WHERE status_at IS NULL AND is_active = 1;
UPDATE stores s SET s.status_toko =
  CASE WHEN EXISTS (SELECT 1 FROM products p WHERE p.store_id = s.id)
         OR EXISTS (SELECT 1 FROM orders o WHERE o.store_id = s.id)
       THEN 'nonaktif' ELSE 'menunggu' END
 WHERE s.status_at IS NULL AND s.is_active = 0;
