<?php
// Kotak Pesan (demo): menampilkan pesan WA/email yang "dikirim" sistem saat NOTIF_MODE = 'demo'.
// Hanya bisa dibuka dari komputer server (localhost) atau oleh admin.
require __DIR__ . '/includes/bootstrap.php';

$me = current_user();
$lokal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$lokal && !($me && $me['role'] === 'admin')) {
    http_response_code(403);
    exit('Kotak Pesan demo hanya bisa dibuka dari komputer server atau oleh admin.');
}

$pesan = db()->query('SELECT * FROM outbox ORDER BY id DESC LIMIT 50')->fetchAll();

$pageTitle = 'Kotak Pesan (demo)';
require __DIR__ . '/includes/header.php';
?>
<div data-autorefresh="10" hidden></div>
<div class="page-head">
  <div>
    <h1>Kotak Pesan <span class="badge badge-menunggu">mode <?= e(NOTIF_MODE) ?></span></h1>
    <p class="muted">Semua pesan WhatsApp &amp; email dari sistem (kode reset kata sandi, kabar pengiriman obat).
      <?= NOTIF_MODE === 'live' ? 'Pesan dikirim sungguhan.' : 'Di mode demo pesan tidak benar-benar dikirim — gunakan halaman ini untuk melihatnya.' ?>
      Halaman diperbarui tiap 10 detik.</p>
  </div>
</div>

<?php if (!$pesan): ?>
  <div class="empty">Belum ada pesan.</div>
<?php endif; ?>
<div class="pesan-list">
  <?php foreach ($pesan as $p): ?>
    <div class="card pesan pesan-<?= e($p['kanal']) ?>">
      <div class="pesan-head">
        <span class="pesan-kanal"><?= $p['kanal'] === 'wa' ? '💬 WhatsApp' : '✉️ Email' ?></span>
        <b><?= e($p['tujuan']) ?></b>
        <span class="muted small"><?= e($p['created_at']) ?></span>
        <span class="badge <?= $p['status'] === 'gagal' ? 'badge-batal' : 'badge-selesai' ?>"><?= e($p['status']) ?></span>
      </div>
      <?php if ($p['subjek']): ?><div class="small"><b>Subjek:</b> <?= e($p['subjek']) ?></div><?php endif; ?>
      <div class="pesan-isi"><?= nl2br(e($p['isi'])) ?></div>
      <?php if ($p['keterangan']): ?><div class="small demo-note"><?= e($p['keterangan']) ?></div><?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
