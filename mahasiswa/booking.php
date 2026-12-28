<?php
// Langkah 4: data kesehatan + triase keluhan + metode → simpan booking.
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('mahasiswa');
$pdo = db();

$sesiId   = (int)($_GET['sesi'] ?? 0);
$dokterId = (int)($_GET['dokter'] ?? 0);
$today = date('Y-m-d');
$nowT  = date('H:i:s');

$st = $pdo->prepare('SELECT s.*, p.kode AS poli_kode, p.nama AS poli_nama, p.biaya_sesi
                     FROM sesi s JOIN poli p ON p.id = s.poli_id WHERE s.id = ?');
$st->execute([$sesiId]);
$sesi = $st->fetch();

$st = $pdo->prepare("SELECT u.id, u.nama, dp.profesi FROM sesi_dokter sd
                     JOIN users u ON u.id = sd.dokter_id AND u.aktif = 1
                     JOIN dokter_profil dp ON dp.user_id = u.id AND dp.terverifikasi = 1
                     WHERE sd.sesi_id = ? AND sd.dokter_id = ?");
$st->execute([$sesiId, $dokterId]);
$dokter = $st->fetch();

if (!$sesi || !$dokter) {
    flash('warning', 'Sesi atau dokter tidak ditemukan.');
    redirect('index.php#layanan');
}
$backUrl = 'mahasiswa/jadwal.php?poli=' . urlencode($sesi['poli_kode']);
$isPsi   = $sesi['poli_kode'] === 'psikologi';   // Poli Psikologi: tanpa triase

$profil = profil_mahasiswa((int)$me['id']) ?? ['bpjs' => 0, 'tinggi_cm' => '', 'berat_kg' => '', 'obat_dikonsumsi' => ''];
$isBpjs = (int)$profil['bpjs'] === 1;

$errors  = [];
$darurat = false;            // true jika hasil triase MERAH
$pilihan = [];               // kode gejala terpilih
$old = [
    'tinggi_cm' => (string)$profil['tinggi_cm'], 'berat_kg' => (string)$profil['berat_kg'],
    'obat_dikonsumsi' => (string)($profil['obat_dikonsumsi'] ?? ''), 'keluhan' => '', 'metode' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    if ($isPsi) {
        // Poli Psikologi: tanpa triase, cukup keluhan. Data kesehatan diambil dari profil.
        $old['tinggi_cm'] = (string)$profil['tinggi_cm'];
        $old['berat_kg'] = (string)$profil['berat_kg'];
        $old['obat_dikonsumsi'] = (string)($profil['obat_dikonsumsi'] ?? '');
        $pilihan = [];
        $triase  = null;
    } else {
        $pilihan = array_values(array_intersect(array_keys(TRIASE_GEJALA), (array)($_POST['gejala'] ?? [])));
        $triase  = triase_hitung($pilihan);   // dihitung ulang di server, tidak percaya browser
    }

    if ($triase === 'merah') {
        $darurat = true;
    } else {
        if (!$isPsi && !$pilihan) $errors[] = 'Centang minimal satu gejala yang Anda alami.';
        if (mb_strlen($old['keluhan']) < 10 || mb_strlen($old['keluhan']) > 1000) $errors[] = 'Ceritakan keluhan Anda (10–1000 karakter).';
        if (!$isPsi) $errors = array_merge($errors, validasi_tb_bb($old['tinggi_cm'], $old['berat_kg']));
        if (!in_array($old['metode'], ['chat', 'video_call'], true)) $errors[] = 'Pilih metode konsultasi.';
        if ($triase === 'kuning' && $old['metode'] !== 'video_call') $errors[] = 'Keluhan kategori kuning wajib menggunakan video call.';

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("SELECT id FROM konsultasi WHERE mahasiswa_id = ? AND status IN ('menunggu','berlangsung') LIMIT 1 FOR UPDATE");
                $st->execute([$me['id']]);
                if ($st->fetchColumn()) throw new RuntimeException('Anda masih punya konsultasi aktif.');

                // Kunci sesi supaya kuota per dokter tidak terlampaui saat booking bersamaan
                $st = $pdo->prepare('SELECT * FROM sesi WHERE id = ? FOR UPDATE');
                $st->execute([$sesiId]);
                $s = $st->fetch();
                if ($s['tanggal'] < $today || ($s['tanggal'] === $today && $s['jam_selesai'] <= $nowT)) {
                    throw new RuntimeException('Sesi sudah berakhir.');
                }
                $st = $pdo->prepare("SELECT COUNT(*) FROM konsultasi WHERE sesi_id = ? AND dokter_id = ? AND status <> 'batal'");
                $st->execute([$sesiId, $dokterId]);
                if ((int)$st->fetchColumn() >= (int)$s['kuota_per_dokter']) {
                    throw new RuntimeException('Maaf, kuota ' . $dokter['nama'] . ' di sesi ini sudah penuh. Silakan pilih dokter atau sesi lain.');
                }

                $kode = strtoupper(bin2hex(random_bytes(4)));
                $pdo->prepare("INSERT INTO konsultasi (kode_booking, mahasiswa_id, sesi_id, dokter_id, metode, triase, gejala, keluhan,
                                 tinggi_cm, berat_kg, obat_dikonsumsi, bpjs, status, created_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'menunggu', ?)")
                    ->execute([$kode, $me['id'], $sesiId, $dokterId, $old['metode'], $triase, $pilihan ? implode(',', $pilihan) : null, $old['keluhan'],
                               (int)$old['tinggi_cm'], (float)$old['berat_kg'], $old['obat_dikonsumsi'] ?: null, $isBpjs ? 1 : 0, now()]);
                $newId = (int)$pdo->lastInsertId();

                // Perbarui profil dengan TB/BB/obat terbaru (Poli Umum)
                if (!$isPsi) {
                    $pdo->prepare('UPDATE mahasiswa_profil SET tinggi_cm = ?, berat_kg = ?, obat_dikonsumsi = ?, updated_at = ? WHERE user_id = ?')
                        ->execute([(int)$old['tinggi_cm'], (float)$old['berat_kg'], $old['obat_dikonsumsi'] ?: null, now(), $me['id']]);
                }
                $pdo->commit();

                flash('success', 'Booking berhasil! Kode booking Anda: ' . $kode);
                redirect('mahasiswa/konsultasi.php?id=' . $newId);
            } catch (RuntimeException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = $ex->getMessage();
            }
        }
    }
}

