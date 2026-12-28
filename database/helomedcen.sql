-- =====================================================================
--  HaloMedcen v3 — skema database (MySQL / MariaDB XAMPP)
--  Sudah memakai v2? Cukup jalankan database/update-v3.sql (data tidak hilang).
--  Cara pakai: phpMyAdmin > tab "Import" > pilih file ini > "Import"
--  PERHATIAN: file ini MENGHAPUS tabel lama beserta isinya, lalu membuat ulang.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS helomedcen
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE helomedcen;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS outbox, password_resets, pengiriman_log, pengiriman,
                     tagihan, surat_izin, resep, obat, konsultasi, sesi_dokter, sesi,
                     dokter_profil, mahasiswa_profil, poli, users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. users : akun login (mahasiswa / dokter / admin)
CREATE TABLE users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role           ENUM('mahasiswa','dokter','admin') NOT NULL,
  username       VARCHAR(50)  NOT NULL,          -- NRP untuk mahasiswa
  nama           VARCHAR(120) NOT NULL,
  email          VARCHAR(120) NULL,
  no_wa          VARCHAR(20)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  aktif          TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_username (username),
  CONSTRAINT chk_nrp_tekdok CHECK (role <> 'mahasiswa' OR username REGEXP '^5049[0-9]{6}$')
) ENGINE=InnoDB;

-- 2. poli : layanan Medical Center (Poli Umum, Poli Psikologi) + tarif non-BPJS
CREATE TABLE poli (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode        VARCHAR(20)  NOT NULL,
  nama        VARCHAR(60)  NOT NULL,
  deskripsi   VARCHAR(255) NOT NULL,
  biaya_sesi  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Rupiah, untuk pasien non-BPJS',
  urutan      TINYINT      NOT NULL DEFAULT 0,
  UNIQUE KEY uq_kode (kode)
) ENGINE=InnoDB;

