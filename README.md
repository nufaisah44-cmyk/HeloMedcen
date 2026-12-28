# HaloMedcen

Prototipe website telekonsultasi Medical Center ITS untuk mahasiswa Teknologi Kedokteran. Mahasiswa dapat memilih dokter atau psikolog, berkonsultasi lewat WhatsApp, menerima resep dan surat izin sakit ber-QR, membayar tagihan, serta melacak pengiriman obat.

> **Prototipe, bukan layanan resmi.** Pembayaran, pengiriman pesan, nomor rekening, dan data tenaga kesehatan di repository ini adalah simulasi atau contoh. Jangan gunakan untuk pelayanan medis sungguhan. Dalam keadaan darurat, hubungi 119 / 112 atau datang ke IGD terdekat.

![Halaman depan HaloMedcen](docs/screenshots/beranda.jpg)

## Fitur

**Mahasiswa**
- Daftar dengan NRP Teknologi Kedokteran (`5049XXXXXX`), status BPJS, tinggi dan berat badan, serta obat yang dikonsumsi
- Memilih Poli Umum atau Poli Psikologi, lalu sesi dan tenaga kesehatannya
- Triase gejala otomatis untuk Poli Umum
- Konsultasi lewat chat atau video call WhatsApp, maksimal 15 menit, dengan pengingat 3 menit sebelum habis
- Mengunduh surat izin sakit PDF dengan QR yang dapat diverifikasi
- Melihat tagihan, membayar (simulasi), dan memilih obat diantar atau diambil sendiri

**Dokter dan psikolog**
- Mendaftar sendiri, lalu diverifikasi admin
- Melihat antrean pasien dan memulai konsultasi
- Mengisi hasil konsultasi, resep (khusus dokter), dan surat izin sakit

**Admin**
- Mengatur sesi, tenaga kesehatan, serta daftar dan harga obat
- Memantau tagihan dan memperbarui status pengiriman obat
- Tidak melihat keluhan dan diagnosis pasien

## Tangkapan layar

Semua nama, NRP, alamat, dan nomor telepon pada gambar adalah data fiktif.

| Jadwal dan kuota dokter | Triase gejala |
|---|---|
| ![Jadwal Poli Umum](docs/screenshots/jadwal.jpg) | ![Form keluhan dan hasil triase](docs/screenshots/triase.jpg) |

| Konsultasi berlangsung | Antrean pasien dokter |
|---|---|
| ![Hitung mundur konsultasi](docs/screenshots/konsultasi.jpg) | ![Halaman antrean dokter](docs/screenshots/antrean-dokter.jpg) |

| Pengiriman obat (admin) |
|---|
| ![Halaman pengiriman obat](docs/screenshots/pengiriman-admin.jpg) |

## Alur konsultasi

1. Mahasiswa masuk, lalu memilih poli, sesi, dan dokter atau psikolog. Satu sesi diisi 3 tenaga kesehatan, masing-masing maksimal 10 pasien.
2. Mahasiswa mengisi keluhan. Untuk Poli Umum, gejala yang dicentang menentukan kategori triase:

   | Kategori | Tindakan |
   |---|---|
   | 🟢 Hijau (ringan) | Boleh chat atau video call |
   | 🟡 Kuning (sedang) | Wajib video call |
   | 🔴 Merah (berat) | Tidak bisa booking; diarahkan segera ke Medical Center atau IGD |

3. Dokter memulai konsultasi, lalu mengisi hasil, resep, dan surat izin bila diperlukan.
4. Tagihan dibuat otomatis. Peserta BPJS gratis; peserta non-BPJS membayar biaya sesi dan obat.
5. Surat izin peserta non-BPJS dapat diunduh setelah tagihan lunas.

Triase hanya membantu pemilahan awal dan bukan diagnosis. Keputusan tetap di tangan dokter.

## Teknologi

