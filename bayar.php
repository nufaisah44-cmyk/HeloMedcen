<?php
// =====================================================================
//  Halaman gateway pembayaran — VERSI SIMULASI untuk demo.
//  Di versi nyata halaman ini diganti payment gateway (mis. Midtrans / Xendit)
//  yang memanggil tagihan_tandai_lunas() lewat notifikasi otomatis (webhook).
// =====================================================================
require __DIR__ . '/includes/bootstrap.php';
$me  = require_role('mahasiswa');
$pdo = db();
$kid = (int)($_GET['k'] ?? 0);

if (PAYMENT_MODE !== 'otomatis') {
    not_found();
}

$st = $pdo->prepare("SELECT t.*, k.kode_booking, k.id AS konsultasi_id, p.nama AS poli_nama, si.id AS surat_id
                     FROM tagihan t
                     JOIN konsultasi k ON k.id = t.konsultasi_id
                     JOIN sesi s ON s.id = k.sesi_id
                     JOIN poli p ON p.id = s.poli_id
                     LEFT JOIN surat_izin si ON si.konsultasi_id = k.id
                     WHERE k.id = ? AND k.mahasiswa_id = ?");
$st->execute([$kid, $me['id']]);
$t = $st->fetch();
if (!$t) {
    not_found();
}
$kembali = 'mahasiswa/konsultasi.php?id=' . $kid . '#bayar';
if ($t['status'] !== 'belum_bayar') {
    flash('success', 'Tagihan ini sudah ' . ($t['status'] === 'gratis' ? 'ditanggung BPJS' : 'lunas') . '.');
    redirect($kembali);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $metode = (string)($_POST['metode'] ?? '');
    if (in_array($metode, ['qris', 'transfer'], true)) {
        $ref = 'SIM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        tagihan_tandai_lunas((int)$t['id'], $metode, $ref);
        flash('success', 'Pembayaran ' . rupiah($t['total']) . ' berhasil (ref. ' . $ref . ').'
            . ($t['surat_id'] ? ' Surat izin sakit Anda sudah bisa diunduh.' : ''));
    }
    redirect($kembali);
}

$qrisFile = null;
foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
    if (is_file(__DIR__ . '/assets/img/qris.' . $ext)) { $qrisFile = 'assets/img/qris.' . $ext; break; }
}
if (!$qrisFile) {
    $extraScripts = '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>document.querySelectorAll("[data-qris-demo]").forEach(function (el) {
  new QRCode(el, { text: el.dataset.qrisDemo, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });
});</script>';
}

$pageTitle = 'Pembayaran';
require __DIR__ . '/includes/header.php';
?>
<a class="back" href="<?= url($kembali) ?>">← Kembali ke konsultasi</a>
<div class="gateway">
  <div class="card gw-card">
    <div class="gw-head">
      <div><span class="gw-brand">🔒 Pembayaran aman</span><div class="small muted">Halaman pembayaran <?= e(APP_NAME) ?></div></div>
      <span class="badge badge-menunggu">Mode simulasi</span>
    </div>

    <div class="gw-order">
      <div><span class="muted small">Merchant</span><b><?= e(QRIS_NAMA_MERCHANT) ?></b></div>
      <div><span class="muted small">Kode pesanan</span><b><?= e($t['kode_booking']) ?></b></div>
      <div><span class="muted small">Layanan</span><b><?= e($t['poli_nama']) ?></b></div>
      <div class="gw-total"><span class="muted small">Total bayar</span><b><?= rupiah($t['total']) ?></b></div>
    </div>
    <p class="small muted gw-timer">Selesaikan pembayaran dalam <b data-cd-bayar="<?= BAYAR_BATAS_MENIT * 60 ?>"><?= BAYAR_BATAS_MENIT ?>:00</b></p>

    <div class="gw-tabs" data-gw-tabs>
      <label class="kanal"><input type="radio" name="gw" value="qris" checked><span><b>QRIS</b><small>GoPay, OVO, DANA, ShopeePay, m-banking</small></span></label>
      <label class="kanal"><input type="radio" name="gw" value="transfer"><span><b>Transfer bank</b><small>Mandiri, BNI</small></span></label>
    </div>

    <div class="gw-pane" data-pane="qris">
      <?php if ($qrisFile): ?>
        <img src="<?= url($qrisFile) ?>" alt="QRIS" class="qris-img">
      <?php else: ?>
        <div class="qris-frame"><div class="qris-head">QRIS</div>
          <div class="qris-code" data-qris-demo="DEMO-QRIS|<?= e(APP_NAME) ?>|<?= e($t['kode_booking']) ?>|<?= (int)$t['total'] ?>"></div>
          <div class="qris-merchant"><?= e(QRIS_NAMA_MERCHANT) ?></div></div>
      <?php endif; ?>
      <p class="small muted">Pindai dengan aplikasi e-wallet atau m-banking Anda.</p>
    </div>
    <div class="gw-pane" data-pane="transfer" hidden>
      <div class="rekening-list">
        <?php foreach (REKENING_PEMBAYARAN as $rek): ?>
          <div class="rekening"><div><div class="small muted"><?= e($rek['bank']) ?></div><div class="rek-no"><?= e($rek['nomor']) ?></div>
            <div class="small">a.n. <?= e($rek['atas_nama']) ?></div></div>
            <button type="button" class="btn btn-ghost btn-sm" data-salin="<?= e($rek['nomor']) ?>">Salin</button></div>
        <?php endforeach; ?>
      </div>
      <p class="small muted">Transfer tepat <b><?= rupiah($t['total']) ?></b>, berita: <b><?= e($t['kode_booking']) ?></b>.</p>
    </div>

    <form method="post" class="gw-sim">
      <?= csrf_field() ?><input type="hidden" name="metode" value="qris" data-gw-metode>
      <button class="btn btn-primary btn-block">✅ Simulasikan pembayaran berhasil</button>
    </form>
    <p class="small demo-note">Mode demo: tidak ada uang yang ditarik. Tombol di atas meniru notifikasi "pembayaran berhasil"
      dari payment gateway — tagihan langsung lunas dan surat izin terbuka otomatis, tanpa konfirmasi admin.</p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
