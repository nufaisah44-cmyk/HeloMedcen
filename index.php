<?php
require __DIR__ . '/includes/bootstrap.php';

$me = current_user();
if ($me && $me['role'] !== 'mahasiswa') {
    redirect(home_for($me['role']));      // dokter & admin langsung ke dashboard masing-masing
}

$pageTitle = $me ? 'Layanan' : 'Selamat Datang';

// ===================== TAMU (belum login) =====================
if (!$me) {
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="welcome">
      <div class="welcome-text">
        <span class="eyebrow">Telekonsultasi Medical Center ITS</span>
        <h1>Welcome to <span class="brand-text">Halo<b>Medcen</b></span></h1>
        <p class="welcome-tagline">Kami siap melayani Anda sepenuh hati.</p>
        <p class="lead">Sedang sakit dan sulit ke kampus? Konsultasikan keluhan Anda dengan dokter dan psikolog
          Medical Center ITS dari mana saja lewat chat atau video call.</p>
        <div class="actions">
          <a class="btn btn-primary" href="<?= url('login.php') ?>">Masuk</a>
          <a class="btn btn-ghost" href="<?= url('register.php') ?>">Daftar sebagai mahasiswa</a>
        </div>
        <p class="small muted">Dokter atau psikolog? <a href="<?= url('register-dokter.php') ?>">Daftar akun tenaga kesehatan</a></p>
      </div>
      <div class="welcome-art">
        <img src="<?= url('assets/img/hero-konsultasi.svg') ?>" alt="Mahasiswa berkonsultasi dengan dokter lewat video call" width="520" height="420">
      </div>
    </section>

    <div class="steps steps-3">
      <div class="step"><span class="step-no">1</span><h3>Masuk dengan NRP</h3><p>Khusus mahasiswa <?= e(PRODI) ?> (NRP 5049XXXXXX).</p></div>
      <div class="step"><span class="step-no">2</span><h3>Pilih poli &amp; sesi</h3><p>Poli Umum atau Poli Psikologi, lalu pilih dokter yang tersedia.</p></div>
      <div class="step"><span class="step-no">3</span><h3>Konsultasi &amp; surat izin</h3><p>Chat atau video call, terima resep dan surat izin sakit ber-QR.</p></div>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// ===================== MAHASISWA (sudah login) =====================
$poliList = daftar_poli();
$tenaga = db()->query("SELECT u.id, u.nama, dp.*, p.kode AS poli_kode
                       FROM users u
                       JOIN dokter_profil dp ON dp.user_id = u.id
                       JOIN poli p ON p.id = dp.poli_id
                       WHERE u.role = 'dokter' AND u.aktif = 1 AND dp.terverifikasi = 1
                       ORDER BY p.urutan, u.nama")->fetchAll();
$tenagaByPoli = [];
foreach ($tenaga as $t) {
    $tenagaByPoli[$t['poli_kode']][] = $t;
}
$ikon = ['umum' => '🩺', 'psikologi' => '🧠'];

$st = db()->prepare("SELECT id, kode_booking, status FROM konsultasi WHERE mahasiswa_id = ? AND status IN ('menunggu','berlangsung') LIMIT 1");
$st->execute([$me['id']]);
$aktif = $st->fetch() ?: null;

require __DIR__ . '/includes/header.php';
?>
<?php if ($aktif): ?>
  <div class="alert alert-warning">
    Anda punya konsultasi <?= $aktif['status'] === 'berlangsung' ? 'yang sedang berlangsung' : 'yang menunggu dokter' ?> (kode <?= e($aktif['kode_booking']) ?>).
    <a href="<?= url('mahasiswa/konsultasi.php?id=' . $aktif['id']) ?>"><b>Buka konsultasi →</b></a>
  </div>
<?php endif; ?>

<section class="hello">
  <div>
    <h1>Halo, <?= e($me['nama']) ?> 👋</h1>
    <p class="lead">Apa keluhan Anda hari ini? Pilih layanan di bawah untuk melihat sesi dan dokter yang tersedia.</p>
  </div>
  <img src="<?= url('assets/img/hero-konsultasi.svg') ?>" alt="" width="260" height="210" class="hello-art">
</section>

<h2 class="section-title" id="layanan">Pilih layanan</h2>
<div class="poli-grid">
  <?php foreach ($poliList as $p): ?>
    <div class="card poli-card">
      <div class="poli-ikon"><?= $ikon[$p['kode']] ?? '➕' ?></div>
      <h3><?= e($p['nama']) ?></h3>
      <p class="muted"><?= e($p['deskripsi']) ?></p>
      <div class="tarif">
        <div><span class="muted small">Peserta BPJS</span><b>Gratis</b></div>
        <div><span class="muted small">Non-BPJS / sesi</span><b><?= rupiah($p['biaya_sesi']) ?></b><span class="small muted"><?= $p['kode'] === 'psikologi' ? 'tanpa obat' : '+ obat' ?></span></div>
      </div>
      <a class="btn btn-primary btn-block" href="<?= url('mahasiswa/jadwal.php?poli=' . urlencode($p['kode'])) ?>">Lihat sesi <?= e($p['nama']) ?></a>
    </div>
  <?php endforeach; ?>
</div>

<h2 class="section-title">Alur layanan</h2>
<div class="steps">
  <div class="step"><span class="step-no">1</span><h3>Pilih poli &amp; sesi</h3><p>Lalu pilih dokter/psikolog yang masih punya kuota.</p></div>
  <div class="step"><span class="step-no">2</span><h3>Isi keluhan</h3><p>Poli Umum dengan triase gejala; Poli Psikologi cukup ceritakan keluhan.</p></div>
  <div class="step"><span class="step-no">3</span><h3>Konsultasi via WhatsApp</h3><p>Maksimal <?= e(durasi_label(DURASI_KONSULTASI_DETIK)) ?>, ada pengingat <?= e(durasi_label(NOTIF_SEBELUM_DETIK)) ?> sebelum selesai.</p></div>
  <div class="step"><span class="step-no">4</span><h3>Resep, surat &amp; tagihan</h3><p>Unduh surat izin ber-QR. Non-BPJS bayar via QRIS / transfer.</p></div>
</div>

<h2 class="section-title" id="tenaga">Dokter &amp; psikolog kami</h2>
<?php foreach ($poliList as $p): if (empty($tenagaByPoli[$p['kode']])) continue; ?>
  <h3 class="sub-title"><?= e($p['nama']) ?></h3>
  <div class="dokter-grid">
    <?php foreach ($tenagaByPoli[$p['kode']] as $t): ?>
      <article class="card dokter-card">
        <div class="dokter-head">
          <span class="avatar"><?= e(inisial($t['nama'])) ?></span>
          <div>
            <h3><?= e($t['nama']) ?></h3>
            <div class="muted small"><?= e($t['profesi']) ?></div>
          </div>
        </div>
        <?php if ($t['bio']): ?><p class="small"><?= e($t['bio']) ?></p><?php endif; ?>
        <?php if ($t['pendidikan']): ?>
          <div class="riwayat"><b>Pendidikan</b>
            <ul><?php foreach (array_filter(array_map('trim', explode("\n", $t['pendidikan']))) as $baris): ?><li><?= e($baris) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
        <?php if ($t['pengalaman']): ?>
          <div class="riwayat"><b>Pengalaman</b>
            <ul><?php foreach (array_filter(array_map('trim', explode("\n", $t['pengalaman']))) as $baris): ?><li><?= e($baris) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
