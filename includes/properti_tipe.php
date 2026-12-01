<?php
// includes/properti_tipe.php - KAMUS TIPE PROPERTI (Rumah, Ruko, Tanah, Apartemen)
// Satu tabel 'properti' dipakai untuk semua tipe. Kolom umum (judul, harga, lokasi, luas, sertifikat)
// ada di tabel properti, sedangkan atribut khusus tiap tipe (kamar tidur, peruntukan tanah, dst)
// disimpan di tabel properti_spesifikasi (pasangan kunci-nilai).
// File ini menentukan: tipe apa punya luas tanah/bangunan, dan atribut khusus apa saja yang tampil di form.
// Dipakai oleh: admin/properti.php (form), detail.php (tampilan), index.php (ringkasan kartu).
// Definisi atribut per tipe properti. Tambah tipe/atribut baru cukup di sini
// (untuk tipe baru, tambahkan juga nilainya di ENUM kolom properti.tipe).
//
// luas_tanah / luas_bangunan : apakah kolom luas tsb relevan untuk tipe ini
// spek: kunci => [label, jenis input, satuan, opsi (untuk select)]

// Daftar pilihan jenis sertifikat pada form admin (disimpan di kolom properti.sertifikat).
const SERTIFIKAT = ['SHM (Sertifikat Hak Milik)', 'HGB (Hak Guna Bangunan)', 'SHSRS (Sertifikat Hak Satuan Rumah Susun)', 'AJB (Akta Jual Beli)', 'Lainnya'];

// Konfigurasi per tipe. Struktur:
//   'NamaTipe' => [
//      'luas_tanah'    => true/false  (apakah isian luas tanah dipakai),
//      'luas_bangunan' => true/false  (apakah isian luas bangunan dipakai),
//      'spek' => [ 'kunci' => [label, jenis input (number/text/select), satuan, opsi untuk select] ]
//   ]
// Menambah atribut baru cukup menambah satu baris di sini, tanpa mengubah struktur database.
const TIPE_PROPERTI = [
    // TIPE RUMAH: punya luas tanah dan luas bangunan.
    'Rumah' => [
        'luas_tanah' => true,
        'luas_bangunan' => true,
        'spek' => [
            // Atribut khusus rumah (angka, kecuali 'kondisi' yang berupa pilihan).
            'kamar_tidur'   => ['Kamar tidur', 'number', '', []],
            'kamar_mandi'   => ['Kamar mandi', 'number', '', []],
            'jumlah_lantai' => ['Jumlah lantai', 'number', '', []],
            'garasi'        => ['Garasi / carport', 'number', '', []],
            'daya_listrik'  => ['Daya listrik', 'number', 'watt', []],
            // Jenis 'select' = dropdown; opsi pilihan ada pada elemen terakhir array.
            'kondisi'       => ['Kondisi', 'select', '', ['Baru', 'Bekas - terawat', 'Perlu renovasi']],
        ],
    ],
    // TIPE RUKO: punya luas tanah dan luas bangunan; ada atribut lebar muka dan akses jalan.
    'Ruko' => [
        'luas_tanah' => true,
        'luas_bangunan' => true,
        'spek' => [
            'jumlah_lantai' => ['Jumlah lantai', 'number', '', []],
            'lebar_depan'   => ['Lebar', 'number', 'm', []],
            'kamar_mandi'   => ['Kamar mandi', 'number', '', []],
            'daya_listrik'  => ['Daya listrik', 'number', 'watt', []],
            'akses_jalan'   => ['Akses jalan', 'select', '', ['Jalan utama', 'Jalan lingkungan', 'Dalam kompleks']],
            'kondisi'       => ['Kondisi', 'select', '', ['Baru', 'Bekas - terawat', 'Perlu renovasi']],
        ],
    ],
    // TIPE TANAH: hanya luas tanah (luas_bangunan false), sehingga isian luas bangunan disembunyikan.
    'Tanah' => [
        'luas_tanah' => true,
        'luas_bangunan' => false,
        'spek' => [
            'peruntukan'  => ['Peruntukan', 'select', '', ['Perumahan', 'Komersial', 'Industri', 'Pertanian / kebun']],
            'lebar_depan' => ['Lebar', 'number', 'm', []],
            'kontur'      => ['Kontur tanah', 'select', '', ['Datar', 'Miring', 'Berbukit']],
            'akses_jalan' => ['Akses jalan', 'select', '', ['Jalan utama', 'Jalan lingkungan', 'Jalan setapak']],
        ],
    ],
    // TIPE APARTEMEN: tidak punya luas tanah; luas_bangunan dipakai sebagai LUAS UNIT.
    'Apartemen' => [
        'luas_tanah' => false,
        'luas_bangunan' => true, // dipakai sebagai luas unit
        'spek' => [
            'nama_gedung' => ['Nama gedung / tower', 'text', '', []],
            'lantai_unit' => ['Lantai unit', 'number', '', []],
            'kamar_tidur' => ['Kamar tidur', 'number', '', []],
            'kamar_mandi' => ['Kamar mandi', 'number', '', []],
            'furnishing'  => ['Furnishing', 'select', '', ['Unfurnished', 'Semi furnished', 'Fully furnished']],
            'parkir'      => ['Parkir', 'number', '', []],
        ],
    ],
];

