-- =====================================================================
--  HaloMedcen — pembaruan database v4 → v5 (DATA TIDAK HILANG)
--  phpMyAdmin > database "helomedcen" > tab SQL > tempel isi file ini > Go
-- =====================================================================
USE helomedcen;

-- Catat cara & referensi pembayaran (pembayaran otomatis lewat gateway / konfirmasi admin)
ALTER TABLE tagihan
  ADD COLUMN metode_bayar VARCHAR(30) NULL COMMENT 'qris / transfer / admin' AFTER status,
  ADD COLUMN ref_bayar    VARCHAR(60) NULL COMMENT 'ID transaksi dari gateway' AFTER metode_bayar;
