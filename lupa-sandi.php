<?php
// Langkah 1 lupa kata sandi: minta kode OTP lewat WhatsApp atau email ITS.
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect('profil.php');
}

$errors = [];
$ident = '';
$kanal = 'wa';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ident = trim((string)($_POST['identitas'] ?? ''));
    $kanal = (string)($_POST['kanal'] ?? '');
    if ($ident === '') $errors[] = 'Isi NRP atau username Anda.';
    if (!in_array($kanal, ['wa', 'email'], true)) $errors[] = 'Pilih kirim lewat WhatsApp atau email.';

    if (!$errors) {
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM users WHERE username = ? AND aktif = 1');
        $st->execute([$ident]);
        $user = $st->fetch();

        if ($user) {
            // Batasi: maksimal 3 permintaan per 15 menit per akun
            $st = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at >= ?');
            $st->execute([$user['id'], date('Y-m-d H:i:s', time() - 900)]);
            $terlaluSering = (int)$st->fetchColumn() >= 3;

            $tujuanEmail = $user['role'] === 'mahasiswa' ? email_mhs($user['username']) : (string)$user['email'];
            $bisaKirim = $kanal === 'wa' || ($tujuanEmail !== '' && filter_var($tujuanEmail, FILTER_VALIDATE_EMAIL));

            if (!$terlaluSering && $bisaKirim) {
                $kode = (string)random_int(100000, 999999);
                $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([now(), $user['id']]);
                $pdo->prepare('INSERT INTO password_resets (user_id, kanal, kode_hash, expires_at, created_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$user['id'], $kanal, password_hash($kode, PASSWORD_DEFAULT),
                               date('Y-m-d H:i:s', time() + RESET_BERLAKU_MENIT * 60), now()]);

                $pesan = "HaloMedcen: kode reset kata sandi Anda adalah {$kode}. Berlaku " . RESET_BERLAKU_MENIT
                       . " menit. JANGAN berikan kode ini kepada siapa pun, termasuk petugas.";
                if ($kanal === 'wa') {
                    kirim_wa($user['no_wa'], $pesan);
                } else {
                    kirim_email($tujuanEmail, 'Kode reset kata sandi HaloMedcen',
                        "Halo {$user['nama']},\n\n{$pesan}\n\nJika Anda tidak meminta reset kata sandi, abaikan email ini.\n\n— " . APP_NAME);
                }
            }
        }

        // Pesan sama untuk akun ada / tidak ada, supaya orang lain tidak bisa menebak akun
        $_SESSION['reset_ident'] = $ident;
        flash('success', 'Jika akun terdaftar, kode 6 digit telah dikirim ke ' . ($kanal === 'wa' ? 'WhatsApp' : 'email ITS')
            . ' yang terdaftar. Kode berlaku ' . RESET_BERLAKU_MENIT . ' menit.');
        redirect('reset-sandi.php');
    }
}

$pageTitle = 'Lupa Kata Sandi';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <h1>Lupa kata sandi?</h1>
    <p class="muted">Kami akan mengirim kode 6 digit untuk membuat kata sandi baru. Berlaku untuk mahasiswa maupun dokter.</p>
    <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>NRP / Username
        <input name="identitas" value="<?= e($ident) ?>" required autofocus autocomplete="username" placeholder="5049XXXXXX atau dr.nama">
      </label>
      <fieldset class="kanal-pilih">
        <legend>Kirim kode lewat</legend>
        <label class="kanal"><input type="radio" name="kanal" value="wa" <?= $kanal === 'wa' ? 'checked' : '' ?>>
          <span><b>💬 WhatsApp</b><small>Ke nomor WA yang terdaftar</small></span></label>
        <label class="kanal"><input type="radio" name="kanal" value="email" <?= $kanal === 'email' ? 'checked' : '' ?>>
          <span><b>✉️ Email ITS</b><small>Mahasiswa: NRP@<?= e(EMAIL_DOMAIN_MHS) ?></small></span></label>
      </fieldset>
      <button class="btn btn-primary btn-block">Kirim kode</button>
    </form>
    <p class="muted center">Sudah punya kode? <a href="<?= url('reset-sandi.php') ?>">Masukkan kode</a> · <a href="<?= url('login.php') ?>">Kembali masuk</a></p>
    <?php if (NOTIF_MODE !== 'live'): ?>
      <p class="small demo-note center">Mode demo: pesan tidak benar-benar dikirim. Kodenya bisa dilihat di
        <a href="<?= url('kotak-pesan.php') ?>">Kotak Pesan (demo)</a>.</p>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
