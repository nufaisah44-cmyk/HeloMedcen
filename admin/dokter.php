<?php
require __DIR__ . '/../includes/bootstrap.php';
$me  = require_role('admin');
$pdo = db();
$errors = [];
$poliList = daftar_poli();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'tambah') {
        $username   = trim((string)($_POST['username'] ?? ''));
        $nama       = trim((string)($_POST['nama'] ?? ''));
        $wa         = preg_replace('/[\s-]/', '', (string)($_POST['no_wa'] ?? ''));
        $email      = strtolower(trim((string)($_POST['email'] ?? '')));
        $poliId     = (int)($_POST['poli_id'] ?? 0);
        $sip        = trim((string)($_POST['no_sip'] ?? ''));
        $pendidikan = trim((string)($_POST['pendidikan'] ?? ''));
        $pengalaman = trim((string)($_POST['pengalaman'] ?? ''));
        $pass       = (string)($_POST['password'] ?? '');
        $poliKode   = '';
        foreach ($poliList as $p) {
            if ((int)$p['id'] === $poliId) $poliKode = $p['kode'];
        }

        if (!preg_match('/^[a-z0-9._]{3,30}$/', $username)) $errors[] = 'Username 3–30 karakter (huruf kecil, angka, titik, garis bawah).';
        if (preg_match(NRP_PATTERN, $username)) $errors[] = 'Username dokter tidak boleh berupa NRP.';
        if ($nama === '') $errors[] = 'Nama wajib diisi.';
        if ($poliKode === '') $errors[] = 'Pilih poli.';
        if (!preg_match('/^(\+?62|0)8\d{7,12}$/', $wa)) $errors[] = 'Nomor WhatsApp tidak valid.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match(EMAIL_STAF_PATTERN, $email)) $errors[] = 'Email harus email ITS (berakhiran its.ac.id).';
        if (strlen($pass) < 8) $errors[] = 'Kata sandi minimal 8 karakter.';

        if (!$errors) {
            $st = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
            $st->execute([$username]);
            if ($st->fetch()) $errors[] = 'Username sudah dipakai.';
        }
        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO users (role, username, nama, email, no_wa, password_hash, created_at) VALUES ('dokter', ?, ?, ?, ?, ?, ?)")
                ->execute([$username, $nama, $email, $wa, password_hash($pass, PASSWORD_DEFAULT), now()]);
            $uid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO dokter_profil (user_id, poli_id, profesi, no_sip, pendidikan, pengalaman, terverifikasi) VALUES (?, ?, ?, ?, ?, ?, 1)')
                ->execute([$uid, $poliId, $poliKode === 'psikologi' ? 'Psikolog Klinis' : 'Dokter Umum',
                           $sip ?: null, $pendidikan ?: null, $pengalaman ?: null]);
            $pdo->commit();
            flash('success', 'Tenaga kesehatan ditambahkan. Ia dapat melengkapi profilnya sendiri setelah login.');
            redirect('admin/dokter.php');
        }
    }

    if ($aksi === 'toggle') {
        $pdo->prepare("UPDATE users SET aktif = 1 - aktif WHERE id = ? AND role = 'dokter'")->execute([(int)($_POST['id'] ?? 0)]);
        redirect('admin/dokter.php');
    }

    if ($aksi === 'verifikasi') {
        $pdo->prepare('UPDATE dokter_profil SET terverifikasi = 1 WHERE user_id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        flash('success', 'Akun tenaga kesehatan terverifikasi dan kini bisa dijadwalkan.');
        redirect('admin/dokter.php');
    }
}

$dokter = $pdo->query("SELECT u.*, dp.profesi, dp.no_sip, dp.terverifikasi, p.nama AS poli_nama,
                         (SELECT COUNT(*) FROM konsultasi k WHERE k.dokter_id = u.id AND k.status = 'selesai') AS total
                       FROM users u
                       LEFT JOIN dokter_profil dp ON dp.user_id = u.id
                       LEFT JOIN poli p ON p.id = dp.poli_id
                       WHERE u.role = 'dokter' ORDER BY dp.terverifikasi, p.urutan, u.nama")->fetchAll();
$menunggu = count(array_filter($dokter, fn($d) => !(int)$d['terverifikasi']));

$pageTitle = 'Admin · Dokter';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Kelola dokter &amp; psikolog</h1></div>
<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($menunggu): ?>
  <div class="alert alert-warning"><?= $menunggu ?> akun tenaga kesehatan mendaftar sendiri dan menunggu verifikasi. Cek nomor SIP/SIPP lalu klik <b>Verifikasi</b>.</div>
<?php endif; ?>

<div class="grid-side">
  <form method="post" class="card form">
    <h3>Tambah tenaga kesehatan</h3>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <label>Poli
      <select name="poli_id" required>
        <?php foreach ($poliList as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['nama']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Username login <input name="username" required placeholder="dr.nama / psi.nama"></label>
    <label>Nama lengkap &amp; gelar <input name="nama" required placeholder="dr. Nama Lengkap"></label>
    <label>Nomor WhatsApp <input name="no_wa" required placeholder="0812xxxxxxx"></label>
    <label>Email ITS <input type="email" name="email" required placeholder="nama@its.ac.id"></label>
    <label>Nomor SIP / SIPP <input name="no_sip"></label>
    <label>Riwayat pendidikan <textarea name="pendidikan" rows="2" placeholder="Satu baris per riwayat"></textarea></label>
    <label>Pengalaman <textarea name="pengalaman" rows="2" placeholder="Satu baris per riwayat"></textarea></label>
    <label>Kata sandi awal <input type="password" name="password" required minlength="8"></label>
    <button class="btn btn-primary btn-block">Simpan</button>
  </form>

  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nama</th><th>Poli</th><th>WhatsApp</th><th>Selesai</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($dokter as $d): ?>
        <tr>
          <td><?= e($d['nama']) ?><br><span class="muted small"><?= e($d['username']) ?> · <?= e($d['no_sip']) ?></span></td>
          <td><?= e($d['poli_nama'] ?? '-') ?><br><span class="muted small"><?= e($d['profesi']) ?></span></td>
          <td><?= e($d['no_wa']) ?></td>
          <td><?= (int)$d['total'] ?></td>
          <td class="stack">
            <?php if (!(int)$d['terverifikasi']): ?>
              <span class="badge badge-menunggu">Menunggu verifikasi</span>
              <form method="post" data-confirm="Verifikasi <?= e($d['nama']) ?>? Pastikan SIP/SIPP sudah dicek.">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="verifikasi"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <button class="btn btn-primary btn-sm">Verifikasi</button>
              </form>
            <?php else: ?>
              <span class="badge badge-selesai">Terverifikasi</span>
            <?php endif; ?>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="toggle"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
              <button class="btn btn-sm <?= $d['aktif'] ? 'btn-ghost' : 'btn-primary' ?>"><?= $d['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
