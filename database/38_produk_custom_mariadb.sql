-- 38_produk_custom_mariadb.sql - isi sama dengan 38_produk_custom.sql,
-- tanpa DELIMITER. Khusus MariaDB 10.3+. Aman dijalankan berulang.
SET NAMES utf8mb4;
ALTER TABLE products ADD COLUMN IF NOT EXISTS is_custom TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE products ADD COLUMN IF NOT EXISTS pertanyaan TEXT NULL;
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS jawaban TEXT NULL;
