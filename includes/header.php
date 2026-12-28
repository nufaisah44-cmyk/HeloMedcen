<?php
$u = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body<?php if ($u && in_array($u['role'], ['mahasiswa', 'dokter'], true)): ?> data-status-url="<?= url('api/status.php') ?>" data-notif-detik="<?= NOTIF_SEBELUM_DETIK ?>"<?php endif; ?>>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="<?= url($u ? home_for($u['role']) : 'index.php') ?>">
      <span class="brand-mark">+</span><span>Halo<b>Medcen</b></span>
    </a>
    <nav class="nav">
      <?php if ($u): ?>
        <?php if ($u['role'] === 'mahasiswa'): ?>
          <a href="<?= url('index.php') ?>">Layanan</a>
          <a href="<?= url('mahasiswa/dashboard.php') ?>">Konsultasi Saya</a>
          <a href="<?= url('profil.php') ?>">Profil</a>
        <?php elseif ($u['role'] === 'dokter'): ?>
          <a href="<?= url('dokter/dashboard.php') ?>">Antrean Pasien</a>
          <a href="<?= url('profil.php') ?>">Profil</a>
        <?php else: ?>
          <a href="<?= url('admin/dashboard.php') ?>">Sesi</a>
          <a href="<?= url('admin/dokter.php') ?>">Dokter</a>
          <a href="<?= url('admin/obat.php') ?>">Obat</a>
          <a href="<?= url('admin/tagihan.php') ?>">Tagihan</a>
          <a href="<?= url('admin/pengiriman.php') ?>">Pengiriman</a>
          <?php if (NOTIF_MODE !== 'live'): ?><a href="<?= url('kotak-pesan.php') ?>">Kotak Pesan</a><?php endif; ?>
        <?php endif; ?>
        <span class="nav-user"><?= e($u['nama']) ?></span>
        <form method="post" action="<?= url('logout.php') ?>" class="inline">
          <?= csrf_field() ?><button class="btn btn-ghost btn-sm">Keluar</button>
        </form>
      <?php else: ?>
        <a href="<?= url('verifikasi.php') ?>">Verifikasi Surat</a>
        <a href="<?= url('login.php') ?>">Masuk</a>
        <a class="btn btn-primary btn-sm" href="<?= url('register.php') ?>">Daftar</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<div id="toast-area" class="toast-area" aria-live="assertive"></div>
<main class="container main">
<?php foreach (get_flashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
