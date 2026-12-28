<?php
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('admin');
$pdo = db();
$errors = [];

$poliList = daftar_poli();
$dokterAktif = $pdo->query("SELECT u.id, u.nama, dp.poli_id FROM users u JOIN dokter_profil dp ON dp.user_id = u.id
                            WHERE u.role = 'dokter' AND u.aktif = 1 AND dp.terverifikasi = 1 ORDER BY u.nama")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'tambah') {
        $poliId  = (int)($_POST['poli_id'] ?? 0);
        $tanggal = (string)($_POST['tanggal'] ?? '');
        $mulai   = (string)($_POST['jam_mulai'] ?? '');
        $selesai = (string)($_POST['jam_selesai'] ?? '');
        $kuota   = (int)($_POST['kuota_per_dokter'] ?? 0);
        $ket     = trim((string)($_POST['keterangan'] ?? ''));
        $dokter  = array_values(array_unique(array_map('intval', (array)($_POST['dokter'] ?? []))));
        // dokter yang valid = aktif dan berasal dari poli yang dipilih
        $validIds = array_map('intval', array_column(array_filter($dokterAktif, fn($d) => (int)$d['poli_id'] === $poliId), 'id'));

        if (!in_array($poliId, array_map('intval', array_column($poliList, 'id')), true)) $errors[] = 'Pilih poli.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $tanggal < date('Y-m-d')) $errors[] = 'Tanggal tidak valid / sudah lewat.';
        if (!preg_match('/^\d{2}:\d{2}$/', $mulai) || !preg_match('/^\d{2}:\d{2}$/', $selesai) || $selesai <= $mulai) $errors[] = 'Jam selesai harus setelah jam mulai.';
        if ($kuota < 1 || $kuota > KUOTA_PER_DOKTER) $errors[] = 'Kuota per dokter 1–' . KUOTA_PER_DOKTER . ' pasien.';
        if (count($dokter) !== DOKTER_PER_SESI) $errors[] = 'Pilih tepat ' . DOKTER_PER_SESI . ' dokter/psikolog untuk satu sesi.';
        if (array_diff($dokter, $validIds)) $errors[] = 'Dokter yang dipilih harus aktif dan berasal dari poli yang sama.';

        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO sesi (poli_id, tanggal, jam_mulai, jam_selesai, kuota_per_dokter, keterangan, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$poliId, $tanggal, $mulai, $selesai, $kuota, $ket ?: null, now()]);
            $sesiId = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO sesi_dokter (sesi_id, dokter_id) VALUES (?, ?)');
            foreach ($dokter as $d) {
                $ins->execute([$sesiId, $d]);
            }
            $pdo->commit();
            flash('success', 'Sesi berhasil ditambahkan.');
            redirect('admin/dashboard.php');
        }
    }

    if ($aksi === 'hapus') {
        $sesiId = (int)($_POST['sesi_id'] ?? 0);
        $st = $pdo->prepare('SELECT COUNT(*) FROM konsultasi WHERE sesi_id = ?');
        $st->execute([$sesiId]);
        if ((int)$st->fetchColumn() > 0) {
            flash('danger', 'Sesi tidak bisa dihapus karena sudah ada booking.');
        } else {
            $pdo->prepare('DELETE FROM sesi WHERE id = ?')->execute([$sesiId]);
            flash('success', 'Sesi dihapus.');
        }
        redirect('admin/dashboard.php');
    }
}

