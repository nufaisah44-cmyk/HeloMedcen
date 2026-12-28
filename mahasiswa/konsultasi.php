<?php
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('mahasiswa');
$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

// Batalkan booking (hanya saat masih menunggu)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'batal') {
    csrf_check();
    $st = $pdo->prepare("UPDATE konsultasi SET status = 'batal' WHERE id = ? AND mahasiswa_id = ? AND status = 'menunggu'");
    $st->execute([$id, $me['id']]);
    flash($st->rowCount() ? 'success' : 'warning',
          $st->rowCount() ? 'Booking dibatalkan.' : 'Booking tidak bisa dibatalkan karena konsultasi sudah dimulai.');
    redirect('mahasiswa/konsultasi.php?id=' . $id);
}

$st = $pdo->prepare("SELECT k.*, s.tanggal, s.jam_mulai, s.jam_selesai, p.nama AS poli_nama, p.kode AS poli_kode,
                            d.nama AS dokter_nama, d.no_wa AS dokter_wa, dp.profesi
                     FROM konsultasi k
                     JOIN sesi s  ON s.id = k.sesi_id
                     JOIN poli p  ON p.id = s.poli_id
                     JOIN users d ON d.id = k.dokter_id
                     LEFT JOIN dokter_profil dp ON dp.user_id = d.id
                     WHERE k.id = ? AND k.mahasiswa_id = ?");
$st->execute([$id, $me['id']]);
$k = $st->fetch();
if (!$k) {
    not_found();
}

$st = $pdo->prepare("SELECT COUNT(*) FROM konsultasi WHERE sesi_id = ? AND dokter_id = ? AND status <> 'batal' AND id <= ?");
$st->execute([$k['sesi_id'], $k['dokter_id'], $k['id']]);
$noAntrean = (int)$st->fetchColumn();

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

// ---------- Pengiriman obat ----------
$bisaPesanObat = $k['status'] === 'selesai' && $resep && $k['tindak_lanjut'] !== 'kunjungan_fisik';
$kirimErrors = [];
$profil = profil_mahasiswa((int)$me['id']);
$oldKirim = ['metode' => 'kirim', 'penerima' => $me['nama'], 'no_hp' => $me['no_wa'],
             'alamat' => (string)($profil['alamat'] ?? ''), 'catatan' => ''];

$st = $pdo->prepare('SELECT * FROM pengiriman WHERE konsultasi_id = ?');
$st->execute([$id]);
$kirim = $st->fetch() ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'pengiriman' && $bisaPesanObat && !$kirim) {
    csrf_check();
    foreach ($oldKirim as $f => $_) {
        $oldKirim[$f] = trim((string)($_POST[$f] ?? ''));
    }
    $hp = preg_replace('/[\s-]/', '', $oldKirim['no_hp']);
    if (!in_array($oldKirim['metode'], ['kirim', 'ambil'], true)) $kirimErrors[] = 'Pilih cara mendapatkan obat.';
    if ($oldKirim['metode'] === 'kirim') {
        if (mb_strlen($oldKirim['penerima']) < 3) $kirimErrors[] = 'Nama penerima wajib diisi.';
        if (!preg_match('/^(\+?62|0)8\d{7,12}$/', $hp)) $kirimErrors[] = 'Nomor HP penerima tidak valid.';
        if (mb_strlen($oldKirim['alamat']) < 15) $kirimErrors[] = 'Tulis alamat lengkap (jalan, nomor, kelurahan, kecamatan, kota).';
        if (mb_strlen($oldKirim['alamat']) > 500 || mb_strlen($oldKirim['catatan']) > 255) $kirimErrors[] = 'Alamat/catatan terlalu panjang.';
    }
    if (!$kirimErrors) {
        $isKirim = $oldKirim['metode'] === 'kirim';
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO pengiriman (konsultasi_id, metode, penerima, no_hp, alamat, catatan, status, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, \'diproses\', ?, ?)')
            ->execute([$id, $oldKirim['metode'], $isKirim ? $oldKirim['penerima'] : $me['nama'], $isKirim ? $hp : $me['no_wa'],
                       $isKirim ? $oldKirim['alamat'] : null, $isKirim ? ($oldKirim['catatan'] ?: null) : null, now(), now()]);
        $pid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO pengiriman_log (pengiriman_id, status, keterangan, created_at) VALUES (?, \'diproses\', ?, ?)')
            ->execute([$pid, $isKirim ? 'Alamat pengiriman diterima' : 'Pasien memilih ambil di apotek', now()]);
        if ($isKirim && !empty($_POST['simpan_alamat'])) {
            $pdo->prepare('UPDATE mahasiswa_profil SET alamat = ?, updated_at = ? WHERE user_id = ?')->execute([$oldKirim['alamat'], now(), $me['id']]);
        }
        $pdo->commit();
        flash('success', $isKirim ? 'Alamat tersimpan. Obat Anda sedang diproses apotek Medical Center.' : 'Pesanan obat diproses. Kami kabari saat siap diambil.');
        redirect('mahasiswa/konsultasi.php?id=' . $id . '#obat');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'terima' && $kirim && $kirim['status'] === 'dikirim') {
    csrf_check();
    pengiriman_ubah_status((int)$kirim['id'], 'diterima', 'Dikonfirmasi oleh pasien');
    flash('success', 'Terima kasih! Pengiriman obat ditandai sudah diterima. Semoga lekas sembuh 💚');
    redirect('mahasiswa/konsultasi.php?id=' . $id . '#obat');
}

$kirimLog = [];
if ($kirim) {
    $st = $pdo->prepare('SELECT * FROM pengiriman_log WHERE pengiriman_id = ? ORDER BY id');
    $st->execute([$kirim['id']]);
    foreach ($st->fetchAll() as $l) {
        $kirimLog[$l['status']] = $l;      // waktu terakhir tiap status
    }
}

$sisa  = sisa_detik($k['mulai_at']);
$waMsg = "Halo {$k['dokter_nama']}, saya {$me['nama']} (NRP {$me['username']}), kode booking {$k['kode_booking']}. "
       . 'Saya siap untuk konsultasi via ' . metode_label($k['metode']) . ' melalui HaloMedcen.';

// Gambar QRIS asli (jika sudah disimpan admin di assets/img/qris.png / .jpg)
$qrisFile = null;
foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
    if (is_file(__DIR__ . '/../assets/img/qris.' . $ext)) { $qrisFile = 'assets/img/qris.' . $ext; break; }
}
$perluBayar = $tagihan && $tagihan['status'] === 'belum_bayar';
if ($perluBayar && !$qrisFile) {
    $extraScripts = '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>document.querySelectorAll("[data-qris-demo]").forEach(function (el) {
  new QRCode(el, { text: el.dataset.qrisDemo, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
});</script>';
}

