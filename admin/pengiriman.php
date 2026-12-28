<?php
// Admin / apotek MC: memproses pesanan obat & memperbarui tracker pengiriman.
// Hanya menampilkan data yang dibutuhkan untuk menyiapkan & mengantar obat (tanpa keluhan/diagnosis).
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('admin');
$pdo = db();
$errors = [];
$filter = (string)($_GET['f'] ?? 'aktif');
if (!in_array($filter, ['aktif', 'selesai', 'semua'], true)) $filter = 'aktif';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pid  = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM pengiriman WHERE id = ?');
    $st->execute([$pid]);
    $p = $st->fetch();

    if ($p && ($_POST['aksi'] ?? '') === 'lanjut') {
        $next = status_berikutnya($p['metode'], $p['status']);
        $kurir = trim((string)($_POST['kurir'] ?? ''));
        $resi  = trim((string)($_POST['no_resi'] ?? ''));
        $ket   = trim((string)($_POST['keterangan'] ?? ''));
        if (!$next) {
            $errors[] = 'Pengiriman ini sudah selesai.';
        } elseif ($next === 'dikirim' && mb_strlen($kurir) < 2) {
            $errors[] = 'Isi nama kurir sebelum menandai obat dikirim.';
        } else {
            if ($next === 'dikirim') {
                $pdo->prepare('UPDATE pengiriman SET kurir = ?, no_resi = ? WHERE id = ?')->execute([$kurir, $resi ?: null, $pid]);
            }
            pengiriman_ubah_status($pid, $next, mb_substr($ket, 0, 255));
            flash('success', 'Status diperbarui: ' . pengiriman_label($p['metode'], $next) . '. Pasien dikabari lewat WhatsApp.');
            redirect('admin/pengiriman.php?f=' . $filter);
        }
    }
}

$where = $filter === 'aktif' ? "WHERE pg.status <> 'diterima'" : ($filter === 'selesai' ? "WHERE pg.status = 'diterima'" : '');
$rows = $pdo->query("SELECT pg.*, k.kode_booking, k.bpjs, m.nama AS mhs_nama, m.username AS nrp, t.status AS tagihan_status, t.total
                     FROM pengiriman pg
                     JOIN konsultasi k ON k.id = pg.konsultasi_id
                     JOIN users m ON m.id = k.mahasiswa_id
                     LEFT JOIN tagihan t ON t.konsultasi_id = k.id
                     $where
                     ORDER BY (pg.status = 'diterima'), pg.id DESC LIMIT 100")->fetchAll();

$obatBy = [];
if ($rows) {
    $ids = array_column($rows, 'konsultasi_id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT konsultasi_id, nama_obat, jumlah, satuan FROM resep WHERE konsultasi_id IN ($in) ORDER BY id");
    $st->execute($ids);
    foreach ($st->fetchAll() as $o) $obatBy[$o['konsultasi_id']][] = $o;
}
$hitung = $pdo->query("SELECT SUM(status <> 'diterima') aktif, SUM(status = 'diterima') selesai, SUM(metode = 'kirim' AND status = 'dikirim') jalan FROM pengiriman")->fetch();

$pageTitle = 'Admin · Pengiriman Obat';
require __DIR__ . '/../includes/header.php';
?>
<div data-autorefresh="60" hidden></div>
<div class="page-head">
  <div>
    <h1>Pengiriman obat</h1>
    <p class="muted">Siapkan obat sesuai resep, lalu perbarui status. Setiap perubahan otomatis dikabarkan ke pasien lewat WhatsApp.</p>
  </div>
</div>

<div class="stats stats-3">
  <div class="stat"><b><?= (int)$hitung['aktif'] ?></b><span>Perlu diproses</span></div>
  <div class="stat"><b><?= (int)$hitung['jalan'] ?></b><span>Sedang diantar</span></div>
  <div class="stat"><b><?= (int)$hitung['selesai'] ?></b><span>Selesai</span></div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

<div class="tabs">
  <?php foreach (['aktif' => 'Perlu diproses', 'selesai' => 'Selesai', 'semua' => 'Semua'] as $f => $lbl): ?>
    <a class="<?= $filter === $f ? 'active' : '' ?>" href="<?= url('admin/pengiriman.php?f=' . $f) ?>"><?= e($lbl) ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$rows): ?><div class="empty">Tidak ada pesanan obat.</div><?php endif; ?>

<div class="kirim-grid">
<?php foreach ($rows as $r): $next = status_berikutnya($r['metode'], $r['status']); ?>
  <div class="card kirim-card">
    <div class="tracker-head">
      <div>
        <div class="muted small">Kode <?= e($r['kode_booking']) ?> · <?= e(date('d/m H:i', strtotime($r['created_at']))) ?></div>
        <b style="font-size:1.05rem"><?= e($r['mhs_nama']) ?></b> <span class="muted small"><?= e($r['nrp']) ?></span>
      </div>
      <?= pengiriman_badge($r['metode'], $r['status']) ?>
    </div>

    <div class="small">
      <b>Obat:</b>
      <?php foreach ($obatBy[$r['konsultasi_id']] ?? [] as $o): ?>
        <span class="chip"><?= e($o['nama_obat']) ?> × <?= (int)$o['jumlah'] ?> <?= e($o['satuan']) ?></span>
      <?php endforeach; ?>
    </div>

    <?php if ($r['metode'] === 'kirim'): ?>
      <div class="tracker-addr small"><b>🛵 <?= e($r['penerima']) ?></b> · <?= e($r['no_hp']) ?><br><?= nl2br(e($r['alamat'])) ?>
        <?= $r['catatan'] ? '<br><span class="muted">Catatan: ' . e($r['catatan']) . '</span>' : '' ?></div>
    <?php else: ?>
      <div class="tracker-addr small"><b>🏥 Diambil sendiri di apotek MC</b> · <?= e($r['no_hp']) ?></div>
    <?php endif; ?>

    <div class="small">Tagihan: <?= $r['tagihan_status'] ? tagihan_badge($r['tagihan_status']) . ($r['tagihan_status'] === 'belum_bayar' ? ' ' . rupiah($r['total']) : '') : '-' ?>
      <?= $r['kurir'] ? ' · Kurir: <b>' . e($r['kurir']) . '</b>' . ($r['no_resi'] ? ' (' . e($r['no_resi']) . ')' : '') : '' ?></div>

    <?php if ($next): ?>
      <form method="post" class="form kirim-aksi">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="lanjut"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <?php if ($next === 'dikirim'): ?>
          <div class="grid-2">
            <input name="kurir" placeholder="Nama kurir (wajib)" required>
            <input name="no_resi" placeholder="No. resi / HP kurir">
          </div>
        <?php endif; ?>
        <input name="keterangan" placeholder="Catatan untuk pasien (opsional)" maxlength="255">
        <button class="btn btn-primary">Tandai: <?= e(pengiriman_label($r['metode'], $next)) ?> →</button>
      </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
