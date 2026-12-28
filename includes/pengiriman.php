<?php
// =====================================================================
//  Alur & status pengiriman obat
// =====================================================================

// Urutan langkah per metode
const LANGKAH_KIRIM = [
    'diproses' => ['Pesanan obat diterima apotek', '🧾'],
    'dikemas'  => ['Obat disiapkan & dikemas', '📦'],
    'dikirim'  => ['Dalam perjalanan ke alamat Anda', '🛵'],
    'diterima' => ['Obat sudah diterima', '✅'],
];
const LANGKAH_AMBIL = [
    'diproses'     => ['Pesanan obat diterima apotek', '🧾'],
    'siap_diambil' => ['Siap diambil di apotek Medical Center', '🏥'],
    'diterima'     => ['Obat sudah diambil', '✅'],
];

function langkah_pengiriman(string $metode): array
{
    return $metode === 'kirim' ? LANGKAH_KIRIM : LANGKAH_AMBIL;
}

/** Status berikutnya, atau null jika sudah selesai. */
function status_berikutnya(string $metode, string $status): ?string
{
    $keys = array_keys(langkah_pengiriman($metode));
    $i = array_search($status, $keys, true);
    return ($i !== false && isset($keys[$i + 1])) ? $keys[$i + 1] : null;
}

function pengiriman_label(string $metode, string $status): string
{
    return langkah_pengiriman($metode)[$status][0] ?? $status;
}

function pengiriman_badge(string $metode, string $status): string
{
    $cls = $status === 'diterima' ? 'selesai' : ($status === 'diproses' ? 'menunggu' : 'berlangsung');
    return '<span class="badge badge-' . $cls . '">' . e(($metode === 'kirim' ? '🛵 ' : '🏥 ') . pengiriman_label($metode, $status)) . '</span>';
}

/** Ubah status + catat riwayat + kabari pasien via WhatsApp. */
function pengiriman_ubah_status(int $pengirimanId, string $status, string $keterangan = ''): void
{
    $pdo = db();
    $pdo->prepare('UPDATE pengiriman SET status = ?, updated_at = ? WHERE id = ?')->execute([$status, now(), $pengirimanId]);
    $pdo->prepare('INSERT INTO pengiriman_log (pengiriman_id, status, keterangan, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$pengirimanId, $status, $keterangan ?: null, now()]);

    $st = $pdo->prepare('SELECT p.*, k.kode_booking, m.nama, m.no_wa FROM pengiriman p
                         JOIN konsultasi k ON k.id = p.konsultasi_id JOIN users m ON m.id = k.mahasiswa_id WHERE p.id = ?');
    $st->execute([$pengirimanId]);
    if ($p = $st->fetch()) {
        $pesan = "HaloMedcen: Halo {$p['nama']}, status obat untuk konsultasi {$p['kode_booking']}: "
               . pengiriman_label($p['metode'], $status) . '.'
               . ($status === 'dikirim' && $p['kurir'] ? " Kurir: {$p['kurir']}" . ($p['no_resi'] ? ", resi/kontak: {$p['no_resi']}" : '') . '.' : '')
               . ($keterangan ? " Catatan: $keterangan" : '');
        kirim_wa($p['no_wa'], $pesan);
    }
}
