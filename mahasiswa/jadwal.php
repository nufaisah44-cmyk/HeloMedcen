<?php
// Langkah 2–3: pasien memilih sesi lalu memilih dokter pada poli yang dipilih di beranda.
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('mahasiswa');
$pdo = db();

$st = $pdo->prepare('SELECT * FROM poli WHERE kode = ?');
$st->execute([(string)($_GET['poli'] ?? '')]);
$poli = $st->fetch();
if (!$poli) {
    flash('warning', 'Pilih layanan terlebih dahulu.');
    redirect('index.php#layanan');
}

$st = $pdo->prepare("SELECT id FROM konsultasi WHERE mahasiswa_id = ? AND status IN ('menunggu','berlangsung') LIMIT 1");
$st->execute([$me['id']]);
$aktifId = $st->fetchColumn();

$today = date('Y-m-d');
$nowT  = date('H:i:s');
$st = $pdo->prepare('SELECT * FROM sesi
                     WHERE poli_id = ? AND (tanggal > ? OR (tanggal = ? AND jam_selesai > ?))
                     ORDER BY tanggal, jam_mulai LIMIT 30');
$st->execute([$poli['id'], $today, $today, $nowT]);
$sesiList = $st->fetchAll();

// Dokter per sesi + jumlah pasien yang sudah booking ke dokter tersebut
$dokterBySesi = [];
if ($sesiList) {
    $ids = array_column($sesiList, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT sd.sesi_id, u.id, u.nama, dp.profesi,
                            (SELECT COUNT(*) FROM konsultasi k
                              WHERE k.sesi_id = sd.sesi_id AND k.dokter_id = u.id AND k.status <> 'batal') AS terisi
                          FROM sesi_dokter sd
                          JOIN users u ON u.id = sd.dokter_id AND u.aktif = 1
                          JOIN dokter_profil dp ON dp.user_id = u.id AND dp.terverifikasi = 1
                          WHERE sd.sesi_id IN ($in) ORDER BY u.nama");
    $st->execute($ids);
    foreach ($st->fetchAll() as $r) {
        $dokterBySesi[$r['sesi_id']][] = $r;
    }
}

$pageTitle = 'Jadwal ' . $poli['nama'];
require __DIR__ . '/../includes/header.php';
?>
<a class="back" href="<?= url('index.php#layanan') ?>">← Ganti layanan</a>
<ol class="wizard">
  <li class="done">Layanan</li><li class="current">Sesi &amp; dokter</li><li>Keluhan &amp; triase</li><li>Konsultasi</li>
</ol>
<div class="page-head">
  <div>
    <h1><?= e($poli['nama']) ?></h1>
    <p class="muted">Pilih sesi, lalu pilih <?= $poli['kode'] === 'psikologi' ? 'psikolog' : 'dokter' ?>. Setiap tenaga kesehatan melayani maksimal pasien sesuai kuota per sesi.</p>
  </div>
</div>

<?php if ($aktifId): ?>
  <div class="alert alert-warning">Anda masih punya konsultasi aktif.
    <a href="<?= url('mahasiswa/konsultasi.php?id=' . $aktifId) ?>">Selesaikan atau batalkan dulu</a> sebelum membuat janji baru.</div>
<?php endif; ?>

<?php $akhirPekan = in_array((int)date('N'), [6, 7], true); ?>
<div class="libur<?= $akhirPekan ? ' libur-now' : '' ?>">
  <span class="libur-ic"><?= $akhirPekan ? '🚨' : '📅' ?></span>
  <div>
    <b><?= $akhirPekan ? 'Hari ini akhir pekan — layanan konsultasi online libur.' : 'Layanan Senin–Jumat. Sabtu & Minggu libur.' ?></b>
    Kondisi darurat (sesak napas, nyeri dada, pingsan, perdarahan, dan sejenisnya)? Jangan menunggu jadwal —
    segera ke <b>IGD terdekat</b> atau hubungi <a href="tel:119"><b>119</b></a> / <a href="tel:112"><b>112</b></a>.
  </div>
</div>

<?php if (!$sesiList): ?>
  <div class="empty">Belum ada jadwal <?= e($poli['nama']) ?> yang tersedia. Silakan cek kembali nanti.</div>
<?php endif; ?>

<div class="sesi-list">
<?php foreach ($sesiList as $s):
    $dokters = $dokterBySesi[$s['id']] ?? [];
    $kuota   = (int)$s['kuota_per_dokter'];
    $total   = $kuota * count($dokters);
    $terisi  = array_sum(array_map(fn($d) => (int)$d['terisi'], $dokters));
?>
  <div class="card sesi-row">
    <div class="sesi-info">
      <div class="sesi-date"><?= e(tgl_indo($s['tanggal'], true)) ?></div>
      <div class="sesi-time"><?= jam($s['jam_mulai']) ?> – <?= jam($s['jam_selesai']) ?> WIB
        <?php if ($s['keterangan']): ?><span class="muted small">· <?= e($s['keterangan']) ?></span><?php endif; ?></div>
      <div class="small muted"><?= max(0, $total - $terisi) ?> dari <?= $total ?> kuota tersisa</div>
    </div>
    <div class="dokter-pilih">
      <?php foreach ($dokters as $d):
          $sisa = max(0, $kuota - (int)$d['terisi']);
          $persen = min(100, (int)round((int)$d['terisi'] / max(1, $kuota) * 100));
      ?>
        <div class="dokter-slot<?= $sisa === 0 ? ' is-full' : '' ?>">
          <span class="avatar avatar-sm"><?= e(inisial($d['nama'])) ?></span>
          <div class="slot-body">
            <b><?= e($d['nama']) ?></b>
            <div class="quota-bar"><span style="width: <?= $persen ?>%"></span></div>
            <span class="small muted"><?= $sisa ?>/<?= $kuota ?> slot tersisa</span>
          </div>
          <?php if ($sisa > 0 && !$aktifId): ?>
            <a class="btn btn-primary btn-sm" href="<?= url('mahasiswa/booking.php?sesi=' . $s['id'] . '&dokter=' . $d['id']) ?>">Pilih</a>
          <?php else: ?>
            <button class="btn btn-sm" disabled><?= $sisa === 0 ? 'Penuh' : 'Pilih' ?></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$dokters): ?><p class="muted small">Belum ada tenaga kesehatan bertugas.</p><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
