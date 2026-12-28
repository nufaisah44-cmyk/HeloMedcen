<?php
// =====================================================================
//  Pelunasan tagihan — dipakai oleh gateway (otomatis) maupun admin (manual)
// =====================================================================

const METODE_BAYAR_LABEL = [
    'qris'     => 'QRIS',
    'transfer' => 'Transfer bank',
    'admin'    => 'Dikonfirmasi admin',
];

function metode_bayar_label(?string $m): string
{
    return $m ? (METODE_BAYAR_LABEL[$m] ?? $m) : '-';
}

/**
 * Tandai tagihan lunas (hanya jika masih belum_bayar), lalu kabari pasien lewat WA.
 * Mengembalikan true jika status benar-benar berubah.
 */
function tagihan_tandai_lunas(int $tagihanId, string $metode, ?string $ref = null): bool
{
    $pdo = db();
    $st = $pdo->prepare("UPDATE tagihan SET status = 'lunas', metode_bayar = ?, ref_bayar = ?, dibayar_at = ?
                         WHERE id = ? AND status = 'belum_bayar'");
    $st->execute([$metode, $ref, now(), $tagihanId]);
    if (!$st->rowCount()) {
        return false;
    }

    $st = $pdo->prepare('SELECT m.nama, m.no_wa, k.kode_booking, t.total, si.id AS surat_id FROM tagihan t
                         JOIN konsultasi k ON k.id = t.konsultasi_id JOIN users m ON m.id = k.mahasiswa_id
                         LEFT JOIN surat_izin si ON si.konsultasi_id = k.id WHERE t.id = ?');
    $st->execute([$tagihanId]);
    if ($t = $st->fetch()) {
        kirim_wa($t['no_wa'], "HaloMedcen: Halo {$t['nama']}, pembayaran " . rupiah($t['total'])
            . " untuk konsultasi {$t['kode_booking']} via " . metode_bayar_label($metode) . ' BERHASIL'
            . ($ref ? " (ref. {$ref})" : '') . '. Terima kasih!'
            . ($t['surat_id'] ? ' Surat izin sakit Anda kini bisa diunduh di menu Konsultasi Saya.' : ''));
    }
    return true;
}
