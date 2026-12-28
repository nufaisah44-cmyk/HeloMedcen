<?php
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect(home_for($me['role']));
}

$errors = [];
$old = ['nrp' => '', 'nama' => '', 'no_wa' => '', 'bpjs' => '', 'no_bpjs' => '',
        'tinggi_cm' => '', 'berat_kg' => '', 'obat_dikonsumsi' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');
    $wa    = preg_replace('/[\s-]/', '', $old['no_wa']);

    // Hanya mahasiswa Teknologi Kedokteran (NRP 5049XXXXXX)
    if (!preg_match(NRP_PATTERN, $old['nrp'])) {
        $errors[] = 'Layanan ini hanya untuk mahasiswa ' . PRODI . '. NRP harus 10 digit dan diawali 5049.';
    }
    if (mb_strlen($old['nama']) < 3) $errors[] = 'Nama lengkap wajib diisi.';
    if (!preg_match('/^(\+?62|0)8\d{7,12}$/', $wa)) $errors[] = 'Nomor WhatsApp tidak valid (contoh: 081234567890).';
    if (!in_array($old['bpjs'], ['1', '0'], true)) {
        $errors[] = 'Pilih apakah Anda terdaftar BPJS Kesehatan.';
    } elseif ($old['bpjs'] === '1' && !preg_match('/^\d{13}$/', $old['no_bpjs'])) {
        $errors[] = 'Nomor kartu BPJS harus 13 digit.';
    }
    $errors = array_merge($errors, validasi_tb_bb($old['tinggi_cm'], $old['berat_kg']));
    if (mb_strlen($old['obat_dikonsumsi']) > 1000) $errors[] = 'Isian obat terlalu panjang.';
    if (strlen($pass) < 8) $errors[] = 'Kata sandi minimal 8 karakter.';
    if ($pass !== $pass2) $errors[] = 'Konfirmasi kata sandi tidak sama.';

    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM users WHERE username = ?');
        $st->execute([$old['nrp']]);
        if ($st->fetch()) $errors[] = 'NRP sudah terdaftar. Silakan masuk.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO users (role, username, nama, email, no_wa, password_hash, created_at)
                       VALUES ('mahasiswa', ?, ?, ?, ?, ?, ?)")
            ->execute([$old['nrp'], $old['nama'], email_mhs($old['nrp']), $wa, password_hash($pass, PASSWORD_DEFAULT), now()]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO mahasiswa_profil (user_id, bpjs, no_bpjs, tinggi_cm, berat_kg, obat_dikonsumsi, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$uid, (int)$old['bpjs'], $old['bpjs'] === '1' ? $old['no_bpjs'] : null,
                       (int)$old['tinggi_cm'], (float)$old['berat_kg'], $old['obat_dikonsumsi'] ?: null, now()]);
        $pdo->commit();

        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        flash('success', 'Akun berhasil dibuat. Selamat datang di HaloMedcen!');
        redirect('mahasiswa/dashboard.php');
    }
}

$pageTitle = 'Daftar';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card wide">
    <h1>Daftar akun mahasiswa</h1>
    <p class="muted">Khusus mahasiswa <?= e(PRODI) ?> dengan NRP <b>5049XXXXXX</b>.
      Dokter / psikolog? <a href="<?= url('register-dokter.php') ?>">Daftar di sini</a>.</p>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <h3>Data akun</h3>
      <div class="grid-2">
        <label>NRP
          <input name="nrp" value="<?= e($old['nrp']) ?>" required inputmode="numeric"
                 pattern="5049[0-9]{6}" maxlength="10" placeholder="5049XXXXXX" title="10 digit, diawali 5049">
        </label>
        <label>Nama lengkap
          <input name="nama" value="<?= e($old['nama']) ?>" required>
        </label>
        <label>Email ITS <span class="muted small">(otomatis dari NRP)</span>
          <input id="email-its" value="<?= e($old['nrp'] !== '' ? email_mhs($old['nrp']) : 'NRP@' . EMAIL_DOMAIN_MHS) ?>" disabled
                 data-domain="<?= e(EMAIL_DOMAIN_MHS) ?>">
        </label>
        <label>Nomor WhatsApp aktif
          <input name="no_wa" value="<?= e($old['no_wa']) ?>" required inputmode="tel" placeholder="081234567890">
        </label>
      </div>

      <h3>Jaminan kesehatan</h3>
      <fieldset class="radio-group" data-bpjs-toggle>
        <legend>Apakah Anda terdaftar BPJS Kesehatan?</legend>
        <label><input type="radio" name="bpjs" value="1" required <?= $old['bpjs'] === '1' ? 'checked' : '' ?>> Ya, terdaftar BPJS</label>
        <label><input type="radio" name="bpjs" value="0" <?= $old['bpjs'] === '0' ? 'checked' : '' ?>> Tidak</label>
      </fieldset>
      <label data-bpjs-field>Nomor kartu BPJS (13 digit)
        <input name="no_bpjs" value="<?= e($old['no_bpjs']) ?>" inputmode="numeric" maxlength="13" pattern="[0-9]{13}">
      </label>
      <p class="small muted">Peserta BPJS: sesi konsultasi &amp; obat <b>gratis</b>. Non-BPJS: tagihan sesi dan obat dibayar setelah konsultasi selesai.</p>

      <h3>Data kesehatan awal</h3>
      <div class="grid-2">
        <label>Tinggi badan (cm)
          <input type="number" name="tinggi_cm" value="<?= e($old['tinggi_cm']) ?>" min="100" max="230" required>
        </label>
        <label>Berat badan (kg)
          <input type="number" name="berat_kg" value="<?= e($old['berat_kg']) ?>" min="25" max="250" step="0.1" required>
        </label>
      </div>
      <label>Obat yang sedang / rutin dikonsumsi
        <textarea name="obat_dikonsumsi" rows="2" maxlength="1000" placeholder="Tulis nama obat dan dosisnya. Kosongkan jika tidak ada."><?= e($old['obat_dikonsumsi']) ?></textarea>
      </label>

      <h3>Kata sandi</h3>
      <div class="grid-2">
        <label>Kata sandi
          <input type="password" name="password" required minlength="8" autocomplete="new-password">
        </label>
        <label>Ulangi kata sandi
          <input type="password" name="password2" required minlength="8" autocomplete="new-password">
        </label>
      </div>
      <button class="btn btn-primary btn-block">Daftar</button>
    </form>
    <p class="muted center">Sudah punya akun? <a href="<?= url('login.php') ?>">Masuk</a></p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