// Urutkan gejala per abjad agar pasien menjawab jujur tanpa melihat kategori
$gejalaList = TRIASE_GEJALA;
$lainnya = $gejalaList['lainnya'];
unset($gejalaList['lainnya']);
uasort($gejalaList, fn($a, $b) => strcmp($a[0], $b[0]));
$gejalaList['lainnya'] = $lainnya;

$pageTitle = 'Isi Keluhan';
require __DIR__ . '/../includes/header.php';
?>
<a class="back" href="<?= url($backUrl) ?>">← Ganti sesi / dokter</a>
<ol class="wizard">
  <li class="done">Layanan</li><li class="done">Sesi &amp; dokter</li><li class="current"><?= $isPsi ? 'Keluhan' : 'Keluhan &amp; triase' ?></li><li>Konsultasi</li>
</ol>

<?php if ($darurat): ?>
  <div class="darurat">
    <div class="darurat-icon">!</div>
    <div>
      <h1>Kondisi Anda perlu penanganan langsung</h1>
      <p>Gejala yang Anda pilih termasuk kategori <b>MERAH (berat)</b>. Konsultasi online dan surat izin online <b>tidak dapat</b> diberikan.</p>
      <ul>
        <li>Segera datang ke <b><?= e(MC_LOKASI) ?></b> (telepon <?= e(MC_TELEPON) ?>) pada jam layanan, atau</li>
        <li>ke <b>IGD rumah sakit terdekat</b>. Ambulans / gawat darurat: <a href="tel:119"><b>119</b></a> atau <a href="tel:112"><b>112</b></a>.</li>
        <li>Jangan pergi sendirian bila memungkinkan — minta teman atau keluarga menemani.</li>
        <?php if (in_array('menyakiti_diri', $pilihan, true)): ?>
          <li>Anda tidak sendirian. Hubungi layanan kesehatan jiwa <a href="tel:119"><b>119 ext. 8</b></a> atau orang yang Anda percaya sekarang juga.</li>
        <?php endif; ?>
      </ul>
      <div class="actions">
        <a class="btn btn-danger" href="tel:119">Telepon 119</a>
        <a class="btn btn-ghost" href="<?= url('index.php') ?>">Kembali ke beranda</a>
      </div>
    </div>
  </div>
<?php else: ?>

<div class="card booking-summary">
  <div><span class="muted small">Layanan</span><b><?= e($sesi['poli_nama']) ?></b></div>
  <div><span class="muted small">Jadwal</span><b><?= e(tgl_indo($sesi['tanggal'], true)) ?>, <?= jam($sesi['jam_mulai']) ?>–<?= jam($sesi['jam_selesai']) ?></b></div>
  <div><span class="muted small"><?= e($dokter['profesi']) ?></span><b><?= e($dokter['nama']) ?></b></div>
  <div><span class="muted small">Pembiayaan</span><b><?= $isBpjs ? 'BPJS — gratis' : rupiah($sesi['biaya_sesi']) . ($isPsi ? '' : ' + obat') ?></b></div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