$pageTitle = 'Detail Konsultasi';
require __DIR__ . '/../includes/header.php';
?>
<?php if (in_array($k['status'], ['menunggu', 'berlangsung'], true)): ?>
  <div data-watch-id="<?= (int)$k['id'] ?>" data-watch-status="<?= e($k['status']) ?>" hidden></div>
<?php endif; ?>
<?php if ($kirim && $kirim['status'] !== 'diterima'): ?><div data-autorefresh="30" hidden></div><?php endif; ?>

<a class="back" href="<?= url('mahasiswa/dashboard.php') ?>">← Konsultasi saya</a>
<div class="page-head">
  <div>
    <h1>Konsultasi <?= e($k['kode_booking']) ?></h1>
    <p class="muted"><?= e($k['poli_nama']) ?> · <?= e(tgl_indo($k['tanggal'], true)) ?>, <?= jam($k['jam_mulai']) ?>–<?= jam($k['jam_selesai']) ?> WIB</p>
  </div>
  <div class="badges"><?= triase_badge($k['triase']) ?> <?= status_badge($k['status']) ?></div>
</div>

<ol class="timeline">
  <?php $urut = ['menunggu' => 1, 'berlangsung' => 2, 'selesai' => 3, 'batal' => 0][$k['status']]; ?>
  <li class="<?= $urut >= 1 ? 'done' : '' ?>">Booking</li>
  <li class="<?= $urut >= 2 ? 'done' : '' ?>">Konsultasi</li>
  <li class="<?= $urut >= 3 ? 'done' : '' ?>">Hasil &amp; tagihan</li>
