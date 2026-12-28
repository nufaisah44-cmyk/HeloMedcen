<?php
// Tampilan surat izin sakit + unduh PDF (html2pdf.js) + QR validasi tanda tangan (qrcode.js)
require __DIR__ . '/includes/bootstrap.php';
$me = require_role('mahasiswa', 'dokter', 'admin');
$id = (int)($_GET['id'] ?? 0);

$st = db()->prepare("SELECT si.*, k.mahasiswa_id, k.dokter_id, k.kode_booking, k.selesai_at,
                            m.nama AS mhs_nama, m.username AS nrp,
                            d.nama AS dokter_nama, dp.no_sip, dp.profesi, p.nama AS poli_nama, p.kode AS poli_kode
                     FROM surat_izin si
                     JOIN konsultasi k ON k.id = si.konsultasi_id
                     JOIN sesi s ON s.id = k.sesi_id
                     JOIN poli p ON p.id = s.poli_id
                     JOIN users m ON m.id = k.mahasiswa_id
                     JOIN users d ON d.id = k.dokter_id
                     LEFT JOIN dokter_profil dp ON dp.user_id = d.id
                     WHERE si.id = ?");
$st->execute([$id]);
$s = $st->fetch();
if (!$s) {
    not_found();
}
// Hanya pemilik surat, dokter penerbit, atau admin
if (($me['role'] === 'mahasiswa' && (int)$s['mahasiswa_id'] !== (int)$me['id'])
    || ($me['role'] === 'dokter' && (int)$s['dokter_id'] !== (int)$me['id'])) {
    http_response_code(403);
    exit('Akses ditolak.');
}
// Pasien non-BPJS baru bisa membuka/mengunduh surat setelah tagihan lunas
if ($me['role'] === 'mahasiswa') {
    $st = db()->prepare('SELECT status FROM tagihan WHERE konsultasi_id = ?');
    $st->execute([$s['konsultasi_id']]);
    if (surat_terkunci($st->fetchColumn() ?: null)) {
        flash('warning', 'Surat izin bisa diunduh setelah tagihan dibayar. Silakan selesaikan pembayaran terlebih dahulu.');
        redirect('mahasiswa/konsultasi.php?id=' . $s['konsultasi_id'] . '#bayar');
    }
}

$verifyUrl = app_url('verifikasi.php?kode=' . $s['kode_verifikasi']);
$fileName  = 'Surat-Izin-Sakit-' . $s['nrp'] . '-' . $s['tgl_mulai'] . '.pdf';
$pemeriksa = $s['poli_kode'] === 'psikologi' ? 'Psikolog Pemeriksa' : 'Dokter Pemeriksa';

$pageTitle = 'Surat Izin Sakit';
$extraScripts = '
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
  (function () {
    var paper = document.getElementById("paper");
    new QRCode(document.getElementById("qr"), {
      text: paper.dataset.verify, width: 104, height: 104,
      colorDark: "#0b2530", colorLight: "#ffffff", correctLevel: QRCode.CorrectLevel.M
    });
    document.getElementById("btn-pdf").addEventListener("click", function () {
      var btn = this; btn.disabled = true; btn.textContent = "Menyiapkan PDF…";
      html2pdf().set({
        margin: 0, filename: paper.dataset.filename,
        image: { type: "jpeg", quality: 0.98 },
        html2canvas: { scale: 2, useCORS: true },
        jsPDF: { unit: "mm", format: "a4", orientation: "portrait" }
      }).from(paper).save().then(function () {
        btn.disabled = false; btn.textContent = "Unduh PDF";
      });
    });
  })();
</script>';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head no-print">
  <div>
    <h1>Surat izin sakit</h1>
    <p class="muted">Unduh PDF lalu unggah ke myITS Academics. Keaslian surat dapat dicek dengan memindai QR.</p>
  </div>
  <div class="actions">
    <button id="btn-pdf" class="btn btn-primary">Unduh PDF</button>
    <button class="btn btn-ghost" onclick="window.print()">Cetak</button>
  </div>
</div>

<div class="paper-wrap">
  <div id="paper" class="paper" data-verify="<?= e($verifyUrl) ?>" data-filename="<?= e($fileName) ?>">
    <div class="kop">
      <div class="kop-logo">+</div>
      <div>
        <div class="kop-1"><?= e(INSTANSI) ?></div>
        <div class="kop-2"><?= e(INSTANSI_SUB) ?></div>
        <div class="kop-3"><?= e(INSTANSI_ALAMAT) ?> · Layanan telekonsultasi <?= e(APP_NAME) ?></div>
      </div>
    </div>

    <h2 class="surat-title">SURAT KETERANGAN SAKIT</h2>
    <div class="surat-no">Nomor: <?= e($s['nomor_surat']) ?></div>

    <p>Yang bertanda tangan di bawah ini, <?= e(strtolower($pemeriksa)) ?> pada <?= e($s['poli_nama']) ?> <?= e(ucwords(strtolower(INSTANSI . ' ' . INSTANSI_SUB))) ?>,
       menerangkan bahwa:</p>
    <table class="surat-data">
      <tr><td>Nama</td><td>:</td><td><b><?= e($s['mhs_nama']) ?></b></td></tr>
      <tr><td>NRP</td><td>:</td><td><?= e($s['nrp']) ?></td></tr>
      <tr><td>Program Studi</td><td>:</td><td><?= e(PRODI) ?></td></tr>
      <tr><td>Kode Konsultasi</td><td>:</td><td><?= e($s['kode_booking']) ?></td></tr>
    </table>
    <p>Telah menjalani pemeriksaan melalui layanan telekonsultasi pada <?= e(tgl_indo($s['selesai_at'], true)) ?>
       dan berdasarkan hasil pemeriksaan tersebut, yang bersangkutan dalam keadaan <b>sakit</b> sehingga perlu
       beristirahat selama <b><?= (int)$s['lama_hari'] ?> (<?= e(terbilang_hari((int)$s['lama_hari'])) ?>) hari</b>,
       terhitung mulai tanggal <b><?= e(tgl_indo($s['tgl_mulai'])) ?></b> sampai dengan <b><?= e(tgl_indo($s['tgl_selesai'])) ?></b>.</p>
    <p>Demikian surat keterangan ini dibuat untuk dapat dipergunakan sebagaimana mestinya.</p>

    <div class="ttd">
      <div class="ttd-box">
        <div><?= e(KOTA_SURAT) ?>, <?= e(tgl_indo($s['created_at'])) ?></div>
        <div><?= e($pemeriksa) ?>,</div>
        <div id="qr" class="qr"></div>
        <div class="ttd-nama"><?= e($s['dokter_nama']) ?></div>
        <div class="small"><?= e($s['no_sip']) ?></div>
      </div>
    </div>

    <div class="surat-foot">
      Dokumen ini ditandatangani secara elektronik. Pindai QR code atau buka
      <?= e(app_url('verifikasi.php')) ?> dan masukkan kode <b><?= e($s['kode_verifikasi']) ?></b> untuk memeriksa keasliannya.
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
