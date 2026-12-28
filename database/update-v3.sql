-- =====================================================================
--  HaloMedcen — pembaruan database v2 → v3 (DATA TIDAK HILANG)
--  phpMyAdmin > pilih database "helomedcen" > tab SQL > tempel isi file ini > Go
--  Jalankan SEKALI saja.
-- =====================================================================
USE helomedcen;

-- 1. Dokter bisa mendaftar sendiri → perlu status verifikasi admin
ALTER TABLE dokter_profil
  ADD COLUMN terverifikasi TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Diverifikasi admin (cek SIP/SIPP)' AFTER bio;
UPDATE dokter_profil SET terverifikasi = 1;   -- dokter yang sudah ada dianggap terverifikasi

-- 2. Poli Psikologi tanpa triase → kolom triase & gejala boleh kosong
ALTER TABLE konsultasi
  MODIFY triase ENUM('hijau','kuning') NULL COMMENT 'Poli Umum saja; merah tidak boleh booking; NULL = Poli Psikologi',
  MODIFY gejala TEXT NULL COMMENT 'Kode gejala triase, dipisah koma';
