-- =============================================================================
--  35_referral_layanan_kuota_catatan_mariadb.sql
--
--  Isi sama dengan 35_referral_layanan_kuota_catatan.sql, tapi tanpa
--  DELIMITER/prosedur - untuk klien SQL yang tidak mengenal DELIMITER.
--  Khusus MariaDB 10.3+ (memakai IF NOT EXISTS). Aman dijalankan berulang.
--  Jalankan SELURUH isi file, bukan sebagian. CADANGKAN DULU.
-- =============================================================================

SET NAMES utf8mb4;

-- 1. Referral
ALTER TABLE users ADD COLUMN IF NOT EXISTS kode_referral VARCHAR(12) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS diajak_oleh INT UNSIGNED NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_referral ON users (kode_referral);

ALTER TABLE vouchers ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED NULL AFTER store_id;
CREATE INDEX IF NOT EXISTS ix_voucher_user ON vouchers (user_id);

CREATE TABLE IF NOT EXISTS referral (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengajak_id         INT UNSIGNED NOT NULL,
  teman_id            INT UNSIGNED NOT NULL,
  status              ENUM('daftar','selesai') NOT NULL DEFAULT 'daftar',
  voucher_teman_id    INT UNSIGNED NULL,
  voucher_pengajak_id INT UNSIGNED NULL,
  order_id            BIGINT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  selesai_at          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_referral_teman (teman_id),
  KEY ix_referral_pengajak (pengajak_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Jangkauan layanan toko (0 = hanya kecamatan toko sendiri)
ALTER TABLE stores ADD COLUMN IF NOT EXISTS layani_kota TINYINT(1) NOT NULL DEFAULT 1;

-- 3. Batas pesanan per hari
ALTER TABLE stores ADD COLUMN IF NOT EXISTS maks_pesanan_harian SMALLINT UNSIGNED NULL;

-- 4. Catatan & gambar dari pembeli
ALTER TABLE orders ADD COLUMN IF NOT EXISTS catatan_pembeli TEXT NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS catatan_gambar VARCHAR(80) NULL;
