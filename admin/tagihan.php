<?php
// Tagihan pasien non-BPJS: admin menandai lunas setelah pembayaran diterima di kasir.
// (Tidak menampilkan data medis — hanya nama, layanan, dan nominal.)
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id   = (int)($_POST['id'] ?? 0);
    $aksi = (string)($_POST['aksi'] ?? '');
    if ($aksi === 'lunas') {
        tagihan_tandai_lunas($id, 'admin');      // pelunasan manual (cadangan, mis. bayar tunai di kasir)
        flash('success', 'Tagihan ditandai lunas. Pasien dikabari lewat WhatsApp.');
    } elseif ($aksi === 'batal_lunas') {
        $st = $pdo->prepare("UPDATE tagihan SET status = 'belum_bayar', metode_bayar = NULL, ref_bayar = NULL, dibayar_at = NULL WHERE id = ? AND status = 'lunas'");
        $st->execute([$id]);
        flash('success', 'Status lunas dibatalkan.');
    }
    redirect('admin/tagihan.php?status=' . urlencode((string)($_GET['status'] ?? 'belum_bayar')));
}

$filter = (string)($_GET['status'] ?? 'belum_bayar');
if (!in_array($filter, ['belum_bayar', 'lunas', 'gratis', 'semua'], true)) {
    $filter = 'belum_bayar';
}
$sql = "SELECT t.*, k.kode_booking, k.selesai_at, m.nama AS mhs_nama, m.username AS nrp, p.nama AS poli_nama
        FROM tagihan t
        JOIN konsultasi k ON k.id = t.konsultasi_id
        JOIN users m ON m.id = k.mahasiswa_id
        JOIN sesi s ON s.id = k.sesi_id
        JOIN poli p ON p.id = s.poli_id";
$params = [];
if ($filter !== 'semua') {
    $sql .= ' WHERE t.status = ?';
    $params[] = $filter;
}
$sql .= ' ORDER BY t.id DESC LIMIT 200';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$ringkas = $pdo->query("SELECT
    COALESCE(SUM(CASE WHEN status = 'belum_bayar' THEN total END), 0) AS piutang,
    COALESCE(SUM(CASE WHEN status = 'lunas' THEN total END), 0) AS diterima,
    COALESCE(SUM(CASE WHEN status = 'gratis' THEN biaya_sesi + biaya_obat END), 0) AS bpjs
    FROM tagihan")->fetch();

$pageTitle = 'Admin · Tagihan';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>Tagihan</h1>
    <p class="muted"><?= PAYMENT_MODE === 'otomatis'
      ? 'Pembayaran QRIS/transfer lewat gateway tercatat LUNAS otomatis. Tombol "Tandai lunas" hanya untuk pembayaran tunai di kasir.'
      : 'Mode manual: tandai lunas setelah pembayaran pasien diterima.' ?></p>
  </div>
</div>

<div class="stats stats-3">
  <div class="stat"><b><?= rupiah($ringkas['piutang']) ?></b><span>Belum dibayar</span></div>
  <div class="stat"><b><?= rupiah($ringkas['diterima']) ?></b><span>Sudah diterima</span></div>
  <div class="stat"><b><?= rupiah($ringkas['bpjs']) ?></b><span>Ditanggung BPJS</span></div>
</div>

<div class="tabs">
  <?php foreach (['belum_bayar' => 'Belum dibayar', 'lunas' => 'Lunas', 'gratis' => 'BPJS', 'semua' => 'Semua'] as $k => $label): ?>
    <a class="<?= $filter === $k ? 'active' : '' ?>" href="<?= url('admin/tagihan.php?status=' . $k) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>Kode</th><th>Mahasiswa</th><th>Layanan</th><th>Sesi</th><th>Obat</th><th>Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $t): ?>
      <tr>
        <td><?= e($t['kode_booking']) ?><br><span class="muted small"><?= e(tgl_indo((string)$t['selesai_at'])) ?></span></td>
        <td><?= e($t['mhs_nama']) ?><br><span class="muted small"><?= e($t['nrp']) ?></span></td>
        <td><?= e($t['poli_nama']) ?></td>
        <td><?= rupiah($t['biaya_sesi']) ?></td>
        <td><?= rupiah($t['biaya_obat']) ?></td>
        <td><b><?= rupiah($t['total']) ?></b></td>
        <td><?= tagihan_badge($t['status']) ?>
          <?php if ($t['status'] === 'lunas'): ?><br><span class="small muted"><?= e(metode_bayar_label($t['metode_bayar'])) ?><?= $t['ref_bayar'] ? '<br>' . e($t['ref_bayar']) : '' ?></span><?php endif; ?></td>
        <td>
          <?php if ($t['status'] === 'belum_bayar'): ?>
            <form method="post" data-confirm="Tandai tagihan <?= e($t['kode_booking']) ?> lunas?">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="lunas"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <button class="btn btn-primary btn-sm">Tandai lunas</button>
            </form>
          <?php elseif ($t['status'] === 'lunas'): ?>
            <form method="post" data-confirm="Batalkan status lunas?">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="batal_lunas"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <button class="btn btn-ghost btn-sm">Batalkan</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted">Tidak ada tagihan.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
