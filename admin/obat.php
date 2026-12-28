<?php
// Daftar obat & harga (dipakai dokter saat meresepkan dan untuk tagihan non-BPJS)
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('admin');
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan') {
        $id     = (int)($_POST['id'] ?? 0);
        $nama   = trim((string)($_POST['nama'] ?? ''));
        $satuan = trim((string)($_POST['satuan'] ?? ''));
        $harga  = (string)($_POST['harga'] ?? '');
        if ($nama === '' || mb_strlen($nama) > 120) $errors[] = 'Nama obat wajib diisi.';
        if ($satuan === '') $errors[] = 'Satuan wajib diisi.';
        if (!ctype_digit($harga)) $errors[] = 'Harga harus angka (rupiah, tanpa titik).';
        if (!$errors) {
            try {
                if ($id) {
                    $pdo->prepare('UPDATE obat SET nama = ?, satuan = ?, harga = ? WHERE id = ?')->execute([$nama, $satuan, (int)$harga, $id]);
                } else {
                    $pdo->prepare('INSERT INTO obat (nama, satuan, harga) VALUES (?, ?, ?)')->execute([$nama, $satuan, (int)$harga]);
                }
                flash('success', 'Data obat disimpan.');
                redirect('admin/obat.php');
            } catch (PDOException $ex) {
                $errors[] = 'Nama obat sudah ada.';
            }
        }
    }
    if ($aksi === 'toggle') {
        $pdo->prepare('UPDATE obat SET aktif = 1 - aktif WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        redirect('admin/obat.php');
    }
}

$obat = $pdo->query('SELECT * FROM obat ORDER BY aktif DESC, nama')->fetchAll();
$poliList = daftar_poli();

$pageTitle = 'Admin · Obat';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>Obat &amp; tarif</h1>
    <p class="muted">Tarif sesi non-BPJS:
      <?php foreach ($poliList as $p): ?><?= e($p['nama']) ?> <b><?= rupiah($p['biaya_sesi']) ?></b>&nbsp; <?php endforeach; ?>
      <span class="small">(ubah di phpMyAdmin → tabel <code>poli</code>, kolom <code>biaya_sesi</code>)</span></p>
  </div>
</div>
<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

<div class="grid-side">
  <form method="post" class="card form">
    <h3>Tambah obat</h3>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan">
    <label>Nama obat <input name="nama" required placeholder="Paracetamol 500 mg"></label>
    <div class="grid-2">
      <label>Satuan <input name="satuan" required value="tablet"></label>
      <label>Harga / satuan (Rp) <input type="number" name="harga" min="0" required></label>
    </div>
    <button class="btn btn-primary btn-block">Simpan</button>
  </form>

  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Obat</th><th>Satuan</th><th>Harga</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($obat as $o): ?>
        <tr class="<?= $o['aktif'] ? '' : 'row-off' ?>">
          <td colspan="3">
            <form method="post" class="inline-edit">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
              <input name="nama" value="<?= e($o['nama']) ?>" required>
              <input name="satuan" value="<?= e($o['satuan']) ?>" required>
              <input type="number" name="harga" value="<?= (int)$o['harga'] ?>" min="0" required>
              <button class="btn btn-ghost btn-sm">Simpan</button>
            </form>
          </td>
          <td>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="toggle"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
              <button class="btn btn-sm <?= $o['aktif'] ? 'btn-ghost' : 'btn-primary' ?>"><?= $o['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