-- 3. mahasiswa_profil : data kesehatan & BPJS pasien
CREATE TABLE mahasiswa_profil (
  user_id          INT UNSIGNED PRIMARY KEY,
  bpjs             TINYINT(1)   NOT NULL DEFAULT 0,
  no_bpjs          VARCHAR(13)  NULL,
  tinggi_cm        SMALLINT UNSIGNED NOT NULL,
  berat_kg         DECIMAL(5,1) NOT NULL,
  obat_dikonsumsi  TEXT NULL,
  alamat           TEXT NULL COMMENT 'Alamat default pengiriman obat',
  updated_at       DATETIME NULL,
  CONSTRAINT fk_mp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. dokter_profil : poli, pendidikan & pengalaman (tampil di beranda)
CREATE TABLE dokter_profil (
  user_id        INT UNSIGNED PRIMARY KEY,
  poli_id        INT UNSIGNED NOT NULL,
  profesi        VARCHAR(60)  NOT NULL COMMENT 'Dokter Umum / Psikolog Klinis',
  no_sip         VARCHAR(60)  NULL COMMENT 'SIP dokter / SIPP psikolog',
  pendidikan     TEXT NULL COMMENT 'Satu riwayat per baris',
  pengalaman     TEXT NULL COMMENT 'Satu riwayat per baris',
  bio            VARCHAR(255) NULL,
  terverifikasi  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Diverifikasi admin (cek SIP/SIPP)',
  CONSTRAINT fk_dp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_dp_poli FOREIGN KEY (poli_id) REFERENCES poli(id)
) ENGINE=InnoDB;

-- 5. sesi : jadwal per poli; kuota = jumlah dokter x kuota_per_dokter
CREATE TABLE sesi (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poli_id           INT UNSIGNED NOT NULL,
  tanggal           DATE NOT NULL,
  jam_mulai         TIME NOT NULL,
  jam_selesai       TIME NOT NULL,
  kuota_per_dokter  TINYINT UNSIGNED NOT NULL DEFAULT 10,
  keterangan        VARCHAR(150) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tanggal (tanggal),
  CONSTRAINT fk_sesi_poli FOREIGN KEY (poli_id) REFERENCES poli(id),
  CONSTRAINT chk_jam   CHECK (jam_selesai > jam_mulai),
  CONSTRAINT chk_kuota CHECK (kuota_per_dokter > 0)
) ENGINE=InnoDB;

-- 6. sesi_dokter : 3 dokter per sesi
CREATE TABLE sesi_dokter (
  sesi_id    INT UNSIGNED NOT NULL,
  dokter_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (sesi_id, dokter_id),
  CONSTRAINT fk_sd_sesi   FOREIGN KEY (sesi_id)   REFERENCES sesi(id)  ON DELETE CASCADE,
  CONSTRAINT fk_sd_dokter FOREIGN KEY (dokter_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- 7. konsultasi : booking + hasil triase + snapshot data kesehatan saat booking
CREATE TABLE konsultasi (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_booking     CHAR(8) NOT NULL,
  mahasiswa_id     INT UNSIGNED NOT NULL,
  sesi_id          INT UNSIGNED NOT NULL,
  dokter_id        INT UNSIGNED NOT NULL,
  metode           ENUM('chat','video_call') NOT NULL,
  triase           ENUM('hijau','kuning') NULL COMMENT 'Poli Umum saja; merah tidak boleh booking; NULL = Poli Psikologi',
  gejala           TEXT NULL COMMENT 'Kode gejala triase, dipisah koma',
  keluhan          TEXT NOT NULL,
  tinggi_cm        SMALLINT UNSIGNED NOT NULL,
  berat_kg         DECIMAL(5,1) NOT NULL,
  obat_dikonsumsi  TEXT NULL,
  bpjs             TINYINT(1) NOT NULL,
  status           ENUM('menunggu','berlangsung','selesai','batal') NOT NULL DEFAULT 'menunggu',
  mulai_at         DATETIME NULL,
  selesai_at       DATETIME NULL,
  diagnosis        VARCHAR(255) NULL,
  catatan_dokter   TEXT NULL,
  tindak_lanjut    ENUM('online','kunjungan_fisik') NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kode (kode_booking),
  KEY idx_status (status),
  CONSTRAINT fk_k_mhs    FOREIGN KEY (mahasiswa_id) REFERENCES users(id),
  CONSTRAINT fk_k_sesi   FOREIGN KEY (sesi_id)      REFERENCES sesi(id),
  CONSTRAINT fk_k_dokter FOREIGN KEY (dokter_id)    REFERENCES users(id)
) ENGINE=InnoDB;

-- 8. obat : daftar obat & harga (untuk tagihan non-BPJS)
CREATE TABLE obat (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama    VARCHAR(120) NOT NULL,
  satuan  VARCHAR(30)  NOT NULL DEFAULT 'tablet',
  harga   INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Rupiah per satuan',
  aktif   TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uq_nama (nama)
) ENGINE=InnoDB;

-- 9. resep : obat yang diberikan (harga disalin saat resep dibuat)
CREATE TABLE resep (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  konsultasi_id  INT UNSIGNED NOT NULL,
  obat_id        INT UNSIGNED NULL,
  nama_obat      VARCHAR(120) NOT NULL,
  jumlah         SMALLINT UNSIGNED NOT NULL,
  satuan         VARCHAR(30)  NOT NULL,
  harga_satuan   INT UNSIGNED NOT NULL DEFAULT 0,
  dosis          VARCHAR(60)  NULL,
  aturan_pakai   VARCHAR(120) NULL,
  CONSTRAINT fk_r_k    FOREIGN KEY (konsultasi_id) REFERENCES konsultasi(id) ON DELETE CASCADE,
  CONSTRAINT fk_r_obat FOREIGN KEY (obat_id) REFERENCES obat(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 10. surat_izin : surat keterangan sakit + kode verifikasi QR
CREATE TABLE surat_izin (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  konsultasi_id    INT UNSIGNED NOT NULL,
  nomor_surat      VARCHAR(60) NOT NULL,
  kode_verifikasi  CHAR(32)    NOT NULL,
  tgl_mulai        DATE NOT NULL,
  tgl_selesai      DATE NOT NULL,
  lama_hari        TINYINT UNSIGNED NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_konsultasi (konsultasi_id),
  UNIQUE KEY uq_nomor (nomor_surat),
  UNIQUE KEY uq_kode_verif (kode_verifikasi),
  CONSTRAINT fk_s_k FOREIGN KEY (konsultasi_id) REFERENCES konsultasi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 11. tagihan : dibuat saat konsultasi selesai. BPJS = gratis.
CREATE TABLE tagihan (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  konsultasi_id  INT UNSIGNED NOT NULL,
  bpjs           TINYINT(1)   NOT NULL,
  biaya_sesi     INT UNSIGNED NOT NULL DEFAULT 0,
  biaya_obat     INT UNSIGNED NOT NULL DEFAULT 0,
  total          INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Yang harus dibayar (0 jika BPJS)',
  status         ENUM('gratis','belum_bayar','lunas') NOT NULL,
  metode_bayar   VARCHAR(30) NULL COMMENT 'qris / transfer / admin',
  ref_bayar      VARCHAR(60) NULL COMMENT 'ID transaksi dari gateway',
  dibayar_at     DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tagihan_k (konsultasi_id),
  CONSTRAINT fk_t_k FOREIGN KEY (konsultasi_id) REFERENCES konsultasi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 12. pengiriman : obat diantar ke alamat pasien atau diambil di apotek MC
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

-- 13. pengiriman_log : riwayat status untuk tracker
CREATE TABLE pengiriman_log (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pengiriman_id  INT UNSIGNED NOT NULL,
  status         VARCHAR(20) NOT NULL,
  keterangan     VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pl (pengiriman_id),
  CONSTRAINT fk_pl_p FOREIGN KEY (pengiriman_id) REFERENCES pengiriman(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 14. password_resets : kode OTP lupa kata sandi (disimpan dalam bentuk hash)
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

-- 15. outbox : catatan semua pesan WA/email (mode demo: tidak benar-benar dikirim)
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

-- Data layanan (tarif silakan disesuaikan)
INSERT INTO poli (kode, nama, deskripsi, biaya_sesi, urutan) VALUES
('umum', 'Poli Umum', 'Pemeriksaan keluhan kesehatan umum seperti demam, batuk, pilek, maag, diare, dan nyeri.', 50000, 1),
('psikologi', 'Poli Psikologi', 'Konseling dengan psikolog untuk stres, kecemasan, gangguan tidur, dan masalah emosional.', 75000, 2);

-- Akun, profil dokter, obat, dan jadwal contoh dibuat oleh setup/seed.php
