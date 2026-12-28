<?php
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('dokter');
$pdo = db();
$dok = profil_dokter((int)$me['id']);

$st = $pdo->prepare("SELECT k.*, s.tanggal, s.jam_mulai, s.jam_selesai, m.nama AS mhs_nama, m.username AS nrp
                     FROM konsultasi k
                     JOIN sesi s  ON s.id = k.sesi_id
                     JOIN users m ON m.id = k.mahasiswa_id
                     WHERE k.dokter_id = ? AND k.status IN ('menunggu','berlangsung')
                     ORDER BY (k.status = 'berlangsung') DESC, s.tanggal, s.jam_mulai, (k.triase = 'kuning') DESC, k.id");
$st->execute([$me['id']]);
$antrean = $st->fetchAll();

$st = $pdo->prepare("SELECT k.*, s.tanggal, m.nama AS mhs_nama, si.id AS surat_id
                     FROM konsultasi k
                     JOIN sesi s  ON s.id = k.sesi_id
                     JOIN users m ON m.id = k.mahasiswa_id
                     LEFT JOIN surat_izin si ON si.konsultasi_id = k.id
                     WHERE k.dokter_id = ? AND k.status IN ('selesai','batal')
                     ORDER BY k.id DESC LIMIT 20");
$st->execute([$me['id']]);
$riwayat = $st->fetchAll();

$st = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM konsultasi k WHERE k.sesi_id = s.id AND k.dokter_id = ? AND k.status <> 'batal') AS terisi
                     FROM sesi s JOIN sesi_dokter sd ON sd.sesi_id = s.id
                     WHERE sd.dokter_id = ? AND s.tanggal >= ? ORDER BY s.tanggal, s.jam_mulai LIMIT 8");
$st->execute([$me['id'], $me['id'], date('Y-m-d')]);
$jadwal = $st->fetchAll();

$pageTitle = 'Antrean Pasien';
require __DIR__ . '/../includes/header.php';
?>
<div data-autorefresh="60" hidden></div>
<div class="page-head">
  <div class="profile-head">
    <span class="avatar avatar-lg"><?= e(inisial($me['nama'])) ?></span>
    <div>
      <h1><?= e($me['nama']) ?></h1>
      <p class="muted"><?= e($dok['profesi'] ?? '') ?> · <?= e($dok['poli_nama'] ?? '') ?> · <?= e($dok['no_sip'] ?? '') ?></p>
    </div>
  </div>
  <a class="btn btn-ghost" href="<?= url('profil.php') ?>">Ubah profil</a>
</div>
<?php if ($dok && !(int)$dok['terverifikasi']): ?>
  <div class="alert alert-warning"><b>Akun Anda menunggu verifikasi admin.</b> Setelah SIP/SIPP diverifikasi, Anda dapat dijadwalkan
    dalam sesi dan profil Anda tampil di halaman layanan. Sambil menunggu, lengkapi <a href="<?= url('profil.php') ?>">profil Anda</a>.</div>
<?php endif; ?>

<h2 class="section-title">Antrean aktif (<?= count($antrean) ?>)</h2>
<?php if (!$antrean): ?>
  <div class="empty">Tidak ada pasien dalam antrean.</div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Sesi</th><th>Mahasiswa</th><th>Triase</th><th>Metode</th><th>Keluhan</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($antrean as $r): ?>
        <tr>
          <td><?= e(tgl_indo($r['tanggal'])) ?><br><span class="muted small"><?= jam($r['jam_mulai']) ?>–<?= jam($r['jam_selesai']) ?></span></td>
          <td><?= e($r['mhs_nama']) ?><br><span class="muted small"><?= e($r['nrp']) ?> · <?= $r['bpjs'] ? 'BPJS' : 'Umum' ?></span></td>
          <td><?= triase_badge($r['triase']) ?></td>
          <td><?= e(metode_label($r['metode'])) ?></td>
          <td class="clip"><?= e(mb_strimwidth($r['keluhan'], 0, 80, '…')) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td><a class="btn btn-primary btn-sm" href="<?= url('dokter/konsultasi.php?id=' . $r['id']) ?>">Tangani</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<div class="grid-2">
  <div>
    <h2 class="section-title">Jadwal praktik saya</h2>
    <div class="card">
      <?php if (!$jadwal): ?><p class="muted">Belum ada jadwal.</p><?php endif; ?>
      <ul class="list">
        <?php foreach ($jadwal as $j): ?>
          <li><?= e(tgl_indo($j['tanggal'], true)) ?> · <?= jam($j['jam_mulai']) ?>–<?= jam($j['jam_selesai']) ?>
            <span class="muted small">· <?= (int)$j['terisi'] ?>/<?= (int)$j['kuota_per_dokter'] ?> pasien</span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div>
    <h2 class="section-title">Riwayat terakhir</h2>
    <div class="card">
      <?php if (!$riwayat): ?><p class="muted">Belum ada riwayat.</p><?php endif; ?>
      <ul class="list">
        <?php foreach ($riwayat as $r): ?>
          <li>
            <a href="<?= url('dokter/konsultasi.php?id=' . $r['id']) ?>"><?= e($r['mhs_nama']) ?></a>
            <span class="muted small">· <?= e(tgl_indo($r['tanggal'])) ?></span> <?= status_badge($r['status']) ?>
            <?php if ($r['surat_id']): ?><a class="small" href="<?= url('surat.php?id=' . $r['surat_id']) ?>">Surat</a><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