</ol>

<div class="grid-2">
  <div class="card">
    <h3>Informasi</h3>
    <dl class="dl">
      <dt><?= e($k['profesi'] ?? 'Dokter') ?></dt><dd><?= e($k['dokter_nama']) ?></dd>
      <dt>Metode</dt><dd><?= e(metode_label($k['metode'])) ?></dd>
      <dt>No. antrean</dt><dd>#<?= $noAntrean ?></dd>
      <?php if ($k['triase']): ?>
        <dt>Triase</dt><dd><?= e(TRIASE_INFO[$k['triase']]['alur']) ?></dd>
        <dt>TB / BB</dt><dd><?= (int)$k['tinggi_cm'] ?> cm / <?= e($k['berat_kg']) ?> kg</dd>
      <?php endif; ?>
      <dt>Pembiayaan</dt><dd><?= $k['bpjs'] ? 'BPJS (gratis)' : 'Umum (bayar setelah konsultasi)' ?></dd>
      <dt>Keluhan</dt><dd><?= nl2br(e($k['keluhan'])) ?></dd>
    </dl>
  </div>

  <div class="card">
    <?php if ($k['status'] === 'menunggu'): ?>
      <h3>Menunggu <?= $k['poli_kode'] === 'psikologi' ? 'psikolog' : 'dokter' ?></h3>
      <p>Anda akan dihubungi lewat WhatsApp di nomor <b><?= e($me['no_wa']) ?></b> saat sesi dimulai. Halaman ini otomatis berganti begitu sesi dimulai.</p>
      <button type="button" class="btn btn-ghost btn-sm" data-minta-notif>🔔 Aktifkan notifikasi browser</button>
      <form method="post" class="mt" data-confirm="Batalkan booking ini?">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="batal">
        <button class="btn btn-ghost">Batalkan booking</button>
      </form>

    <?php elseif ($k['status'] === 'berlangsung'): ?>
      <h3>Konsultasi berlangsung</h3>
      <p class="muted">Sisa waktu</p>
      <div class="countdown" data-countdown="<?= $sisa ?>">--:--</div>
      <a class="btn btn-wa btn-block" data-disable-on-expire target="_blank" rel="noopener"
         href="<?= e(wa_link($k['dokter_wa'], $waMsg)) ?>">Buka WhatsApp <?= e($k['dokter_nama']) ?></a>
      <p class="small muted">Untuk video call, tekan ikon kamera di chat WhatsApp. Anda akan diberi pengingat <?= e(durasi_label(NOTIF_SEBELUM_DETIK)) ?> sebelum waktu habis.</p>
      <button type="button" class="btn btn-ghost btn-sm" data-minta-notif>🔔 Aktifkan notifikasi browser</button>

    <?php elseif ($k['status'] === 'selesai'): ?>
      <h3>Hasil konsultasi</h3>
      <?php if ($k['catatan_dokter']): ?><p><?= nl2br(e($k['catatan_dokter'])) ?></p><?php endif; ?>
      <?php if ($k['tindak_lanjut'] === 'kunjungan_fisik'): ?>
        <div class="alert alert-warning"><b>Anda diminta datang ke Medical Center ITS</b> untuk pemeriksaan langsung.
          Bawa kode booking <?= e($k['kode_booking']) ?>. Surat izin (bila diperlukan) diberikan saat pemeriksaan di MC.</div>
      <?php elseif ($surat): ?>
        <div class="alert alert-success">
          Surat izin sakit diterbitkan untuk <?= (int)$surat['lama_hari'] ?> hari
          (<?= e(tgl_indo($surat['tgl_mulai'])) ?> – <?= e(tgl_indo($surat['tgl_selesai'])) ?>).
        </div>
        <?php if (surat_terkunci($tagihan['status'] ?? null)): ?>
          <button class="btn btn-block" disabled>🔒 Surat izin terkunci</button>
          <p class="small">Surat bisa diunduh setelah tagihan <b><?= rupiah($tagihan['total']) ?></b> dibayar.
            <?php if (PAYMENT_MODE === 'otomatis'): ?><a href="<?= url('bayar.php?k=' . $k['id']) ?>"><b>Bayar sekarang →</b></a>
            <?php else: ?><a href="#bayar">Lihat cara pembayaran ↓</a><?php endif; ?></p>
        <?php else: ?>
          <a class="btn btn-primary btn-block" href="<?= url('surat.php?id=' . $surat['id']) ?>">Lihat &amp; unduh surat izin (PDF)</a>
          <p class="small muted">Unggah PDF ini ke myITS Academics sebagai bukti izin sakit.</p>
        <?php endif; ?>
      <?php else: ?>
        <p class="muted">Tidak ada surat izin untuk konsultasi ini.</p>
      <?php endif; ?>

    <?php else: ?>
      <h3>Dibatalkan</h3>
      <p class="muted"><?= e($k['catatan_dokter'] ?: 'Booking ini telah dibatalkan.') ?></p>
    <?php endif; ?>
  </div>
