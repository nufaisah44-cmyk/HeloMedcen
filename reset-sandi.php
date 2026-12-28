<?php
// Langkah 2 lupa kata sandi: masukkan kode OTP + kata sandi baru.
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect('profil.php');
}

$errors = [];
$ident = (string)($_SESSION['reset_ident'] ?? '');
$gagal = 'Kode salah, sudah dipakai, atau kedaluwarsa. Minta kode baru bila perlu.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ident = trim((string)($_POST['identitas'] ?? ''));
    $kode  = preg_replace('/\D/', '', (string)($_POST['kode'] ?? ''));
    $baru  = (string)($_POST['sandi_baru'] ?? '');
    $baru2 = (string)($_POST['sandi_baru2'] ?? '');

    if (strlen($kode) !== 6) $errors[] = 'Kode terdiri dari 6 angka.';
    if (strlen($baru) < 8) $errors[] = 'Kata sandi baru minimal 8 karakter.';
    if ($baru !== $baru2) $errors[] = 'Konfirmasi kata sandi tidak sama.';

    if (!$errors) {
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM users WHERE username = ? AND aktif = 1');
        $st->execute([$ident]);
        $user = $st->fetch();

        $reset = null;
        if ($user) {
            $st = $pdo->prepare('SELECT * FROM password_resets WHERE user_id = ? AND used_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1');
            $st->execute([$user['id'], now()]);
            $reset = $st->fetch() ?: null;
        }

        if (!$reset) {
            $errors[] = $gagal;
        } elseif ((int)$reset['percobaan'] >= 5) {
            $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?')->execute([now(), $reset['id']]);
            $errors[] = 'Terlalu banyak percobaan. Silakan minta kode baru.';
        } elseif (!password_verify($kode, $reset['kode_hash'])) {
            $pdo->prepare('UPDATE password_resets SET percobaan = percobaan + 1 WHERE id = ?')->execute([$reset['id']]);
            $errors[] = $gagal;
        } else {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($baru, PASSWORD_DEFAULT), $user['id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([now(), $user['id']]);
            $pdo->commit();

            kirim_wa($user['no_wa'], 'HaloMedcen: kata sandi akun Anda baru saja diganti (' . date('d/m/Y H:i')
                . ' WIB). Jika bukan Anda, segera hubungi admin Medical Center ITS.');
            unset($_SESSION['reset_ident']);
            flash('success', 'Kata sandi berhasil diganti. Silakan masuk dengan kata sandi baru.');
            redirect('login.php');
        }
    }
}

$pageTitle = 'Atur Ulang Kata Sandi';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <h1>Buat kata sandi baru</h1>
    <p class="muted">Masukkan kode 6 digit yang kami kirim ke WhatsApp atau email ITS Anda.</p>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>NRP / Username
        <input name="identitas" value="<?= e($ident) ?>" required autocomplete="username">
      </label>
      <label>Kode 6 digit
        <input name="kode" class="otp" required inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" placeholder="••••••">
      </label>
      <label>Kata sandi baru
        <input type="password" name="sandi_baru" required minlength="8" autocomplete="new-password">
      </label>
      <label>Ulangi kata sandi baru
        <input type="password" name="sandi_baru2" required minlength="8" autocomplete="new-password">
      </label>
      <button class="btn btn-primary btn-block">Simpan kata sandi baru</button>
    </form>
    <p class="muted center">Belum menerima kode? <a href="<?= url('lupa-sandi.php') ?>">Kirim ulang</a></p>
    <?php if (NOTIF_MODE !== 'live'): ?>
      <p class="small demo-note center">Mode demo: lihat kodenya di <a href="<?= url('kotak-pesan.php') ?>">Kotak Pesan (demo)</a>.</p>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
