<?php
// Profil: mahasiswa & dokter dapat mengubah data pribadinya sendiri.
require __DIR__ . '/includes/bootstrap.php';
$me  = require_role('mahasiswa', 'dokter', 'admin');
$pdo = db();
$errors = [];

$mhs = $me['role'] === 'mahasiswa' ? profil_mahasiswa((int)$me['id']) : null;
$dok = $me['role'] === 'dokter' ? profil_dokter((int)$me['id']) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'data') {
        $nama  = trim((string)($_POST['nama'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $wa    = preg_replace('/[\s-]/', '', (string)($_POST['no_wa'] ?? ''));

        if (mb_strlen($nama) < 3) $errors[] = 'Nama wajib diisi.';
        if ($me['role'] === 'mahasiswa') {
            $email = email_mhs($me['username']);          // email mahasiswa selalu NRP@student.its.ac.id
        } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match(EMAIL_STAF_PATTERN, $email))) {
            $errors[] = 'Gunakan email ITS (berakhiran its.ac.id).';
        }
        if (!preg_match('/^(\+?62|0)8\d{7,12}$/', $wa)) $errors[] = 'Nomor WhatsApp tidak valid.';

        if ($me['role'] === 'mahasiswa') {
            $bpjs   = (string)($_POST['bpjs'] ?? '');
            $noBpjs = trim((string)($_POST['no_bpjs'] ?? ''));
            $tb     = trim((string)($_POST['tinggi_cm'] ?? ''));
            $bb     = trim((string)($_POST['berat_kg'] ?? ''));
            $obat   = trim((string)($_POST['obat_dikonsumsi'] ?? ''));
            $alamat = trim((string)($_POST['alamat'] ?? ''));
            if (mb_strlen($alamat) > 500) $errors[] = 'Alamat maksimal 500 karakter.';
            if (!in_array($bpjs, ['1', '0'], true)) $errors[] = 'Pilih status BPJS.';
            if ($bpjs === '1' && !preg_match('/^\d{13}$/', $noBpjs)) $errors[] = 'Nomor kartu BPJS harus 13 digit.';
            $errors = array_merge($errors, validasi_tb_bb($tb, $bb));
        }
        if ($me['role'] === 'dokter') {
            $sip        = trim((string)($_POST['no_sip'] ?? ''));
            $pendidikan = trim((string)($_POST['pendidikan'] ?? ''));
            $pengalaman = trim((string)($_POST['pengalaman'] ?? ''));
            $bio        = trim((string)($_POST['bio'] ?? ''));
            if (mb_strlen($bio) > 255) $errors[] = 'Bio maksimal 255 karakter.';
        }

        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET nama = ?, email = ?, no_wa = ? WHERE id = ?')
                ->execute([$nama, $email ?: null, $wa, $me['id']]);
            if ($me['role'] === 'mahasiswa') {
                $pdo->prepare('INSERT INTO mahasiswa_profil (user_id, bpjs, no_bpjs, tinggi_cm, berat_kg, obat_dikonsumsi, alamat, updated_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE bpjs = VALUES(bpjs), no_bpjs = VALUES(no_bpjs), tinggi_cm = VALUES(tinggi_cm),
                                 berat_kg = VALUES(berat_kg), obat_dikonsumsi = VALUES(obat_dikonsumsi), alamat = VALUES(alamat),
                                 updated_at = VALUES(updated_at)')
                    ->execute([$me['id'], (int)$bpjs, $bpjs === '1' ? $noBpjs : null, (int)$tb, (float)$bb, $obat ?: null, $alamat ?: null, now()]);
            }
            if ($me['role'] === 'dokter' && $dok) {
                $pdo->prepare('UPDATE dokter_profil SET no_sip = ?, pendidikan = ?, pengalaman = ?, bio = ? WHERE user_id = ?')
                    ->execute([$sip ?: null, $pendidikan ?: null, $pengalaman ?: null, $bio ?: null, $me['id']]);
            }
            $pdo->commit();
            flash('success', 'Profil berhasil diperbarui.');
            redirect('profil.php');
        }
    }

    if ($aksi === 'sandi') {
        $lama  = (string)($_POST['sandi_lama'] ?? '');
        $baru  = (string)($_POST['sandi_baru'] ?? '');
        $baru2 = (string)($_POST['sandi_baru2'] ?? '');
        if (!password_verify($lama, $me['password_hash'])) $errors[] = 'Kata sandi lama salah.';
        if (strlen($baru) < 8) $errors[] = 'Kata sandi baru minimal 8 karakter.';
        if ($baru !== $baru2) $errors[] = 'Konfirmasi kata sandi baru tidak sama.';
        if (!$errors) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($baru, PASSWORD_DEFAULT), $me['id']]);
            flash('success', 'Kata sandi berhasil diganti.');
            redirect('profil.php');
        }
    }
}

// Nilai form: pakai input terakhir bila ada error, selain itu dari database
$v = fn(string $k, $default) => e($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'data' ? ($_POST[$k] ?? '') : $default);

