<?php
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect(home_for($me['role']));
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $st = db()->prepare('SELECT * FROM users WHERE username = ? AND aktif = 1');
    $st->execute([$username]);
    $user = $st->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        redirect(home_for($user['role']));
    }
    $error = 'NRP/username atau kata sandi salah.';
}

$pageTitle = 'Masuk';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <h1>Masuk</h1>
    <p class="muted">Mahasiswa masuk dengan NRP. Dokter & admin dengan username.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>NRP / Username
        <input name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
      </label>
      <label>Kata sandi
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <a class="small lupa" href="<?= url('lupa-sandi.php') ?>">Lupa kata sandi?</a>
      <button class="btn btn-primary btn-block">Masuk</button>
    </form>
    <p class="muted center">Belum punya akun? <a href="<?= url('register.php') ?>">Daftar mahasiswa</a> ·
      <a href="<?= url('register-dokter.php') ?>">Daftar dokter / psikolog</a></p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
