<?php
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('dokter');
$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
$errors = [];

$st = $pdo->prepare("SELECT k.*, s.tanggal, s.jam_mulai, s.jam_selesai, p.kode AS poli_kode, p.nama AS poli_nama, p.biaya_sesi,
                            m.nama AS mhs_nama, m.username AS nrp, m.no_wa AS mhs_wa
                     FROM konsultasi k
                     JOIN sesi s  ON s.id = k.sesi_id
                     JOIN poli p  ON p.id = s.poli_id
                     JOIN users m ON m.id = k.mahasiswa_id
                     WHERE k.id = ? AND k.dokter_id = ?");
$st->execute([$id, $me['id']]);
$k = $st->fetch();
if (!$k) {
    not_found();
}
$bolehResep = $k['poli_kode'] !== 'psikologi';   // psikolog tidak meresepkan obat

$obatMaster = [];
foreach ($pdo->query('SELECT * FROM obat WHERE aktif = 1 ORDER BY nama')->fetchAll() as $o) {
    $obatMaster[(int)$o['id']] = $o;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'mulai') {
        $st = $pdo->prepare("UPDATE konsultasi SET status = 'berlangsung', mulai_at = ? WHERE id = ? AND status = 'menunggu'");
        $st->execute([now(), $id]);
        flash('success', 'Konsultasi dimulai. Timer ' . durasi_label(DURASI_KONSULTASI_DETIK) . ' berjalan — hubungi pasien lewat WhatsApp.');
        redirect('dokter/konsultasi.php?id=' . $id);
    }

    if ($aksi === 'batal') {
        $st = $pdo->prepare("UPDATE konsultasi SET status = 'batal', selesai_at = ?, catatan_dokter = ?
                             WHERE id = ? AND status IN ('menunggu','berlangsung')");
        $st->execute([now(), trim((string)($_POST['alasan'] ?? '')) ?: 'Dibatalkan oleh dokter', $id]);
        flash('success', 'Konsultasi dibatalkan.');
        redirect('dokter/dashboard.php');
    }

    if ($aksi === 'selesai') {
        $diagnosis = trim((string)($_POST['diagnosis'] ?? ''));
        $catatan   = trim((string)($_POST['catatan'] ?? ''));
        $tindak    = (string)($_POST['tindak_lanjut'] ?? '');

        // Resep dari daftar obat (harga diambil dari tabel obat)
        $obat = [];
        if ($bolehResep) {
            foreach ((array)($_POST['obat_id'] ?? []) as $i => $oid) {
                $oid = (int)$oid;
                if ($oid === 0) continue;
                $jml = (int)($_POST['obat_jumlah'][$i] ?? 0);
                if (!isset($obatMaster[$oid])) { $errors[] = 'Obat tidak dikenal.'; continue; }
                if ($jml < 1 || $jml > 100)   { $errors[] = 'Jumlah ' . $obatMaster[$oid]['nama'] . ' harus 1–100.'; continue; }
                $obat[] = [
                    'obat'   => $obatMaster[$oid],
                    'jumlah' => $jml,
                    'dosis'  => trim((string)($_POST['obat_dosis'][$i] ?? '')),
                    'aturan' => trim((string)($_POST['obat_aturan'][$i] ?? '')),
                ];
            }
        }

        $terbitkan = $tindak === 'online' && !empty($_POST['terbitkan_surat']);
        $lama      = (int)($_POST['lama_hari'] ?? 0);
        $tglMulai  = (string)($_POST['tgl_mulai'] ?? '');
        $dt        = DateTime::createFromFormat('Y-m-d', $tglMulai);
        $nomorSurat = trim(preg_replace('/\s+/', ' ', (string)($_POST['nomor_surat'] ?? '')));

        if ($diagnosis === '') $errors[] = 'Diagnosis / kesimpulan wajib diisi.';
        if (!in_array($tindak, ['online', 'kunjungan_fisik'], true)) $errors[] = 'Pilih tindak lanjut.';
        if ($terbitkan) {
            if ($lama < 1 || $lama > MAKS_HARI_IZIN) $errors[] = 'Lama izin 1–' . MAKS_HARI_IZIN . ' hari.';
            if (!$dt || $dt->format('Y-m-d') !== $tglMulai) $errors[] = 'Tanggal mulai izin tidak valid.';
            // Nomor surat diisi manual oleh dokter (sesuai buku agenda / penomoran Medical Center)
            if ($nomorSurat === '') {
                $errors[] = 'Nomor surat wajib diisi.';
            } elseif (mb_strlen($nomorSurat) > 60 || !preg_match('~^[A-Za-z0-9./\-_ ]{3,60}$~', $nomorSurat)) {
                $errors[] = 'Nomor surat 3–60 karakter, hanya huruf, angka, spasi, titik, garis miring (/), atau tanda hubung (-).';
            } else {
                $st = $pdo->prepare('SELECT 1 FROM surat_izin WHERE nomor_surat = ?');
                $st->execute([$nomorSurat]);
                if ($st->fetch()) $errors[] = 'Nomor surat "' . $nomorSurat . '" sudah dipakai surat lain. Gunakan nomor berikutnya.';
            }
        }

        if (!$errors) {
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("UPDATE konsultasi SET status = 'selesai', selesai_at = ?, diagnosis = ?, catatan_dokter = ?, tindak_lanjut = ?
                                     WHERE id = ? AND status = 'berlangsung'");
                $st->execute([now(), $diagnosis, $catatan ?: null, $tindak, $id]);
                if ($st->rowCount() !== 1) {
                    throw new RuntimeException('Konsultasi harus berstatus "berlangsung" untuk diselesaikan.');
                }

                $biayaObat = 0;
                $ins = $pdo->prepare('INSERT INTO resep (konsultasi_id, obat_id, nama_obat, jumlah, satuan, harga_satuan, dosis, aturan_pakai)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                foreach ($obat as $o) {
                    $ins->execute([$id, $o['obat']['id'], $o['obat']['nama'], $o['jumlah'], $o['obat']['satuan'],
                                   $o['obat']['harga'], $o['dosis'] ?: null, $o['aturan'] ?: null]);
                    $biayaObat += (int)$o['obat']['harga'] * $o['jumlah'];
                }

                // Tagihan: BPJS gratis, non-BPJS = biaya sesi + obat (dibayar setelah konsultasi)
                $bpjs  = (int)$k['bpjs'] === 1;
                $total = $bpjs ? 0 : (int)$k['biaya_sesi'] + $biayaObat;
                $pdo->prepare('INSERT INTO tagihan (konsultasi_id, bpjs, biaya_sesi, biaya_obat, total, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$id, $bpjs ? 1 : 0, (int)$k['biaya_sesi'], $biayaObat, $total, $bpjs ? 'gratis' : 'belum_bayar', now()]);

                if ($terbitkan) {
                    $kode       = bin2hex(random_bytes(16));
                    $tglSelesai = (clone $dt)->modify('+' . ($lama - 1) . ' day')->format('Y-m-d');
                    $pdo->prepare('INSERT INTO surat_izin (konsultasi_id, nomor_surat, kode_verifikasi, tgl_mulai, tgl_selesai, lama_hari, created_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$id, $nomorSurat, $kode, $tglMulai, $tglSelesai, $lama, now()]);
                }
                $pdo->commit();
                flash('success', 'Konsultasi selesai. Hasil' . ($terbitkan ? ', surat izin' : '') . ' dan tagihan sudah dikirim ke akun mahasiswa.');
                redirect('dokter/konsultasi.php?id=' . $id);
            } catch (PDOException $ex) {
                // Nomor surat kebetulan dipakai dokter lain di detik yang sama (indeks unik)
                $pdo->rollBack();
                if ($ex->getCode() !== '23000') throw $ex;
                $errors[] = 'Nomor surat "' . $nomorSurat . '" baru saja dipakai surat lain. Gunakan nomor berikutnya.';
            } catch (RuntimeException $ex) {
                $pdo->rollBack();
                $errors[] = $ex->getMessage();
            }
        }
    }
}

$resep = [];
$surat = $tagihan = null;
if ($k['status'] === 'selesai') {
    $st = $pdo->prepare('SELECT * FROM resep WHERE konsultasi_id = ? ORDER BY id');
    $st->execute([$id]);
    $resep = $st->fetchAll();
    $st = $pdo->prepare('SELECT * FROM surat_izin WHERE konsultasi_id = ?');
    $st->execute([$id]);
    $surat = $st->fetch() ?: null;
    $st = $pdo->prepare('SELECT * FROM tagihan WHERE konsultasi_id = ?');
    $st->execute([$id]);
    $tagihan = $st->fetch() ?: null;
}

// Bantuan penomoran manual: tampilkan nomor surat terakhir yang diterbitkan
$nomorTerakhir = $pdo->query('SELECT nomor_surat, created_at FROM surat_izin ORDER BY id DESC LIMIT 1')->fetch() ?: null;

$sisa  = sisa_detik($k['mulai_at']);
$waMsg = "Halo {$k['mhs_nama']}, saya {$me['nama']} dari Medical Center ITS (HaloMedcen). "
       . "Konsultasi Anda dengan kode {$k['kode_booking']} via " . metode_label($k['metode']) . ' kita mulai sekarang ya.';
$postTindak = (string)($_POST['tindak_lanjut'] ?? 'online');

$pageTitle = 'Tangani Konsultasi';
require __DIR__ . '/../includes/header.php';
?>
<?php if (in_array($k['status'], ['menunggu', 'berlangsung'], true)): ?>
  <div data-watch-id="<?= (int)$k['id'] ?>" data-watch-status="<?= e($k['status']) ?>" hidden></div>
<?php endif; ?>
<a class="back" href="<?= url('dokter/dashboard.php') ?>">← Antrean</a>
<div class="page-head">
  <div>
    <h1><?= e($k['mhs_nama']) ?></h1>
    <p class="muted">NRP <?= e($k['nrp']) ?> · Kode <?= e($k['kode_booking']) ?> · <?= e($k['poli_nama']) ?> · <?= e(tgl_indo($k['tanggal'], true)) ?>, <?= jam($k['jam_mulai']) ?>–<?= jam($k['jam_selesai']) ?></p>
  </div>
  <div class="badges"><?= triase_badge($k['triase']) ?> <?= status_badge($k['status']) ?></div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

<div class="grid-2">
  <div class="card">
    <h3>Data pasien</h3>
    <dl class="dl">
      <dt>Metode</dt><dd><?= e(metode_label($k['metode'])) ?></dd>
      <dt>WhatsApp</dt><dd><?= e($k['mhs_wa']) ?></dd>
      <dt>TB / BB</dt><dd><?= (int)$k['tinggi_cm'] ?> cm / <?= e($k['berat_kg']) ?> kg · IMT <?= e(bmi($k['tinggi_cm'], $k['berat_kg'])) ?></dd>
      <dt>Obat dikonsumsi</dt><dd><?= $k['obat_dikonsumsi'] ? nl2br(e($k['obat_dikonsumsi'])) : '<span class="muted">Tidak ada</span>' ?></dd>
      <dt>Pembiayaan</dt><dd><?= $k['bpjs'] ? 'BPJS' : 'Umum (non-BPJS)' ?></dd>
      <?php if ($k['gejala']): ?>
        <dt>Gejala</dt>
        <dd><ul class="gejala-list">
          <?php foreach (triase_label_list($k['gejala']) as $g): ?><li class="g-<?= e($g['kat']) ?>"><?= e($g['teks']) ?></li><?php endforeach; ?>
        </ul></dd>
      <?php endif; ?>
      <dt>Keluhan</dt><dd><?= nl2br(e($k['keluhan'])) ?></dd>
      <?php if ($k['diagnosis']): ?><dt>Diagnosis</dt><dd><?= e($k['diagnosis']) ?></dd><?php endif; ?>
    </dl>
  </div>

  <div class="card">
    <?php if ($k['triase'] === 'kuning'): ?>
      <div class="alert alert-warning small">Triase <b>kuning</b>: wajib video call. Putuskan apakah cukup surat izin online atau pasien perlu kunjungan fisik ke MC.</div>
    <?php endif; ?>
    <?php if ($k['status'] === 'menunggu'): ?>
      <h3>Mulai konsultasi</h3>
      <p>Tombol di bawah memulai timer <?= e(durasi_label(DURASI_KONSULTASI_DETIK)) ?>. Anda dan pasien akan mendapat pengingat <?= e(durasi_label(NOTIF_SEBELUM_DETIK)) ?> sebelum waktu habis.</p>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="mulai">
        <button class="btn btn-primary btn-block">Mulai konsultasi</button>
      </form>
    <?php elseif ($k['status'] === 'berlangsung'): ?>
      <h3>Sisa waktu</h3>
      <div class="countdown" data-countdown="<?= $sisa ?>">--:--</div>
      <a class="btn btn-wa btn-block" target="_blank" rel="noopener" href="<?= e(wa_link($k['mhs_wa'], $waMsg)) ?>">
        Hubungi pasien via WhatsApp</a>
      <p class="small muted">Setelah selesai, isi hasil konsultasi di bawah.</p>
      <button type="button" class="btn btn-ghost btn-sm" data-minta-notif>🔔 Aktifkan notifikasi browser</button>
    <?php elseif ($k['status'] === 'selesai'): ?>
      <h3>Selesai</h3>
      <p class="muted">Diselesaikan <?= e($k['selesai_at']) ?> · Tindak lanjut:
        <b><?= $k['tindak_lanjut'] === 'kunjungan_fisik' ? 'Kunjungan fisik ke MC' : 'Selesai online' ?></b></p>
      <?php if ($surat): ?>
        <a class="btn btn-primary btn-block" href="<?= url('surat.php?id=' . $surat['id']) ?>">Lihat surat izin <?= e($surat['nomor_surat']) ?></a>
      <?php endif; ?>
      <?php if ($tagihan): ?>
        <p class="mt">Tagihan: <b><?= rupiah($tagihan['total']) ?></b> <?= tagihan_badge($tagihan['status']) ?></p>
      <?php endif; ?>
    <?php else: ?>
      <h3>Dibatalkan</h3>
      <p class="muted"><?= e($k['catatan_dokter']) ?></p>
    <?php endif; ?>

    <?php if (in_array($k['status'], ['menunggu', 'berlangsung'], true)): ?>
      <details class="mt">
        <summary class="small muted">Pasien tidak merespons? Batalkan</summary>
        <form method="post" class="form" data-confirm="Batalkan konsultasi ini?">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="batal">
          <input name="alasan" placeholder="Alasan pembatalan">
          <button class="btn btn-ghost btn-sm">Batalkan konsultasi</button>
        </form>
      </details>
    <?php endif; ?>
  </div>
</div>

<?php if ($k['status'] === 'berlangsung'): ?>
  <h2 class="section-title">Hasil konsultasi</h2>
  <form method="post" class="card form" data-confirm="Simpan hasil konsultasi? Data tidak dapat diubah setelah disimpan.">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="selesai">
    <label><?= $bolehResep ? 'Diagnosis' : 'Kesimpulan asesmen' ?>
      <input name="diagnosis" required maxlength="255" value="<?= e($_POST['diagnosis'] ?? '') ?>"
             placeholder="<?= $bolehResep ? 'Contoh: Febris / ISPA ringan' : 'Contoh: Stres akademik, kecemasan ringan' ?>">
    </label>
    <label>Catatan &amp; anjuran untuk pasien
      <textarea name="catatan" rows="3"><?= e($_POST['catatan'] ?? '') ?></textarea>
    </label>

    <fieldset class="radio-group">
      <legend>Tindak lanjut</legend>
      <label><input type="radio" name="tindak_lanjut" value="online" <?= $postTindak === 'online' ? 'checked' : '' ?>> Selesai online (boleh terbitkan surat izin)</label>
      <label><input type="radio" name="tindak_lanjut" value="kunjungan_fisik" <?= $postTindak === 'kunjungan_fisik' ? 'checked' : '' ?>> Pasien harus datang ke Medical Center</label>
    </fieldset>

    <?php if ($bolehResep): ?>
      <h3>Resep obat <span class="muted small">(opsional)</span></h3>
      <div id="obat-list">
        <div class="obat-row">
          <select name="obat_id[]">
            <option value="0">— Pilih obat —</option>
            <?php foreach ($obatMaster as $o): ?>
              <option value="<?= (int)$o['id'] ?>"><?= e($o['nama']) ?> (<?= e($o['satuan']) ?><?= $k['bpjs'] ? '' : ', ' . rupiah($o['harga']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <input type="number" name="obat_jumlah[]" min="1" max="100" placeholder="Jumlah">
          <input name="obat_dosis[]" placeholder="Dosis (500 mg)">
          <input name="obat_aturan[]" placeholder="Aturan (3x1 sesudah makan)">
          <button type="button" class="btn btn-ghost btn-sm remove-obat" aria-label="Hapus baris">×</button>
        </div>
      </div>
      <button type="button" id="add-obat" class="btn btn-ghost btn-sm">+ Tambah obat</button>
    <?php endif; ?>

    <div id="surat-section">
      <h3>Surat izin sakit</h3>
      <label class="check"><input type="checkbox" id="terbitkan_surat" name="terbitkan_surat" value="1" checked> Terbitkan surat izin sakit</label>
      <div id="surat-fields" class="form">
        <label>Nomor surat <span class="muted small">— diisi manual sesuai penomoran Medical Center</span>
          <input name="nomor_surat" value="<?= e($_POST['nomor_surat'] ?? '') ?>" maxlength="60" data-wajib-surat
                 placeholder="Contoh: 012/MC-ITS/SKS/XII/2026">
        </label>
        <?php if ($nomorTerakhir): ?>
          <p class="small muted" style="margin:-6px 0 0">Nomor terakhir yang diterbitkan: <b><?= e($nomorTerakhir['nomor_surat']) ?></b>
            (<?= e(date('d/m/Y H:i', strtotime($nomorTerakhir['created_at']))) ?>)</p>
        <?php endif; ?>
        <div class="grid-2">
          <label>Mulai tanggal <input type="date" name="tgl_mulai" value="<?= e($_POST['tgl_mulai'] ?? date('Y-m-d')) ?>"></label>
          <label>Lama istirahat (hari) <input type="number" name="lama_hari" min="1" max="<?= MAKS_HARI_IZIN ?>" value="<?= e($_POST['lama_hari'] ?? '1') ?>"></label>
        </div>
      </div>
    </div>
    <p class="small muted">Pasien <?= $k['bpjs'] ? '<b>BPJS</b>: tagihan otomatis gratis.' : '<b>non-BPJS</b>: tagihan = biaya sesi ' . rupiah($k['biaya_sesi']) . ' + harga obat, dibayar setelah konsultasi.' ?></p>
    <button class="btn btn-primary">Selesaikan &amp; kirim ke mahasiswa</button>
  </form>
<?php endif; ?>

<?php if ($resep): ?>
  <h2 class="section-title">Resep yang diberikan</h2>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Obat</th><th>Jumlah</th><th>Dosis</th><th>Aturan pakai</th></tr></thead>
      <tbody>
      <?php foreach ($resep as $r): ?>
        <tr><td><?= e($r['nama_obat']) ?></td><td><?= (int)$r['jumlah'] ?> <?= e($r['satuan']) ?></td><td><?= e($r['dosis']) ?></td><td><?= e($r['aturan_pakai']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