// Label kolom luas bisa berbeda per tipe
// label_luas(): mengembalikan teks label kolom luas.
// Untuk apartemen kolom luas_bangunan diberi label 'Luas unit', selain itu 'Luas bangunan'/'Luas tanah'.
function label_luas(string $tipe, string $kolom): string
{
    if ($kolom === 'luas_bangunan') return $tipe === 'Apartemen' ? 'Luas unit' : 'Luas bangunan';
    return 'Luas tanah';
}

// Ambil atribut khusus sebuah properti: ['kamar_tidur' => '3', ...]
// spek_ambil(): mengambil semua atribut khusus sebuah properti dari tabel properti_spesifikasi.
// FETCH_KEY_PAIR menghasilkan array kunci => nilai, contoh ['kamar_tidur' => '3', 'kamar_mandi' => '2'].
function spek_ambil(PDO $pdo, int $id): array
{
    $s = $pdo->prepare('SELECT kunci, nilai FROM properti_spesifikasi WHERE id_properti = ?');
    $s->execute([$id]);
    return $s->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Ubah atribut jadi daftar [label, nilai tampil] sesuai urutan definisi tipe
// spek_tampil(): mengubah atribut menjadi daftar [label, nilai+satuan] siap tampil di halaman detail.
// Urutan mengikuti definisi tipe di atas, dan atribut yang kosong dilewati.
function spek_tampil(string $tipe, array $spek): array
{
    $out = [];
    // Membongkar tiap definisi atribut: $k = kunci, $label = nama tampil, $satuan = satuan (mis. watt).
    foreach (TIPE_PROPERTI[$tipe]['spek'] ?? [] as $k => [$label,, $satuan]) {
        if (isset($spek[$k]) && $spek[$k] !== '') {
            $out[] = [$label, $spek[$k] . ($satuan ? ' ' . $satuan : '')];
        }
    }
    return $out;
}

// Ringkasan satu baris untuk kartu di beranda
// ringkas_luas(): membuat teks ringkas luas untuk kartu properti di beranda,
// contoh: 'LT 120 m² · LB 90 m²', atau 'Unit 36 m²' untuk apartemen. Hanya menampilkan luas yang relevan bagi tipenya.
function ringkas_luas(array $r): string
{
    $c = TIPE_PROPERTI[$r['tipe']] ?? ['luas_tanah' => true, 'luas_bangunan' => true];
    $p = [];
    if ($c['luas_tanah'] && $r['luas_tanah'] !== null) $p[] = 'LT ' . $r['luas_tanah'] . ' m²';
    if ($c['luas_bangunan'] && $r['luas_bangunan'] !== null) {
        $p[] = ($r['tipe'] === 'Apartemen' ? 'Unit ' : 'LB ') . $r['luas_bangunan'] . ' m²';
    }
    return implode(' · ', $p);
}

// Validasi & bersihkan input atribut dari form untuk tipe tertentu.
// Hanya kunci yang terdaftar untuk tipe itu yang diterima.
// spek_bersihkan(): VALIDASI atribut khusus dari form admin sebelum disimpan.
// - Hanya kunci yang terdaftar pada tipe tersebut yang diterima (input liar diabaikan).
// - number : harus angka bulat dan tidak lebih dari 1.000.000
// - select : nilai harus salah satu opsi yang tersedia
// - text   : dipotong maksimal 100 karakter
// Nilai kosong tidak disimpan.
function spek_bersihkan(string $tipe, array $post): array
{
    $out = [];
    foreach (TIPE_PROPERTI[$tipe]['spek'] ?? [] as $k => [, $jenis,, $opsi]) {
        // Ambil nilai dari $_POST['spek'][kunci] dan buang spasi di awal/akhir.
        $v = trim((string)($post['spek'][$k] ?? ''));
        if ($v === '') continue;
        if ($jenis === 'number') {
            if (!ctype_digit($v) || (int)$v > 1000000) continue;
        } elseif ($jenis === 'select') {
            if (!in_array($v, $opsi, true)) continue;
        } else {
            $v = mb_substr($v, 0, 100);
        }
        $out[$k] = $v;
    }
    return $out;
}
