
<?php require 'config.php';
// index.php - BERANDA / KATALOG PROPERTI (halaman publik, tanpa login).
// Menampilkan kartu properti + form filter (lokasi, tipe, status, rentang harga).
// Query dibangun dinamis: setiap filter yang diisi menambah satu kondisi WHERE.
// $title dipakai header.php sebagai judul tab browser.
$title = 'Beranda';
// Daftar kondisi WHERE. '1=1' selalu benar, sehingga kondisi lain bisa ditambah dengan AND tanpa memikirkan kondisi pertama.
$w = ['1=1'];
// Daftar nilai parameter untuk tanda ? pada query (prepared statement, aman dari SQL Injection).
$p = [];
// Filter lokasi: pencarian sebagian kata memakai LIKE '%kata%'.
if (!empty($_GET['lokasi'])) {
    $w[] = 'lokasi LIKE ?';
    $p[] = '%' . $_GET['lokasi'] . '%';
}
// Filter tipe & status: dicocokkan persis (kolom ditentukan dari daftar tetap, bukan dari input user, sehingga aman).
foreach (['tipe', 'status'] as $k) if (!empty($_GET[$k])) {
    $w[] = "$k=?";
    $p[] = $_GET[$k];
}
// Filter harga minimum (diubah ke integer).
if (!empty($_GET['min'])) {
    $w[] = 'harga>=?';
    $p[] = (int)$_GET['min'];
}
// Filter harga maksimum (diubah ke integer).
if (!empty($_GET['max'])) {
    $w[] = 'harga<=?';
    $p[] = (int)$_GET['max'];
}
// Query utama: semua kolom properti + SATU foto pertama (subquery, LIMIT 1) sebagai thumbnail.
// Kondisi WHERE disusun dari array $w dengan implode(' AND '). Urutan: properti terbaru lebih dulu.
$s = $pdo->prepare('SELECT p.*,(SELECT nama_file FROM foto_properti f WHERE f.id_properti=p.id_properti ORDER BY id_foto LIMIT 1) foto FROM properti p WHERE ' . implode(' AND ', $w) . ' ORDER BY created_at DESC');
// Menjalankan query dengan parameter dari array $p.
$s->execute($p);
// Ambil semua hasil ke array $rows untuk ditampilkan di bawah.
$rows = $s->fetchAll();
require 'includes/header.php'; ?>
<?php /* HERO: banner judul di bagian atas beranda. */ ?>
<div class="hero">
    <h1>Temukan Properti Impian Anda</h1>
    <p>Rumah, ruko, tanah, dan apartemen terverifikasi dengan harga transparan.</p>
</div>
<?php /* FORM FILTER (metode GET agar hasil pencarian bisa di-bookmark/dibagikan lewat URL). Nilai lama diisi ulang supaya filter tidak hilang. */ ?>
<form class="box f" method="get">
    <div class="row">
        <input name="lokasi" placeholder="Lokasi" value="<?= e($_GET['lokasi'] ?? '') ?>">
        <select name="tipe">
            <option value="">Semua tipe</option><?php foreach (['Rumah', 'Ruko', 'Tanah', 'Apartemen'] as $t): ?><option <?= ($_GET['tipe'] ?? '') == $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
        </select>
        <select name="status">
            <option value="">Semua status</option><?php foreach (['Tersedia', 'Dalam Negosiasi', 'Terjual'] as $t): ?><option <?= ($_GET['status'] ?? '') == $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="min" placeholder="Harga min" value="<?= e($_GET['min'] ?? '') ?>"><input type="number" name="max" placeholder="Harga maks" value="<?= e($_GET['max'] ?? '') ?>">
        <button>Cari</button>
    </div>
</form>
<?php /* GRID KARTU PROPERTI: satu kartu per properti, seluruh kartu adalah tautan ke detail.php?id=... */ ?>
<div class="grid"><?php foreach ($rows as $r): ?>
    <a class="card" href="detail.php?id=<?= $r['id_properti'] ?>">
            <?php /* Thumbnail: jika ada foto dipakai sebagai background-image, jika tidak tampil teks 'Belum ada foto'. */ ?>
            <div class="ph" <?= $r['foto'] ? 'style="background-image:url(uploads/' . e($r['foto']) . ')"' : '' ?>><?= $r['foto'] ? '' : 'Belum ada foto' ?></div>
            <?php /* Badge status & tipe. strtok(status, ' ') mengambil kata pertama sebagai nama class CSS (mis. 'Dalam' dari 'Dalam Negosiasi'). */ ?>
            <div class="b">
                <span class="tag <?= strtok($r['status'], ' ') ?>"><?= e($r['status']) ?></span> 
                <span class="tag"><?= e($r['tipe']) ?></span>
                <h3 style="margin:8px 0 4px;color:#1f2933"><?= e($r['judul']) ?></h3>
                <?php /* Lokasi + ringkasan luas sesuai tipe (fungsi ringkas_luas dari properti_tipe.php). */ ?>
                <div class="mut"><?= e($r['lokasi']) ?><?= ringkas_luas($r) ? ' · ' . e(ringkas_luas($r)) : '' ?></div>
                <div class="price"><?= rp($r['harga']) ?></div>
            </div>
        </a>
    <?php endforeach;
    // Jika tidak ada properti yang cocok dengan filter, tampilkan pesan kosong.
    if (!$rows) echo '<p class="mut">Tidak ada properti yang cocok.</p>'; ?></div>
<?php require 'includes/footer.php';

