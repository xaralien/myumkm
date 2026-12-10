-- 37_koordinat_pengguna_mariadb.sql - isi sama dengan 37_koordinat_pengguna.sql,
-- tanpa DELIMITER. Khusus MariaDB 10.3+. Aman dijalankan berulang.
SET NAMES utf8mb4;
ALTER TABLE users ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL;