$stat = $pdo->query("SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'mahasiswa') AS mahasiswa,
    (SELECT COUNT(*) FROM konsultasi WHERE status IN ('menunggu','berlangsung')) AS aktif,
    (SELECT COUNT(*) FROM konsultasi WHERE status = 'selesai') AS selesai,
    (SELECT COALESCE(SUM(total), 0) FROM tagihan WHERE status = 'belum_bayar') AS piutang")->fetch();

$st = $pdo->prepare("SELECT s.*, p.nama AS poli_nama,
                       (SELECT COUNT(*) FROM konsultasi k WHERE k.sesi_id = s.id AND k.status <> 'batal') AS terisi,
                       (SELECT COUNT(*) FROM sesi_dokter sd WHERE sd.sesi_id = s.id) AS jml_dokter,
                       (SELECT GROUP_CONCAT(u.nama ORDER BY u.nama SEPARATOR ', ')
                          FROM sesi_dokter sd JOIN users u ON u.id = sd.dokter_id WHERE sd.sesi_id = s.id) AS dokter
                     FROM sesi s JOIN poli p ON p.id = s.poli_id
                     WHERE s.tanggal >= ? ORDER BY s.tanggal, s.jam_mulai, p.urutan");
$st->execute([date('Y-m-d', strtotime('-7 day'))]);
$sesiList = $st->fetchAll();

$pageTitle = 'Admin · Sesi';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Kelola jadwal &amp; sesi</h1></div>

<div class="stats">
  <div class="stat"><b><?= (int)$stat['mahasiswa'] ?></b><span>Mahasiswa terdaftar</span></div>
  <div class="stat"><b><?= (int)$stat['aktif'] ?></b><span>Konsultasi aktif</span></div>
  <div class="stat"><b><?= (int)$stat['selesai'] ?></b><span>Konsultasi selesai</span></div>
  <div class="stat"><b><?= rupiah($stat['piutang']) ?></b><span>Tagihan belum dibayar</span></div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

<div class="grid-side">
  <form method="post" class="card form" id="form-sesi">
    <h3>Tambah sesi</h3>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <label>Poli
      <select name="poli_id" id="pilih-poli" required>
        <?php foreach ($poliList as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= (int)($_POST['poli_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Tanggal <input type="date" name="tanggal" min="<?= date('Y-m-d') ?>" required value="<?= e($_POST['tanggal'] ?? '') ?>"></label>
    <div class="grid-2">
      <label>Jam mulai <input type="time" name="jam_mulai" value="<?= e($_POST['jam_mulai'] ?? '08:00') ?>" required></label>
      <label>Jam selesai <input type="time" name="jam_selesai" value="<?= e($_POST['jam_selesai'] ?? '11:00') ?>" required></label>
    </div>
    <label>Kuota per dokter <input type="number" name="kuota_per_dokter" min="1" max="<?= KUOTA_PER_DOKTER ?>" value="<?= e($_POST['kuota_per_dokter'] ?? KUOTA_PER_DOKTER) ?>" required></label>
    <label>Keterangan <input name="keterangan" placeholder="Sesi pagi" value="<?= e($_POST['keterangan'] ?? '') ?>"></label>
    <fieldset class="check-list" data-max="<?= DOKTER_PER_SESI ?>">
      <legend>Pilih tepat <?= DOKTER_PER_SESI ?> dokter/psikolog</legend>
      <?php foreach ($dokterAktif as $d): ?>
        <label class="check" data-poli="<?= (int)$d['poli_id'] ?>"><input type="checkbox" name="dokter[]" value="<?= (int)$d['id'] ?>"> <?= e($d['nama']) ?></label>
      <?php endforeach; ?>
      <?php if (!$dokterAktif): ?><p class="muted small">Belum ada dokter. Tambahkan di menu Dokter.</p><?php endif; ?>
    </fieldset>
    <p class="small muted">Kapasitas sesi = <?= DOKTER_PER_SESI ?> × kuota per dokter.</p>
    <button class="btn btn-primary btn-block">Simpan sesi</button>
  </form>

  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Tanggal</th><th>Poli</th><th>Jam</th><th>Tenaga kesehatan</th><th>Terisi</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($sesiList as $s): ?>
        <tr>
          <td><?= e(tgl_indo($s['tanggal'], true)) ?><?php if ($s['keterangan']): ?><br><span class="muted small"><?= e($s['keterangan']) ?></span><?php endif; ?></td>
          <td><?= e($s['poli_nama']) ?></td>
          <td><?= jam($s['jam_mulai']) ?>–<?= jam($s['jam_selesai']) ?></td>
          <td class="small"><?= e($s['dokter']) ?></td>
          <td><?= (int)$s['terisi'] ?>/<?= (int)$s['kuota_per_dokter'] * (int)$s['jml_dokter'] ?></td>
          <td>
            <?php if ((int)$s['terisi'] === 0): ?>
              <form method="post" data-confirm="Hapus sesi ini?">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="sesi_id" value="<?= (int)$s['id'] ?>">
                <button class="btn btn-ghost btn-sm">Hapus</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$sesiList): ?><tr><td colspan="6" class="muted">Belum ada sesi.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
