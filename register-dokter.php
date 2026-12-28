<?php
// Pendaftaran mandiri dokter / psikolog.
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect(home_for($me['role']));
}

$poliList = daftar_poli();
$errors = [];
$old = ['poli_id' => '', 'username' => '', 'nama' => '', 'email' => '', 'no_wa' => '', 'no_sip' => '',
        'pendidikan' => '', 'pengalaman' => '', 'bio' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $old['username'] = strtolower($old['username']);
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');
    $wa    = preg_replace('/[\s-]/', '', $old['no_wa']);

    $poli = null;
    foreach ($poliList as $p) {
        if ((string)$p['id'] === $old['poli_id']) $poli = $p;
    }

    if (!$poli) $errors[] = 'Pilih poli tempat Anda bertugas.';
    if (!preg_match('/^[a-z0-9._]{3,30}$/', $old['username'])) $errors[] = 'Username 3–30 karakter: huruf kecil, angka, titik, atau garis bawah.';
    if (preg_match(NRP_PATTERN, $old['username'])) $errors[] = 'Username tidak boleh berupa NRP mahasiswa.';
    if (mb_strlen($old['nama']) < 3) $errors[] = 'Nama lengkap & gelar wajib diisi.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || !preg_match(EMAIL_STAF_PATTERN, $old['email'])) {
        $errors[] = 'Gunakan email ITS yang valid (berakhiran its.ac.id).';
    }
    if (!preg_match('/^(\+?62|0)8\d{7,12}$/', $wa)) $errors[] = 'Nomor WhatsApp tidak valid (contoh: 081234567890).';
    if (mb_strlen($old['no_sip']) < 5) $errors[] = 'Nomor SIP / SIPP wajib diisi.';
    if (mb_strlen($old['bio']) > 255) $errors[] = 'Bio maksimal 255 karakter.';
    if (strlen($pass) < 8) $errors[] = 'Kata sandi minimal 8 karakter.';
    if ($pass !== $pass2) $errors[] = 'Konfirmasi kata sandi tidak sama.';

    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM users WHERE username = ?');
        $st->execute([$old['username']]);
        if ($st->fetch()) $errors[] = 'Username sudah dipakai, silakan pilih yang lain.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO users (role, username, nama, email, no_wa, password_hash, created_at)
                       VALUES ('dokter', ?, ?, ?, ?, ?, ?)")
            ->execute([$old['username'], $old['nama'], strtolower($old['email']), $wa, password_hash($pass, PASSWORD_DEFAULT), now()]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO dokter_profil (user_id, poli_id, profesi, no_sip, pendidikan, pengalaman, bio, terverifikasi)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$uid, $poli['id'], $poli['kode'] === 'psikologi' ? 'Psikolog Klinis' : 'Dokter Umum',
                       $old['no_sip'], $old['pendidikan'] ?: null, $old['pengalaman'] ?: null, $old['bio'] ?: null,
                       DOKTER_PERLU_VERIFIKASI ? 0 : 1]);
        $pdo->commit();

        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        flash('success', DOKTER_PERLU_VERIFIKASI
            ? 'Akun berhasil dibuat. Akun Anda menunggu verifikasi admin sebelum dapat dijadwalkan praktik.'
            : 'Akun berhasil dibuat. Selamat bergabung di HaloMedcen!');
        redirect('dokter/dashboard.php');
    }
}

$pageTitle = 'Daftar Dokter / Psikolog';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card wide">
    <h1>Daftar sebagai tenaga kesehatan</h1>
    <p class="muted">Untuk dokter umum dan psikolog Medical Center ITS. Mahasiswa? <a href="<?= url('register.php') ?>">Daftar di sini</a>.</p>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <h3>Data akun</h3>
      <label>Poli
        <select name="poli_id" required>
          <option value="">— Pilih poli —</option>
          <?php foreach ($poliList as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $old['poli_id'] === (string)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['nama']) ?> (<?= $p['kode'] === 'psikologi' ? 'Psikolog' : 'Dokter Umum' ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="grid-2">
        <label>Username login
          <input name="username" value="<?= e($old['username']) ?>" required pattern="[a-z0-9._]{3,30}" placeholder="dr.nama / psi.nama" autocomplete="username">
        </label>
        <label>Nama lengkap &amp; gelar
          <input name="nama" value="<?= e($old['nama']) ?>" required placeholder="dr. Nama Lengkap">
        </label>
        <label>Email ITS
          <input type="email" name="email" value="<?= e($old['email']) ?>" required placeholder="nama@its.ac.id">
        </label>
        <label>Nomor WhatsApp praktik
          <input name="no_wa" value="<?= e($old['no_wa']) ?>" required inputmode="tel" placeholder="081234567890">
        </label>
      </div>

      <h3>Profil praktik <span class="muted small">(tampil di halaman layanan)</span></h3>
      <label>Nomor SIP / SIPP
        <input name="no_sip" value="<?= e($old['no_sip']) ?>" required>
      </label>
      <label>Riwayat pendidikan <span class="muted small">— satu baris per riwayat</span>
        <textarea name="pendidikan" rows="3" placeholder="S1 Pendidikan Dokter — Universitas ... (2015)"><?= e($old['pendidikan']) ?></textarea>
      </label>
      <label>Pengalaman <span class="muted small">— satu baris per riwayat</span>
        <textarea name="pengalaman" rows="3" placeholder="Dokter IGD RS ... (2016–2020)"><?= e($old['pengalaman']) ?></textarea>
      </label>
      <label>Bio singkat
        <textarea name="bio" rows="2" maxlength="255"><?= e($old['bio']) ?></textarea>
      </label>

      <h3>Kata sandi</h3>
      <div class="grid-2">
        <label>Kata sandi <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>Ulangi kata sandi <input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
      </div>
      <?php if (DOKTER_PERLU_VERIFIKASI): ?>
        <p class="small muted">Akun baru akan diverifikasi admin Medical Center (pengecekan SIP/SIPP) sebelum dapat dijadwalkan praktik dan menerbitkan surat.</p>
      <?php endif; ?>
      <button class="btn btn-primary btn-block">Daftar</button>
    </form>
    <p class="muted center">Sudah punya akun? <a href="<?= url('login.php') ?>">Masuk</a></p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
