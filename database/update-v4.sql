-- =====================================================================
--  HaloMedcen — pembaruan database v3 → v4 (DATA TIDAK HILANG)
--  phpMyAdmin > database "helomedcen" > tab SQL > tempel isi file ini > Go
--  Jalankan SEKALI saja.
-- =====================================================================
USE helomedcen;

-- 1. Email mahasiswa = NRP@student.its.ac.id
UPDATE users SET email = CONCAT(username, '@student.its.ac.id') WHERE role = 'mahasiswa';

-- 2. Alamat default pengiriman obat
ALTER TABLE mahasiswa_profil ADD COLUMN alamat TEXT NULL COMMENT 'Alamat default pengiriman obat' AFTER obat_dikonsumsi;

-- 3. Pengiriman obat + riwayat status (tracker)
CREATE TABLE pengiriman (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  konsultasi_id  INT UNSIGNED NOT NULL,
  metode         ENUM('kirim','ambil') NOT NULL,
  penerima       VARCHAR(120) NULL,
  no_hp          VARCHAR(20)  NULL,
  alamat         TEXT NULL,
  catatan        VARCHAR(255) NULL COMMENT 'Patokan / catatan untuk kurir',
  status         ENUM('diproses','dikemas','dikirim','siap_diambil','diterima') NOT NULL DEFAULT 'diproses',
  kurir          VARCHAR(80) NULL,
  no_resi        VARCHAR(80) NULL COMMENT 'Nomor resi atau kontak kurir',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL,
  UNIQUE KEY uq_peng_k (konsultasi_id),
  CONSTRAINT fk_peng_k FOREIGN KEY (konsultasi_id) REFERENCES konsultasi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE pengiriman_log (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pengiriman_id  INT UNSIGNED NOT NULL,
  status         VARCHAR(20) NOT NULL,
  keterangan     VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pl (pengiriman_id),
  CONSTRAINT fk_pl_p FOREIGN KEY (pengiriman_id) REFERENCES pengiriman(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Lupa kata sandi (kode OTP lewat WA / email)
CREATE TABLE password_resets (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  kanal       ENUM('wa','email') NOT NULL,
  kode_hash   VARCHAR(255) NOT NULL,
  percobaan   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Catatan pesan WA/email
CREATE TABLE outbox (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kanal       ENUM('wa','email') NOT NULL,
  tujuan      VARCHAR(150) NOT NULL,
  subjek      VARCHAR(150) NULL,
  isi         TEXT NOT NULL,
  status      ENUM('demo','terkirim','gagal') NOT NULL,
  keterangan  VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
