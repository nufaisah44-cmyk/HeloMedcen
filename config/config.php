<?php
// =====================================================================
//  Konfigurasi HaloMedcen — sesuaikan bagian ini saja
// =====================================================================

// Koneksi database (default XAMPP: user root, password kosong)
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'helomedcen');
define('DB_USER', 'root');
define('DB_PASS', '');

// Nama folder proyek di dalam htdocs. Jika diakses http://localhost/helomedcen
// maka isinya '/helomedcen'. Jika di-hosting di root domain, isi ''.
define('BASE_PATH', '/helomedcen');

// URL publik lengkap (dipakai di QR code). Kosongkan '' agar otomatis
// mengikuti alamat yang sedang dibuka (localhost / IP LAN / domain).
// Contoh setelah online: 'https://halomedcen.example.com'
define('APP_URL', '');

define('APP_NAME', 'HaloMedcen');
define('NRP_PATTERN', '/^5049\d{6}$/');   // hanya mahasiswa Teknologi Kedokteran

// Durasi sesi konsultasi & pengingat (dalam DETIK).
// Aturan: sesi maksimal 15 menit, pengingat 3 menit sebelum habis.
// (Mode demo cepat: ubah ke 60 dan 30.)
define('DURASI_KONSULTASI_DETIK', 900);   // 15 menit
define('NOTIF_SEBELUM_DETIK', 180);      // 3 menit

define('MAKS_HARI_IZIN', 7);
define('DOKTER_PER_SESI', 3);        // satu sesi = 3 dokter dari poli yang sama
define('KUOTA_PER_DOKTER', 10);      // satu dokter maksimal 10 pasien per sesi

// Dokter yang mendaftar sendiri harus diverifikasi admin sebelum bisa dijadwalkan
// & menerbitkan surat. Ubah ke false bila ingin langsung aktif (mis. saat demo).
define('DOKTER_PERLU_VERIFIKASI', true);

// Email ITS
define('EMAIL_DOMAIN_MHS', 'student.its.ac.id');             // email mahasiswa = NRP@student.its.ac.id
define('EMAIL_STAF_PATTERN', '/@([a-z0-9-]+\.)*its\.ac\.id$/i'); // email dokter/staf harus berdomain its.ac.id

// Pengiriman pesan (kode reset kata sandi & kabar pengiriman obat)
//  'demo' = pesan TIDAK benar-benar dikirim, hanya disimpan di menu "Kotak Pesan (demo)"
//  'live' = WhatsApp dikirim lewat gateway Fonnte & email lewat fungsi mail() PHP
define('NOTIF_MODE', 'demo');
define('FONNTE_TOKEN', '');                       // token dari fonnte.com (wajib untuk WA mode live)
define('MAIL_FROM', 'no-reply@halomedcen.its.ac.id');
define('RESET_BERLAKU_MENIT', 10);                // masa berlaku kode reset kata sandi

// Info darurat (tampil ke pasien)
define('MC_TELEPON', '(031) 0000-0000');          // GANTI dengan nomor Medical Center ITS
define('MC_LOKASI', 'Medical Center ITS, Kampus ITS Sukolilo');

// Cara konfirmasi pembayaran
//  'otomatis' = pasien membayar di halaman gateway (versi demo: simulasi) → tagihan langsung LUNAS
//               & surat izin terbuka tanpa menunggu admin
//  'manual'   = pasien bayar lalu admin menekan "Tandai lunas" di menu Tagihan
define('PAYMENT_MODE', 'otomatis');
define('BAYAR_BATAS_MENIT', 15);                  // batas waktu tampil di halaman gateway

// Pembayaran pasien non-BPJS
// QRIS: simpan gambar QRIS asli Medical Center di assets/img/qris.png
// (jika belum ada, halaman menampilkan QR CONTOH khusus demo).
define('QRIS_NAMA_MERCHANT', 'MEDICAL CENTER ITS');
const REKENING_PEMBAYARAN = [                     // GANTI dengan rekening resmi
    ['bank' => 'Bank Mandiri', 'nomor' => '1400000000000', 'atas_nama' => 'Medical Center ITS'],
    ['bank' => 'BNI',          'nomor' => '0000000000',    'atas_nama' => 'Medical Center ITS'],
];
define('INFO_PEMBAYARAN', 'Bayar lewat QRIS atau transfer ke rekening di atas, lalu tunjukkan bukti bayar dan kode booking ke kasir/admin Medical Center ITS. Status tagihan diperbarui admin setelah pembayaran diterima.');

// Identitas pada kop surat
define('INSTANSI', 'MEDICAL CENTER');
define('INSTANSI_SUB', 'INSTITUT TEKNOLOGI SEPULUH NOPEMBER');
define('INSTANSI_ALAMAT', 'Kampus ITS Sukolilo, Surabaya 60111');
define('KOTA_SURAT', 'Surabaya');
define('PRODI', 'Teknologi Kedokteran');

date_default_timezone_set('Asia/Jakarta');