$pageTitle = 'Profil Saya';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div class="profile-head">
    <span class="avatar avatar-lg"><?= e(inisial($me['nama'])) ?></span>
    <div>
      <h1><?= e($me['nama']) ?></h1>
      <p class="muted">
        <?php if ($me['role'] === 'mahasiswa'): ?>NRP <?= e($me['username']) ?> · <?= e(PRODI) ?>
        <?php elseif ($dok): ?><?= e($dok['profesi']) ?> · <?= e($dok['poli_nama']) ?>
        <?php else: ?>Administrator<?php endif; ?>
      </p>
    </div>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

<div class="grid-side wide-left">
  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="data">
    <h3>Data pribadi</h3>
    <div class="grid-2">
      <label><?= $me['role'] === 'mahasiswa' ? 'NRP' : 'Username' ?>
        <input value="<?= e($me['username']) ?>" disabled>
      </label>
      <label>Nama lengkap<?= $me['role'] === 'dokter' ? ' & gelar' : '' ?>
        <input name="nama" value="<?= $v('nama', $me['nama']) ?>" required>
      </label>
      <?php if ($me['role'] === 'mahasiswa'): ?>
        <label>Email ITS <span class="muted small">(otomatis dari NRP)</span>
          <input value="<?= e(email_mhs($me['username'])) ?>" disabled>
        </label>
      <?php else: ?>
        <label>Email ITS
          <input type="email" name="email" value="<?= $v('email', $me['email']) ?>" placeholder="nama@its.ac.id" <?= $me['role'] === 'dokter' ? 'required' : '' ?>>
        </label>
      <?php endif; ?>
      <label>Nomor WhatsApp
        <input name="no_wa" value="<?= $v('no_wa', $me['no_wa']) ?>" required inputmode="tel">
      </label>
    </div>

    <?php if ($me['role'] === 'mahasiswa'): $bp = (string)($_POST['bpjs'] ?? ($mhs['bpjs'] ?? '')); ?>
      <h3>Jaminan kesehatan</h3>
      <fieldset class="radio-group" data-bpjs-toggle>
        <legend>Terdaftar BPJS Kesehatan?</legend>
        <label><input type="radio" name="bpjs" value="1" required <?= $bp === '1' ? 'checked' : '' ?>> Ya</label>
        <label><input type="radio" name="bpjs" value="0" <?= $bp === '0' ? 'checked' : '' ?>> Tidak</label>
      </fieldset>
      <label data-bpjs-field>Nomor kartu BPJS (13 digit)
        <input name="no_bpjs" value="<?= $v('no_bpjs', $mhs['no_bpjs'] ?? '') ?>" inputmode="numeric" maxlength="13" pattern="[0-9]{13}">
      </label>

      <h3>Data kesehatan</h3>
      <div class="grid-2">
        <label>Tinggi badan (cm)
          <input type="number" name="tinggi_cm" min="100" max="230" required value="<?= $v('tinggi_cm', $mhs['tinggi_cm'] ?? '') ?>">
        </label>
        <label>Berat badan (kg)
          <input type="number" name="berat_kg" min="25" max="250" step="0.1" required value="<?= $v('berat_kg', $mhs['berat_kg'] ?? '') ?>">
        </label>
      </div>
      <?php if ($mhs): ?><p class="small muted">IMT: <?= e(bmi($mhs['tinggi_cm'], $mhs['berat_kg'])) ?></p><?php endif; ?>
      <label>Obat yang sedang / rutin dikonsumsi
        <textarea name="obat_dikonsumsi" rows="3" maxlength="1000"><?= $v('obat_dikonsumsi', $mhs['obat_dikonsumsi'] ?? '') ?></textarea>
      </label>

      <h3>Alamat pengiriman obat <span class="muted small">(default, bisa diubah saat memesan)</span></h3>
      <label>Alamat lengkap
        <textarea name="alamat" rows="3" maxlength="500" placeholder="Nama jalan, nomor rumah/kos, RT/RW, kelurahan, kecamatan, kota, kode pos"><?= $v('alamat', $mhs['alamat'] ?? '') ?></textarea>
      </label>
    <?php endif; ?>

    <?php if ($dok): ?>
      <h3>Profil praktik <span class="muted small">(tampil di beranda)</span></h3>
      <label>Nomor SIP / SIPP
        <input name="no_sip" value="<?= $v('no_sip', $dok['no_sip']) ?>">
      </label>
      <label>Riwayat pendidikan <span class="muted small">— satu baris per riwayat</span>
        <textarea name="pendidikan" rows="3"><?= $v('pendidikan', $dok['pendidikan']) ?></textarea>
      </label>
      <label>Pengalaman <span class="muted small">— satu baris per riwayat</span>
        <textarea name="pengalaman" rows="3"><?= $v('pengalaman', $dok['pengalaman']) ?></textarea>
      </label>
      <label>Bio singkat
        <textarea name="bio" rows="2" maxlength="255"><?= $v('bio', $dok['bio']) ?></textarea>
      </label>
    <?php endif; ?>

    <button class="btn btn-primary">Simpan perubahan</button>
  </form>

  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="sandi">
    <h3>Ganti kata sandi</h3>
    <label>Kata sandi lama <input type="password" name="sandi_lama" required autocomplete="current-password"></label>
    <label>Kata sandi baru <input type="password" name="sandi_baru" required minlength="8" autocomplete="new-password"></label>
    <label>Ulangi kata sandi baru <input type="password" name="sandi_baru2" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-ghost">Ganti kata sandi</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
