<?php
// Dipanggil berkala (tiap 4 detik) oleh assets/js/app.js untuk notifikasi pengingat ke dokter & pasien.
// Mengembalikan konsultasi milik user yang sedang berlangsung beserta sisa detiknya.
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$u = current_user();
if (!$u || !in_array($u['role'], ['mahasiswa', 'dokter'], true)) {
    http_response_code(401);
    echo json_encode(['aktif' => []]);
    exit;
}

$kolom = $u['role'] === 'mahasiswa' ? 'k.mahasiswa_id' : 'k.dokter_id';
$st = db()->prepare("SELECT k.id, k.kode_booking, k.mulai_at, m.nama AS mhs_nama, d.nama AS dokter_nama
                     FROM konsultasi k
                     JOIN users m ON m.id = k.mahasiswa_id
                     JOIN users d ON d.id = k.dokter_id
                     WHERE $kolom = ? AND k.status = 'berlangsung'");
$st->execute([$u['id']]);

$aktif = [];
foreach ($st->fetchAll() as $r) {
    $aktif[] = [
        'id'    => (int)$r['id'],
        'kode'  => $r['kode_booking'],
        'sisa'  => sisa_detik($r['mulai_at']),
        'mulai' => $r['mulai_at'],
        'nama'  => $u['role'] === 'mahasiswa' ? $r['dokter_nama'] : $r['mhs_nama'],
        'url'   => url(($u['role'] === 'mahasiswa' ? 'mahasiswa' : 'dokter') . '/konsultasi.php?id=' . $r['id']),
    ];
}
// Status satu konsultasi (untuk memuat ulang halaman otomatis saat status berubah)
$pantau = null;
if (!empty($_GET['id'])) {
    $st = db()->prepare("SELECT k.status FROM konsultasi k WHERE k.id = ? AND $kolom = ?");
    $st->execute([(int)$_GET['id'], $u['id']]);
    $pantau = $st->fetchColumn() ?: null;
}

echo json_encode([
    'aktif'        => $aktif,
    'notif_detik'  => NOTIF_SEBELUM_DETIK,
    'durasi_detik' => DURASI_KONSULTASI_DETIK,
    'status'       => $pantau,
]);
