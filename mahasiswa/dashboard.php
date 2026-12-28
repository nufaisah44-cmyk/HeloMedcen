<?php
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role('mahasiswa');

$st = db()->prepare("SELECT k.*, s.tanggal, s.jam_mulai, s.jam_selesai, p.nama AS poli_nama, d.nama AS dokter_nama,
                            si.id AS surat_id, t.status AS tagihan_status, t.total, pg.metode AS kirim_metode, pg.status AS kirim_status
                     FROM konsultasi k
                     JOIN sesi s  ON s.id = k.sesi_id
                     JOIN poli p  ON p.id = s.poli_id
                     JOIN users d ON d.id = k.dokter_id
                     LEFT JOIN surat_izin si ON si.konsultasi_id = k.id
                     LEFT JOIN tagihan t ON t.konsultasi_id = k.id
                     LEFT JOIN pengiriman pg ON pg.konsultasi_id = k.id
                     WHERE k.mahasiswa_id = ?
                     ORDER BY k.id DESC");
$st->execute([$me['id']]);
$riwayat = $st->fetchAll();

$aktif = null;
foreach ($riwayat as $r) {
    if (in_array($r['status'], ['menunggu', 'berlangsung'], true)) { $aktif = $r; break; }
}

$pageTitle = 'Konsultasi Saya';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>Konsultasi saya</h1>
    <p class="muted"><?= e($me['nama']) ?> · NRP <?= e($me['username']) ?></p>
  </div>
  <?php if (!$aktif): ?>
    <a class="btn btn-primary" href="<?= url('index.php#layanan') ?>">+ Buat janji konsultasi</a>
  <?php endif; ?>
</div>

<?php if ($aktif): ?>
  <div class="card card-highlight">
    <div class="card-row">
      <div>
        <div class="muted small">Konsultasi aktif · <?= e($aktif['poli_nama']) ?> · Kode <?= e($aktif['kode_booking']) ?></div>
        <h2><?= e(tgl_indo($aktif['tanggal'], true)) ?>, <?= jam($aktif['jam_mulai']) ?>–<?= jam($aktif['jam_selesai']) ?></h2>
        <p><?= e($aktif['dokter_nama']) ?> · <?= e(metode_label($aktif['metode'])) ?></p>
      </div>
      <div class="right">
        <?= status_badge($aktif['status']) ?><br><br>
        <a class="btn btn-primary" href="<?= url('mahasiswa/konsultasi.php?id=' . $aktif['id']) ?>">Lihat detail</a>
      </div>
    </div>
  </div>
<?php endif; ?>

<h2 class="section-title">Riwayat</h2>
<?php if (!$riwayat): ?>
  <div class="empty">Belum ada konsultasi. Pilih layanan di <a href="<?= url('index.php#layanan') ?>">beranda</a>.</div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Tanggal</th><th>Layanan</th><th>Dokter</th><th>Status</th><th>Surat</th><th>Obat</th><th>Tagihan</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($riwayat as $r): ?>
        <tr>
          <td><?= e(tgl_indo($r['tanggal'])) ?><br><span class="muted small"><?= jam($r['jam_mulai']) ?>–<?= jam($r['jam_selesai']) ?></span></td>
          <td><?= e($r['poli_nama']) ?><br><?= triase_badge($r['triase']) ?></td>
          <td><?= e($r['dokter_nama']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td><?php if (!$r['surat_id']): ?><span class="muted">-</span>
            <?php elseif (surat_terkunci($r['tagihan_status'])): ?><span class="small" title="Bayar tagihan untuk membuka surat">🔒 Bayar dulu</span>
            <?php else: ?><a href="<?= url('surat.php?id=' . $r['surat_id']) ?>">PDF</a><?php endif; ?></td>
          <td><?= $r['kirim_status'] ? pengiriman_badge($r['kirim_metode'], $r['kirim_status']) : '<span class="muted">-</span>' ?></td>
          <td><?= $r['tagihan_status'] ? tagihan_badge($r['tagihan_status']) . ($r['tagihan_status'] === 'belum_bayar' ? '<br><span class="small">' . rupiah($r['total']) . '</span>' : '') : '<span class="muted">-</span>' ?></td>
          <td><a href="<?= url('mahasiswa/konsultasi.php?id=' . $r['id']) ?>">Detail</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
