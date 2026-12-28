<?php
// =====================================================================
//  Kriteria triase HaloMedcen (khusus Poli Umum; Poli Psikologi tanpa triase)
//  kode => [teks yang dilihat pasien, kategori]
//  Ubah / tambah gejala di sini. Kategori: hijau | kuning | merah
// =====================================================================

const TRIASE_GEJALA = [
    // ---------------- HIJAU (ringan) → chat atau video call
    'pilek_batuk_ringan' => ['Pilek dan batuk ringan (kurang dari 7 hari)', 'hijau'],
    'tenggorokan_ringan' => ['Sakit tenggorokan ringan tanpa demam tinggi', 'hijau'],
    'demam_ringan'       => ['Demam ringan (di bawah 38°C, kurang dari 3 hari)', 'hijau'],
    'sakit_kepala_tegang'=> ['Sakit kepala tegang', 'hijau'],
    'pusing_ringan'      => ['Pusing ringan', 'hijau'],
    'nyeri_otot'         => ['Nyeri otot atau pegal', 'hijau'],
    'maag_ringan'        => ['Maag / perut perih ringan', 'hijau'],
    'mual_ringan'        => ['Mual ringan tanpa muntah', 'hijau'],
    'diare_ringan'       => ['Diare ringan (kurang dari 3x sehari, masih bisa makan-minum)', 'hijau'],
    'haid_ringan'        => ['Nyeri haid ringan', 'hijau'],
    'alergi_ringan'      => ['Alergi ringan (bersin, gatal ringan)', 'hijau'],
    'sariawan'           => ['Sariawan', 'hijau'],
    'luka_lecet'         => ['Luka lecet kecil', 'hijau'],
    'kelelahan'          => ['Kelelahan atau kurang tidur', 'hijau'],

    // ---------------- KUNING (sedang) → wajib video call
    'demam_sedang'       => ['Demam 38–39°C atau sudah lebih dari 3 hari', 'kuning'],
    'batuk_lama'         => ['Batuk lebih dari 1 minggu', 'kuning'],
    'nyeri_telan_demam'  => ['Nyeri menelan disertai demam', 'kuning'],
    'diare_sedang'       => ['Diare 3–6x sehari atau disertai demam', 'kuning'],
    'muntah_berulang'    => ['Muntah berulang tetapi masih bisa minum', 'kuning'],
    'nyeri_perut_sedang' => ['Nyeri perut sedang', 'kuning'],
    'maag_berulang'      => ['Maag kambuh berulang', 'kuning'],
    'nyeri_bak'          => ['Nyeri saat buang air kecil', 'kuning'],
    'ruam_meluas'        => ['Ruam atau gatal yang meluas', 'kuning'],
    'migrain'            => ['Migrain', 'kuning'],
    'nyeri_telinga'      => ['Nyeri telinga', 'kuning'],
    'mata_merah'         => ['Mata merah dan belekan', 'kuning'],
    'asma_ringan'        => ['Asma ringan kambuh', 'kuning'],
    'haid_berat'         => ['Nyeri haid berat', 'kuning'],
    'sakit_gigi'         => ['Sakit gigi', 'kuning'],
    'terkilir'           => ['Terkilir atau memar', 'kuning'],
    'suspek_dbd_tifoid'  => ['Demam 2–3 hari disertai nyeri di belakang mata dan lemas', 'kuning'],
    'insomnia_cemas'     => ['Sulit tidur atau cemas sampai mengganggu aktivitas', 'kuning'],
    'keluhan_berulang'   => ['Keluhan ringan yang terus berulang', 'kuning'],
    'lainnya'            => ['Keluhan lain yang tidak ada di daftar ini', 'kuning'],

    // ---------------- MERAH (berat) → tidak boleh online, segera ke MC/IGD
    'sesak'              => ['Sesak napas', 'merah'],
    'nyeri_dada'         => ['Nyeri dada', 'merah'],
    'pingsan'            => ['Pingsan atau penurunan kesadaran', 'merah'],
    'kejang'             => ['Kejang', 'merah'],
    'tanda_stroke'       => ['Wajah mencong, lemah satu sisi tubuh, atau bicara pelo', 'merah'],
    'demam_bahaya'       => ['Demam di atas 39°C disertai kaku leher, ruam bintik merah, atau perdarahan', 'merah'],
    'muntah_darah'       => ['Muntah darah atau BAB hitam / berdarah', 'merah'],
    'nyeri_perut_hebat'  => ['Nyeri perut hebat yang datang mendadak', 'merah'],
    'bahaya_dbd'         => ['Muntah terus-menerus, mimisan/gusi berdarah, atau sangat lemas', 'merah'],
    'dehidrasi_berat'    => ['Tidak bisa minum, sangat lemas, atau sangat jarang buang air kecil', 'merah'],
    'alergi_berat'       => ['Bibir/wajah bengkak atau sesak setelah terkena pemicu alergi', 'merah'],
    'cedera'             => ['Cedera atau kecelakaan (patah tulang, perdarahan hebat, benturan kepala)', 'merah'],
    'sakit_kepala_hebat' => ['Sakit kepala hebat yang datang mendadak', 'merah'],
    'keracunan'          => ['Keracunan atau overdosis', 'merah'],
    'asma_berat'         => ['Asma berat (sulit bicara karena sesak)', 'merah'],
    'menyakiti_diri'     => ['Keinginan menyakiti diri sendiri atau bunuh diri', 'merah'],
];

const TRIASE_INFO = [
    'hijau'  => ['label' => 'Hijau · Ringan', 'alur' => 'Konsultasi bisa lewat chat atau video call.'],
    'kuning' => ['label' => 'Kuning · Sedang', 'alur' => 'Wajib video call. Dokter akan memutuskan pemberian surat izin atau meminta Anda datang ke Medical Center.'],
    'merah'  => ['label' => 'Merah · Berat', 'alur' => 'Tidak dapat dilayani online. Segera datang ke Medical Center ITS atau IGD terdekat.'],
];

/** Kategori tertinggi dari kode gejala yang dipilih ('' jika kosong). Kode tak dikenal diabaikan. */
function triase_hitung(array $kode): string
{
    $rank = ['hijau' => 1, 'kuning' => 2, 'merah' => 3];
    $hasil = '';
    foreach ($kode as $k) {
        $kat = TRIASE_GEJALA[$k][1] ?? null;
        if ($kat && ($hasil === '' || $rank[$kat] > $rank[$hasil])) {
            $hasil = $kat;
        }
    }
    return $hasil;
}

/** Ubah string kode "a,b,c" menjadi daftar teks gejala. */
function triase_label_list(?string $csv): array
{
    $out = [];
    foreach (array_filter(explode(',', (string)$csv)) as $k) {
        if (isset(TRIASE_GEJALA[$k])) {
            $out[] = ['teks' => TRIASE_GEJALA[$k][0], 'kat' => TRIASE_GEJALA[$k][1]];
        }
    }
    return $out;
}

function triase_badge(?string $kat): string
{
    if ($kat === null || $kat === '') {
        return '<span class="badge badge-batal">Tanpa triase</span>';
    }
    $label = TRIASE_INFO[$kat]['label'] ?? $kat;
    return '<span class="badge triase-' . e($kat) . '">' . e($label) . '</span>';
}