</div>

<?php if ($resep): ?>
  <h2 class="section-title">Resep obat</h2>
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

  <h2 class="section-title" id="obat">Pengiriman obat</h2>
  <?php if (!$bisaPesanObat): ?>
    <p class="small muted">Obat diberikan langsung saat Anda datang ke Medical Center ITS.</p>
  <?php elseif (!$kirim): ?>
    <?php foreach ($kirimErrors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="card form kirim-form">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="pengiriman">
      <p class="muted" style="margin:0">Bagaimana Anda ingin menerima obat?</p>
      <div class="metode-obat" data-metode-obat>
        <label class="kanal"><input type="radio" name="metode" value="kirim" <?= $oldKirim['metode'] === 'kirim' ? 'checked' : '' ?>>
          <span><b>🛵 Antar ke alamat</b><small>Obat dikirim ke kos / rumah Anda</small></span></label>
        <label class="kanal"><input type="radio" name="metode" value="ambil" <?= $oldKirim['metode'] === 'ambil' ? 'checked' : '' ?>>
          <span><b>🏥 Ambil di apotek MC</b><small><?= e(MC_LOKASI) ?></small></span></label>
      </div>
      <div data-alamat-fields>
        <div class="grid-2">
          <label>Nama penerima <input name="penerima" value="<?= e($oldKirim['penerima']) ?>"></label>
          <label>No. HP penerima <input name="no_hp" value="<?= e($oldKirim['no_hp']) ?>" inputmode="tel"></label>
        </div>
        <label>Alamat lengkap
          <textarea name="alamat" rows="3" maxlength="500" placeholder="Nama jalan, nomor rumah/kos, RT/RW, kelurahan, kecamatan, kota, kode pos"><?= e($oldKirim['alamat']) ?></textarea>
        </label>
        <label>Patokan / catatan untuk kurir (opsional)
          <input name="catatan" value="<?= e($oldKirim['catatan']) ?>" maxlength="255" placeholder="Contoh: kos pagar hijau, titip ke penjaga">
        </label>
        <label class="check"><input type="checkbox" name="simpan_alamat" value="1" checked> Simpan sebagai alamat default di profil</label>
      </div>
      <button class="btn btn-primary">Pesan obat</button>
    </form>
  <?php else: ?>
    <?php
      $langkah = langkah_pengiriman($kirim['metode']);
      $keys = array_keys($langkah);
      $posisi = array_search($kirim['status'], $keys, true);
    ?>
    <div class="card tracker-card">
      <div class="tracker-head">
        <div>
          <div class="muted small"><?= $kirim['metode'] === 'kirim' ? 'Diantar ke alamat' : 'Ambil di apotek Medical Center' ?> · Kode <?= e($k['kode_booking']) ?></div>
          <h3 style="margin:4px 0 0"><?= e(pengiriman_label($kirim['metode'], $kirim['status'])) ?></h3>
        </div>
        <?= pengiriman_badge($kirim['metode'], $kirim['status']) ?>
      </div>
      <ol class="tracker">
        <?php foreach ($keys as $i => $s): $done = $i <= $posisi; ?>
          <li class="<?= $done ? 'done' : '' ?><?= $i === $posisi ? ' now' : '' ?>">
            <span class="t-ic"><?= $langkah[$s][1] ?></span>
            <div>
              <b><?= e($langkah[$s][0]) ?></b>
              <?php if (isset($kirimLog[$s])): ?>
                <div class="small muted"><?= e(date('d/m/Y H:i', strtotime($kirimLog[$s]['created_at']))) ?>
                  <?= $kirimLog[$s]['keterangan'] ? ' · ' . e($kirimLog[$s]['keterangan']) : '' ?></div>
              <?php endif; ?>
              <?php if ($s === 'dikirim' && $done && $kirim['kurir']): ?>
                <div class="small">Kurir: <b><?= e($kirim['kurir']) ?></b><?= $kirim['no_resi'] ? ' · Resi/kontak: <b>' . e($kirim['no_resi']) . '</b>' : '' ?></div>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if ($kirim['metode'] === 'kirim'): ?>
        <div class="tracker-addr small"><b><?= e($kirim['penerima']) ?></b> · <?= e($kirim['no_hp']) ?><br><?= nl2br(e($kirim['alamat'])) ?>
          <?= $kirim['catatan'] ? '<br><span class="muted">Catatan: ' . e($kirim['catatan']) . '</span>' : '' ?></div>
      <?php endif; ?>
      <?php if ($kirim['status'] === 'dikirim'): ?>
        <form method="post" data-confirm="Obat sudah Anda terima?">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="terima">
          <button class="btn btn-primary">✓ Obat sudah saya terima</button>
        </form>
      <?php endif; ?>
      <p class="small muted" style="margin:0">Setiap perubahan status juga dikabarkan lewat WhatsApp.</p>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($tagihan): ?>
  <h2 class="section-title">Tagihan</h2>
  <div class="card tagihan">
    <div class="tagihan-row"><span>Biaya sesi <?= e($k['poli_nama']) ?></span><span><?= rupiah($tagihan['biaya_sesi']) ?></span></div>
    <?php foreach ($resep as $r): ?>
      <div class="tagihan-row small muted"><span><?= e($r['nama_obat']) ?> × <?= (int)$r['jumlah'] ?></span><span><?= rupiah($r['harga_satuan'] * $r['jumlah']) ?></span></div>
    <?php endforeach; ?>
    <div class="tagihan-row"><span>Biaya obat</span><span><?= rupiah($tagihan['biaya_obat']) ?></span></div>
    <?php if ($tagihan['bpjs']): ?>
      <div class="tagihan-row"><span>Ditanggung BPJS</span><span>− <?= rupiah($tagihan['biaya_sesi'] + $tagihan['biaya_obat']) ?></span></div>
    <?php endif; ?>
    <div class="tagihan-row total"><span>Total dibayar</span><span><?= rupiah($tagihan['total']) ?></span></div>
    <div class="tagihan-foot">
      <?= tagihan_badge($tagihan['status']) ?>
      <?php if ($tagihan['status'] === 'lunas'): ?>
        <span class="small muted">Dibayar <?= e(date('d/m/Y H:i', strtotime((string)$tagihan['dibayar_at']))) ?>
          · <?= e(metode_bayar_label($tagihan['metode_bayar'] ?? null)) ?><?= !empty($tagihan['ref_bayar']) ? ' · ref. ' . e($tagihan['ref_bayar']) : '' ?></span>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($perluBayar): ?>
    <h2 class="section-title" id="bayar">Pembayaran</h2>
    <?php if (PAYMENT_MODE === 'otomatis'): ?>
      <div class="card bayar-cta">
        <div>
          <div class="muted small">Total tagihan · Kode <?= e($k['kode_booking']) ?></div>
          <div style="font-size:1.7rem;font-weight:800"><?= rupiah($tagihan['total']) ?></div>
          <div class="small">Bayar dengan QRIS atau transfer bank.
            <?= $surat ? '<b>Surat izin terbuka otomatis</b> begitu pembayaran berhasil.' : 'Status lunas tercatat otomatis.' ?></div>
        </div>
        <a class="btn btn-primary" href="<?= url('bayar.php?k=' . $k['id']) ?>">💳 Bayar sekarang</a>
      </div>
    <?php else: ?>
    <?php if ($surat): ?>
      <div class="alert alert-warning">🔒 Surat izin sakit Anda akan <b>terbuka otomatis</b> setelah admin mengonfirmasi pembayaran.
        Anda juga akan dikabari lewat WhatsApp.</div>
    <?php endif; ?>
    <div class="bayar-grid">
      <div class="card bayar-qris">
        <h3>Scan QRIS</h3>
        <p class="small muted">Bisa dibayar dengan semua aplikasi bank &amp; e-wallet (GoPay, OVO, DANA, ShopeePay, m-banking).</p>
        <?php if ($qrisFile): ?>
          <img src="<?= url($qrisFile) ?>" alt="QRIS <?= e(QRIS_NAMA_MERCHANT) ?>" class="qris-img">
        <?php else: ?>
          <div class="qris-frame">
            <div class="qris-head">QRIS</div>
            <div class="qris-code" data-qris-demo="DEMO-QRIS|<?= e(APP_NAME) ?>|<?= e($k['kode_booking']) ?>|<?= (int)$tagihan['total'] ?>"></div>
            <div class="qris-merchant"><?= e(QRIS_NAMA_MERCHANT) ?></div>
          </div>
          <p class="small demo-note">⚠️ QR contoh untuk demo — bukan QRIS asli. Simpan gambar QRIS resmi di <code>assets/img/qris.png</code>.</p>
        <?php endif; ?>
        <div class="bayar-total">Nominal: <b><?= rupiah($tagihan['total']) ?></b></div>
      </div>

      <div class="card">
        <h3>Transfer bank</h3>
        <p class="small muted">Transfer tepat sebesar <b><?= rupiah($tagihan['total']) ?></b> dan tulis kode <b><?= e($k['kode_booking']) ?></b> pada berita transfer.</p>
        <div class="rekening-list">
          <?php foreach (REKENING_PEMBAYARAN as $rek): ?>
            <div class="rekening">
              <div>
                <div class="small muted"><?= e($rek['bank']) ?></div>
                <div class="rek-no"><?= e($rek['nomor']) ?></div>
                <div class="small">a.n. <?= e($rek['atas_nama']) ?></div>
              </div>
              <button type="button" class="btn btn-ghost btn-sm" data-salin="<?= e($rek['nomor']) ?>">Salin</button>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="small mt"><?= e(INFO_PEMBAYARAN) ?></p>
      </div>
    </div>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
