<?php
// Halaman publik: tujuan QR code pada surat. Dosen/akademik bisa cek keaslian surat.
require __DIR__ . '/includes/bootstrap.php';

$kode = strtolower(trim((string)($_GET['kode'] ?? '')));
$s = null;
$dicek = $kode !== '';

if ($dicek && preg_match('/^[a-f0-9]{32}$/', $kode)) {
    $st = db()->prepare("SELECT si.*, k.selesai_at, m.nama AS mhs_nama, m.username AS nrp, d.nama AS dokter_nama, dp.no_sip
                         FROM surat_izin si
                         JOIN konsultasi k ON k.id = si.konsultasi_id
                         JOIN users m ON m.id = k.mahasiswa_id
                         JOIN users d ON d.id = k.dokter_id
                         LEFT JOIN dokter_profil dp ON dp.user_id = d.id
                         WHERE si.kode_verifikasi = ?");
    $st->execute([$kode]);
    $s = $st->fetch() ?: null;
}

$pageTitle = 'Verifikasi Surat';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card wide">
    <h1>Verifikasi surat izin sakit</h1>
    <p class="muted">Pindai QR pada surat atau masukkan kode verifikasi 32 karakter.</p>
    <form method="get" class="form inline-form">
      <input name="kode" value="<?= e($kode) ?>" placeholder="Kode verifikasi" maxlength="32" required>
      <button class="btn btn-primary">Cek</button>
    </form>

    <?php if ($dicek && $s): ?>
      <div class="verify ok">
        <div class="verify-icon">✓</div>
        <div>
          <b>Surat ASLI dan tercatat di sistem <?= e(APP_NAME) ?>.</b>
          <dl class="dl">
            <dt>Nomor surat</dt><dd><?= e($s['nomor_surat']) ?></dd>
            <dt>Nama</dt><dd><?= e($s['mhs_nama']) ?></dd>
            <dt>NRP</dt><dd><?= e(mask_nrp($s['nrp'])) ?></dd>
            <dt>Masa istirahat</dt><dd><?= e(tgl_indo($s['tgl_mulai'])) ?> – <?= e(tgl_indo($s['tgl_selesai'])) ?> (<?= (int)$s['lama_hari'] ?> hari)</dd>
            <dt>Ditandatangani</dt><dd><?= e($s['dokter_nama']) ?><br><span class="small muted"><?= e($s['no_sip']) ?></span></dd>
            <dt>Diterbitkan</dt><dd><?= e(tgl_indo($s['created_at'], true)) ?></dd>
          </dl>
        </div>
      </div>
    <?php elseif ($dicek): ?>
      <div class="verify bad">
        <div class="verify-icon">!</div>
        <div><b>Surat TIDAK DITEMUKAN.</b><br>Kode tidak terdaftar — kemungkinan surat palsu atau kode salah ketik.</div>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
