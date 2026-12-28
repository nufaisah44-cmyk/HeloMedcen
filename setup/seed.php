<?php
// Jalankan SEKALI lewat browser: http://localhost/helomedcen/setup/seed.php
// Membuat akun, profil dokter, daftar obat, dan jadwal contoh. Hapus folder setup/ setelah online.
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Seed hanya boleh dijalankan dari komputer server (localhost).');
}

$pdo = db();
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    exit("Data sudah ada, seed dibatalkan.\nUntuk mengulang: import ulang database/helomedcen.sql lalu buka halaman ini lagi.");
}
$poli = [];
foreach (daftar_poli() as $p) {
    $poli[$p['kode']] = (int)$p['id'];
}
if (!isset($poli['umum'], $poli['psikologi'])) {
    exit('Tabel poli kosong. Import ulang database/helomedcen.sql terlebih dahulu.');
}

$pdo->beginTransaction();
$addUser = $pdo->prepare('INSERT INTO users (role, username, nama, email, no_wa, password_hash, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
$addDok  = $pdo->prepare('INSERT INTO dokter_profil (user_id, poli_id, profesi, no_sip, pendidikan, pengalaman, bio, terverifikasi) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
$addMhs  = $pdo->prepare('INSERT INTO mahasiswa_profil (user_id, bpjs, no_bpjs, tinggi_cm, berat_kg, obat_dikonsumsi, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');

$addUser->execute(['admin', 'admin', 'Admin Medical Center', 'medcen@its.ac.id', '081200000000', password_hash('admin123', PASSWORD_DEFAULT), now()]);

// GANTI dengan data dokter & psikolog sungguhan (nama, WA, SIP, pendidikan, pengalaman).
$tenaga = [
    ['umum', 'dr.andi', 'dr. Andi Pratama', '081200000001', 'Dokter Umum', 'SIP 503/0001/436.7.2/2026',
     "S1 Pendidikan Dokter — Universitas Airlangga (2014)\nProfesi Dokter — Universitas Airlangga (2016)",
     "Dokter IGD RS swasta Surabaya (2017–2020)\nDokter Medical Center ITS (2020–sekarang)",
     'Menangani keluhan umum, penyakit infeksi, dan kesehatan mahasiswa.'],
    ['umum', 'dr.sari', 'dr. Sari Wulandari', '081200000002', 'Dokter Umum', 'SIP 503/0002/436.7.2/2026',
     "S1 Pendidikan Dokter — Universitas Brawijaya (2015)\nProfesi Dokter — Universitas Brawijaya (2017)",
     "Dokter Puskesmas Keputih (2018–2021)\nDokter Medical Center ITS (2021–sekarang)",
     'Fokus pada kesehatan remaja, gizi, dan kesehatan reproduksi.'],
    ['umum', 'dr.budi', 'dr. Budi Santoso', '081200000003', 'Dokter Umum', 'SIP 503/0003/436.7.2/2026',
     "S1 Pendidikan Dokter — Universitas Diponegoro (2013)\nProfesi Dokter — Universitas Diponegoro (2015)",
     "Dokter klinik pratama (2016–2019)\nDokter Medical Center ITS (2019–sekarang)",
     'Berpengalaman menangani cedera olahraga dan keluhan muskuloskeletal.'],
    ['psikologi', 'psi.rina', 'Rina Kusuma, M.Psi., Psikolog', '081200000004', 'Psikolog Klinis', 'SIPP 0001-26-2-1',
     "S1 Psikologi — Universitas Airlangga (2014)\nMagister Psikologi Profesi (Klinis) — Universitas Airlangga (2017)",
     "Psikolog klinis RSJ Menur (2017–2020)\nPsikolog Medical Center ITS (2020–sekarang)",
     'Konseling kecemasan, stres akademik, dan gangguan tidur.'],
    ['psikologi', 'psi.dimas', 'Dimas Arya, M.Psi., Psikolog', '081200000005', 'Psikolog Klinis', 'SIPP 0002-26-2-1',
     "S1 Psikologi — Universitas Gadjah Mada (2015)\nMagister Psikologi Profesi (Klinis) — Universitas Gadjah Mada (2018)",
     "Konselor layanan kampus (2018–2021)\nPsikolog Medical Center ITS (2021–sekarang)",
     'Pendampingan mahasiswa, manajemen emosi, dan relasi interpersonal.'],
    ['psikologi', 'psi.maya', 'Maya Lestari, M.Psi., Psikolog', '081200000006', 'Psikolog Klinis', 'SIPP 0003-26-2-1',
     "S1 Psikologi — Universitas Surabaya (2013)\nMagister Psikologi Profesi (Klinis) — Universitas Surabaya (2016)",
     "Psikolog biro konsultasi (2016–2019)\nPsikolog Medical Center ITS (2019–sekarang)",
     'Terapi kognitif-perilaku untuk depresi ringan dan kecemasan.'],
];
$ids = ['umum' => [], 'psikologi' => []];
foreach ($tenaga as [$poliKode, $user, $nama, $wa, $profesi, $sip, $pend, $peng, $bio]) {
    $addUser->execute(['dokter', $user, $nama, preg_replace('/^(dr|psi)\./', '', $user) . '@its.ac.id', $wa, password_hash('dokter123', PASSWORD_DEFAULT), now()]);
    $uid = (int)$pdo->lastInsertId();
    $addDok->execute([$uid, $poli[$poliKode], $profesi, $sip, $pend, $peng, $bio]);
    $ids[$poliKode][] = $uid;
}

// Mahasiswa demo: satu BPJS, satu non-BPJS
$addUser->execute(['mahasiswa', '5049231001', 'Mahasiswa BPJS', email_mhs('5049231001'), '081200000099', password_hash('mahasiswa123', PASSWORD_DEFAULT), now()]);
$addMhs->execute([(int)$pdo->lastInsertId(), 1, '0001234567890', 168, 60.0, null, now()]);
$addUser->execute(['mahasiswa', '5049231002', 'Mahasiswa Non-BPJS', email_mhs('5049231002'), '081200000098', password_hash('mahasiswa123', PASSWORD_DEFAULT), now()]);
$addMhs->execute([(int)$pdo->lastInsertId(), 0, null, 158, 52.5, 'Vitamin C 1x sehari', now()]);

// Daftar obat & harga contoh (GANTI sesuai harga Medical Center)
$addObat = $pdo->prepare('INSERT INTO obat (nama, satuan, harga) VALUES (?, ?, ?)');
foreach ([
    ['Paracetamol 500 mg', 'tablet', 500], ['Ibuprofen 400 mg', 'tablet', 800],
    ['Amoxicillin 500 mg', 'kapsul', 1000], ['Antasida DOEN', 'tablet', 300],
    ['Omeprazole 20 mg', 'kapsul', 1200], ['Cetirizine 10 mg', 'tablet', 600],
    ['Loperamide 2 mg', 'tablet', 700], ['Oralit', 'sachet', 1500],
    ['Ambroxol 30 mg', 'tablet', 500], ['Vitamin C 500 mg', 'tablet', 400],
    ['Asam Mefenamat 500 mg', 'tablet', 600], ['Domperidone 10 mg', 'tablet', 700],
] as $o) {
    $addObat->execute($o);
}

// Jadwal: tiap poli, sesi berisi 3 tenaga kesehatan, 10 pasien per dokter
$addSesi = $pdo->prepare('INSERT INTO sesi (poli_id, tanggal, jam_mulai, jam_selesai, kuota_per_dokter, keterangan, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
$addSD   = $pdo->prepare('INSERT INTO sesi_dokter (sesi_id, dokter_id) VALUES (?, ?)');
$buatSesi = function (string $poliKode, string $tgl, string $mulai, string $selesai, string $ket) use ($addSesi, $addSD, $pdo, $poli, $ids) {
    $addSesi->execute([$poli[$poliKode], $tgl, $mulai, $selesai, KUOTA_PER_DOKTER, $ket, now()]);
    $sid = (int)$pdo->lastInsertId();
    foreach ($ids[$poliKode] as $d) {
        $addSD->execute([$sid, $d]);
    }
};

$hariIni = date('Y-m-d');
$buatSesi('umum', $hariIni, '00:00', '23:59', 'Sesi uji coba');
$buatSesi('psikologi', $hariIni, '00:00', '23:59', 'Sesi uji coba');
for ($i = 0; $i < 7; $i++) {
    $tgl = date('Y-m-d', strtotime("+$i day"));
    if (in_array(date('w', strtotime($tgl)), ['0', '6'], true)) continue; // Sabtu & Minggu libur
    $buatSesi('umum', $tgl, '08:00', '11:00', 'Sesi pagi');
    $buatSesi('umum', $tgl, '13:00', '16:00', 'Sesi siang');
    $buatSesi('psikologi', $tgl, '09:00', '12:00', 'Sesi konseling');
}
$pdo->commit();

echo "Seed berhasil.\n\n";
echo "Admin            : admin / admin123\n";
echo "Dokter umum      : dr.andi, dr.sari, dr.budi / dokter123\n";
echo "Psikolog         : psi.rina, psi.dimas, psi.maya / dokter123\n";
echo "Mahasiswa BPJS   : 5049231001 / mahasiswa123\n";
echo "Mahasiswa umum   : 5049231002 / mahasiswa123 (bayar)\n\n";
echo "Buka: " . app_url('login.php') . "\n";