<?php if ($isPsi): ?>
<form method="post" class="form" id="form-booking-psi">
  <?= csrf_field() ?>
  <div class="card form">
    <h3>1. Ceritakan keluhan Anda</h3>
    <p class="small muted">Tidak ada pertanyaan triase untuk Poli Psikologi. Ceritakan apa yang Anda rasakan dengan kata-kata Anda sendiri —
      semua cerita bersifat rahasia antara Anda dan psikolog.</p>
    <label>Keluhan
      <textarea name="keluhan" rows="6" required minlength="10" maxlength="1000"
        placeholder="Contoh: Sudah dua minggu sulit tidur, sering cemas menjelang ujian, dan sulit fokus kuliah"><?= e($old['keluhan']) ?></textarea>
    </label>
  </div>
  <div class="card form">
    <h3>2. Metode konsultasi</h3>
    <fieldset class="radio-group">
      <legend>Melalui WhatsApp</legend>
      <label><input type="radio" name="metode" value="chat" required <?= $old['metode'] === 'chat' ? 'checked' : '' ?>> Chat</label>
      <label><input type="radio" name="metode" value="video_call" <?= $old['metode'] === 'video_call' ? 'checked' : '' ?>> Video call</label>
    </fieldset>
    <p class="small muted">Jika Anda memiliki keinginan menyakiti diri sendiri, jangan menunggu jadwal — hubungi <a href="tel:119"><b>119 ext. 8</b></a> atau datang ke IGD terdekat.</p>
    <button class="btn btn-primary btn-block">Konfirmasi booking</button>
  </div>
</form>
<?php else: ?>
<form method="post" class="form" id="form-booking">
  <?= csrf_field() ?>
  <div class="card form">
    <h3>1. Data kesehatan</h3>
    <div class="grid-2">
      <label>Tinggi badan (cm)
        <input type="number" name="tinggi_cm" min="100" max="230" required value="<?= e($old['tinggi_cm']) ?>">
      </label>
      <label>Berat badan (kg)
        <input type="number" name="berat_kg" min="25" max="250" step="0.1" required value="<?= e($old['berat_kg']) ?>">
      </label>
    </div>
    <label>Obat yang sudah / sedang dikonsumsi (termasuk untuk keluhan ini)
      <textarea name="obat_dikonsumsi" rows="2" maxlength="1000" placeholder="Contoh: Paracetamol 500 mg 3x sehari sejak kemarin"><?= e($old['obat_dikonsumsi']) ?></textarea>
    </label>
  </div>

  <div class="card form">
    <h3>2. Gejala yang Anda alami <span class="muted small">— centang semua yang sesuai</span></h3>
    <div class="gejala-grid">
      <?php foreach ($gejalaList as $kode => [$teks, $kat]): ?>
        <label class="gejala">
          <input type="checkbox" name="gejala[]" value="<?= e($kode) ?>" data-level="<?= e($kat) ?>" <?= in_array($kode, $pilihan, true) ? 'checked' : '' ?>>
          <span><?= e($teks) ?></span>
        </label>
      <?php endforeach; ?>
    </div>
    <div id="triase-hasil" class="triase-hasil" hidden></div>
    <label>Ceritakan keluhan Anda
      <textarea name="keluhan" rows="3" required minlength="10" maxlength="1000"
        placeholder="Sejak kapan, seberapa parah, apa yang memperberat/meringankan"><?= e($old['keluhan']) ?></textarea>
    </label>
  </div>

  <div class="card form" data-blok-aman>
    <h3>3. Metode konsultasi</h3>
    <fieldset class="radio-group">
      <legend>Melalui WhatsApp</legend>
      <label data-metode="chat"><input type="radio" name="metode" value="chat" required <?= $old['metode'] === 'chat' ? 'checked' : '' ?>> Chat</label>
      <label><input type="radio" name="metode" value="video_call" <?= $old['metode'] === 'video_call' ? 'checked' : '' ?>> Video call</label>
    </fieldset>
    <p class="small muted" id="metode-info">Keluhan ringan boleh chat atau video call. Keluhan sedang wajib video call.</p>
    <button class="btn btn-primary btn-block" id="btn-booking">Konfirmasi booking</button>
  </div>
</form>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
