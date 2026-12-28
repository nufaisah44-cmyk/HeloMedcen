<?php
// Dimuat di awal setiap halaman: konfigurasi, koneksi DB, session, helper.
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('HALOMEDCEN');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}

// ---------- Database ----------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function now(): string { return date('Y-m-d H:i:s'); }

// ---------- Output & URL ----------
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function url(string $path = ''): string { return BASE_PATH . '/' . ltrim($path, '/'); }

function app_url(string $path = ''): string
{
    if (APP_URL !== '') {
        return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

// ---------- Flash message ----------
function flash(string $type, string $msg): void { $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg]; }

function get_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Formulir kedaluwarsa. Silakan kembali dan muat ulang halaman.');
    }
}

// ---------- Autentikasi ----------
function current_user(): ?array
{
    static $loaded = false, $user = null;
    if (!$loaded) {
        $loaded = true;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT * FROM users WHERE id = ? AND aktif = 1');
            $st->execute([$_SESSION['uid']]);
            $user = $st->fetch() ?: null;
        }
    }
    return $user;
}

function home_for(string $role): string
{
    return match ($role) {
        'mahasiswa' => 'index.php',
        'dokter'    => 'dokter/dashboard.php',
        'admin'     => 'admin/dashboard.php',
        default     => 'index.php',
    };
}

/** Wajib login dengan salah satu role; mengembalikan data user. */
function require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) {
        flash('warning', 'Silakan masuk terlebih dahulu.');
        redirect('login.php');
    }
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
    return $u;
}

function not_found(): void
{
    http_response_code(404);
    exit('Data tidak ditemukan.');
}

// ---------- WhatsApp ----------
function wa_number(string $no): string
{
    $d = preg_replace('/\D/', '', $no);
    if (str_starts_with($d, '0')) {
        $d = '62' . substr($d, 1);
    } elseif (str_starts_with($d, '8')) {
        $d = '62' . $d;
    }
    return $d;
}

function wa_link(string $no, string $text = ''): string
{
    return 'https://wa.me/' . wa_number($no) . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

// ---------- Format ----------
function tgl_indo(string $date, bool $denganHari = false): string
{
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
              'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $ts = strtotime($date);
    $s  = date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    return $denganHari ? $hari[(int)date('w', $ts)] . ', ' . $s : $s;
}

function jam(?string $t): string { return $t ? substr($t, 0, 5) : '-'; }

function bulan_romawi(int $m): string
{
    return ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$m - 1];
}

function terbilang_hari(int $n): string
{
    $t = [1 => 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh'];
    return $t[$n] ?? (string)$n;
}

function status_badge(string $s): string
{
    $label = ['menunggu' => 'Menunggu', 'berlangsung' => 'Berlangsung',
              'selesai' => 'Selesai', 'batal' => 'Dibatalkan'][$s] ?? $s;
    return '<span class="badge badge-' . e($s) . '">' . e($label) . '</span>';
}

function metode_label(string $m): string
{
    return ['chat' => 'Chat WhatsApp', 'video_call' => 'Video Call WhatsApp'][$m] ?? $m;
}

/** Sisa detik dari jatah durasi konsultasi. */
function sisa_detik(?string $mulaiAt): int
{
    if (!$mulaiAt) {
        return DURASI_KONSULTASI_DETIK;
    }
    return max(0, strtotime($mulaiAt) + DURASI_KONSULTASI_DETIK - time());
}

/** 60 → "1 menit", 30 → "30 detik", 90 → "1 menit 30 detik". */
function durasi_label(int $detik): string
{
    $m = intdiv($detik, 60);
    $s = $detik % 60;
    $out = [];
    if ($m) $out[] = $m . ' menit';
    if ($s || !$m) $out[] = $s . ' detik';
    return implode(' ', $out);
}

function mask_nrp(string $nrp): string { return substr($nrp, 0, 4) . '****' . substr($nrp, -2); }

function rupiah($n): string { return 'Rp' . number_format((int)$n, 0, ',', '.'); }

function inisial(string $nama): string
{
    $nama  = preg_replace('/^(dr\.|drg\.)\s*/i', '', $nama);
    $nama  = preg_replace('/,.*$/', '', $nama);          // buang gelar di belakang koma
    $parts = preg_split('/\s+/', trim($nama));
    return strtoupper(substr($parts[0] ?? '', 0, 1) . substr($parts[1] ?? '', 0, 1));
}

/** Semua poli, urut tampilan. */
function daftar_poli(): array
{
    return db()->query('SELECT * FROM poli ORDER BY urutan, id')->fetchAll();
}

function profil_mahasiswa(int $userId): ?array
{
    $st = db()->prepare('SELECT * FROM mahasiswa_profil WHERE user_id = ?');
    $st->execute([$userId]);
    return $st->fetch() ?: null;
}

function profil_dokter(int $userId): ?array
{
    $st = db()->prepare('SELECT dp.*, p.nama AS poli_nama, p.kode AS poli_kode
                         FROM dokter_profil dp JOIN poli p ON p.id = dp.poli_id WHERE dp.user_id = ?');
    $st->execute([$userId]);
    return $st->fetch() ?: null;
}

/** Validasi data kesehatan (TB, BB). Mengembalikan daftar error. */
function validasi_tb_bb($tb, $bb): array
{
    $err = [];
    if (!is_numeric($tb) || $tb < 100 || $tb > 230) $err[] = 'Tinggi badan harus 100–230 cm.';
    if (!is_numeric($bb) || $bb < 25 || $bb > 250)  $err[] = 'Berat badan harus 25–250 kg.';
    return $err;
}

function bmi($tb, $bb): string
{
    $m = (float)$tb / 100;
    if ($m <= 0) return '-';
    $v = (float)$bb / ($m * $m);
    $kat = $v < 18.5 ? 'kurang' : ($v < 25 ? 'normal' : ($v < 30 ? 'berlebih' : 'obesitas'));
    return number_format($v, 1, ',', '.') . ' (' . $kat . ')';
}

function tagihan_badge(string $s): string
{
    $label = ['gratis' => 'Gratis (BPJS)', 'belum_bayar' => 'Belum dibayar', 'lunas' => 'Lunas'][$s] ?? $s;
    $cls   = ['gratis' => 'selesai', 'belum_bayar' => 'menunggu', 'lunas' => 'selesai'][$s] ?? 'batal';
    return '<span class="badge badge-' . $cls . '">' . e($label) . '</span>';
}

/** Surat izin terkunci untuk pasien selama tagihannya belum dibayar (BPJS/gratis & lunas = terbuka). */
function surat_terkunci(?string $statusTagihan): bool { return $statusTagihan === 'belum_bayar'; }

/** Email ITS mahasiswa dari NRP. */
function email_mhs(string $nrp): string { return $nrp . '@' . EMAIL_DOMAIN_MHS; }

require_once __DIR__ . '/triase.php';
require_once __DIR__ . '/notifier.php';
require_once __DIR__ . '/pengiriman.php';
require_once __DIR__ . '/pembayaran.php';