- PHP 8 tanpa framework, dengan PDO
- MySQL / MariaDB
- HTML, CSS, dan JavaScript
- [html2pdf.js](https://github.com/eKoopmans/html2pdf.js) untuk PDF, [QRCode.js](https://github.com/davidshimjs/qrcodejs) untuk QR, dan font Plus Jakarta Sans (dimuat dari internet)

## Menjalankan di komputer sendiri

Yang dibutuhkan: [XAMPP](https://www.apachefriends.org/) dengan PHP 8, dan koneksi internet untuk font, PDF, serta QR.

1. Klik **Code → Download ZIP** di halaman repository ini, lalu ekstrak.
2. Ubah nama folder hasil ekstrak menjadi **`helomedcen`** dan pindahkan ke folder `htdocs` milik XAMPP. Pastikan `index.php` berada langsung di `htdocs/helomedcen/`. Nama folder harus sama persis, karena dipakai sebagai alamat website.
3. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
4. Buka <http://localhost/phpmyadmin>, pilih tab **Import**, lalu impor `database/helomedcen.sql`. Database `helomedcen` dibuat otomatis.

   ⚠️ Mengimpor ulang file ini menghapus semua data di database `helomedcen`.
5. Buka <http://localhost/helomedcen/setup/seed.php> satu kali untuk mengisi akun, obat, dan jadwal contoh.
6. Buka <http://localhost/helomedcen>.

File `database/update-v3.sql` sampai `update-v5.sql` hanya untuk memperbarui database versi lama. Instalasi baru tidak memerlukannya.

### Akun demo

| Peran | Username | Kata sandi |
|---|---|---|
| Admin | `admin` | `admin123` |
| Dokter umum | `dr.andi`, `dr.sari`, `dr.budi` | `dokter123` |
| Psikolog | `psi.rina`, `psi.dimas`, `psi.maya` | `dokter123` |
| Mahasiswa BPJS | `5049231001` | `mahasiswa123` |
| Mahasiswa non-BPJS | `5049231002` | `mahasiswa123` |

Akun ini hanya untuk demo di komputer lokal. Jadwal contoh berlaku 7 hari sejak langkah 5; setelah itu, tambahkan sesi lewat menu **Admin → Sesi**.

### Mencoba alurnya

1. Masuk sebagai mahasiswa non-BPJS dan booking dr. Andi di Poli Umum.
2. Di jendela Incognito, masuk sebagai `dr.andi`, klik **Tangani**, lalu mulai dan selesaikan konsultasi.
3. Kembali ke akun mahasiswa, bayar tagihannya, lalu unduh surat izin.

Kode reset kata sandi dan pesan WhatsApp/email tidak benar-benar dikirim. Isinya tampil di `/kotak-pesan.php`.

## Pengaturan

Sebagian besar aturan ada di `config/config.php`:

| Pengaturan | Konstanta |
|---|---|
| Koneksi database dan alamat website | `DB_*`, `BASE_PATH`, `APP_URL` |
| Durasi konsultasi dan waktu pengingat (detik) | `DURASI_KONSULTASI_DETIK`, `NOTIF_SEBELUM_DETIK` |
| Jumlah dokter per sesi dan kuota pasien | `DOKTER_PER_SESI`, `KUOTA_PER_DOKTER` |
| Lama maksimal surat izin (hari) | `MAKS_HARI_IZIN` |
| Pembayaran otomatis (simulasi) atau dikonfirmasi admin | `PAYMENT_MODE` |
| Pesan demo atau dikirim sungguhan | `NOTIF_MODE` |

Daftar gejala dan kategori triase ada di `includes/triase.php`.

## Struktur folder

```text
admin/       Halaman admin
api/         Status konsultasi untuk pengingat waktu
assets/      CSS, JavaScript, dan ilustrasi
config/      Konfigurasi aplikasi
database/    Struktur database
docs/        Tangkapan layar
dokter/      Halaman dokter dan psikolog
includes/    Fungsi bersama, triase, pembayaran, dan pengiriman
mahasiswa/   Halaman mahasiswa
setup/       Pengisi data contoh
```

## Batasan

- Pembayaran masih simulasi dan belum terhubung ke payment gateway.
- Pengingat waktu hanya muncul selama halaman HaloMedcen terbuka.
- QR membuktikan bahwa surat tercatat di sistem, bukan tanda tangan elektronik tersertifikasi.
- Sebelum dipasang di internet: ganti semua kata sandi, hapus folder `setup/`, tutup akses `kotak-pesan.php`, dan aktifkan HTTPS.

## Hak cipta

© 2026 Tim HaloMedcen. Hak cipta dilindungi. Lihat [LICENSE](LICENSE).
