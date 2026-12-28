<?php
// =====================================================================
//  Pengirim pesan WhatsApp & email.
//  Semua pesan dicatat di tabel `outbox`. Pada NOTIF_MODE 'demo' pesan
//  hanya dicatat (bisa dilihat di menu Kotak Pesan demo), pada 'live'
//  pesan benar-benar dikirim.
// =====================================================================

function outbox_catat(string $kanal, string $tujuan, ?string $subjek, string $isi, string $status, ?string $ket = null): void
{
    db()->prepare('INSERT INTO outbox (kanal, tujuan, subjek, isi, status, keterangan, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$kanal, $tujuan, $subjek, $isi, $status, $ket, now()]);
}

/** Kirim WhatsApp. Mengembalikan true jika berhasil (atau tercatat di mode demo). */
function kirim_wa(string $noWa, string $pesan): bool
{
    $tujuan = wa_number($noWa);
    if (NOTIF_MODE !== 'live') {
        outbox_catat('wa', $tujuan, null, $pesan, 'demo');
        return true;
    }
    if (FONNTE_TOKEN === '' || !function_exists('curl_init')) {
        outbox_catat('wa', $tujuan, null, $pesan, 'gagal', 'FONNTE_TOKEN belum diisi / ekstensi curl tidak aktif');
        return false;
    }
    $ch = curl_init('https://api.fonnte.com/send');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => ['target' => $tujuan, 'message' => $pesan],
        CURLOPT_HTTPHEADER     => ['Authorization: ' . FONNTE_TOKEN],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    $data = is_string($resp) ? json_decode($resp, true) : null;
    $ok   = is_array($data) && !empty($data['status']);
    outbox_catat('wa', $tujuan, null, $pesan, $ok ? 'terkirim' : 'gagal', $ok ? null : ($err ?: substr((string)$resp, 0, 250)));
    return $ok;
}

/** Kirim email teks biasa. */
function kirim_email(string $to, string $subjek, string $pesan): bool
{
    if (NOTIF_MODE !== 'live') {
        outbox_catat('email', $to, $subjek, $pesan, 'demo');
        return true;
    }
    $headers = "From: " . APP_NAME . " <" . MAIL_FROM . ">\r\nContent-Type: text/plain; charset=UTF-8";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subjek) . '?=', $pesan, $headers);
    outbox_catat('email', $to, $subjek, $pesan, $ok ? 'terkirim' : 'gagal', $ok ? null : 'mail() gagal — atur SMTP/sendmail XAMPP');
    return $ok;
}

function mask_email(?string $email): string
{
    if (!$email || !str_contains($email, '@')) return '-';
    [$a, $b] = explode('@', $email, 2);
    return substr($a, 0, 2) . str_repeat('*', max(2, strlen($a) - 2)) . '@' . $b;
}

function mask_wa(string $no): string
{
    $d = preg_replace('/\D/', '', $no);
    return substr($d, 0, 4) . str_repeat('*', max(3, strlen($d) - 7)) . substr($d, -3);
}
