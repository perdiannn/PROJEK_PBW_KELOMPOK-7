<?php
// agen/index.php - DASHBOARD AGEN: ringkasan angka kerja agen yang sedang login.
// Semua statistik hanya menghitung data milik agen ini (filter p.id_agen = id user).
// Muat config dari folder induk (halaman ini berada di subfolder agen/).
require_once '../config.php';
// Hanya role agen yang boleh membuka halaman ini.
need(['agen']);
$u = user();

// Statistik Agen
// Jumlah properti yang ditangani agen.
$sProperti = $pdo->prepare('SELECT COUNT(*) FROM properti WHERE id_agen = ?');
$sProperti->execute([$u['id']]);
$totalProperti = (int)$sProperti->fetchColumn();

// Jumlah pengajuan yang masih berjalan (status bukan Selesai/Dibatalkan).
$sAktif = $pdo->prepare('SELECT COUNT(*) FROM permintaan r JOIN properti p ON p.id_properti = r.id_properti WHERE p.id_agen = ? AND r.status NOT IN ("Selesai", "Dibatalkan")');
$sAktif->execute([$u['id']]);
$totalAktif = (int)$sAktif->fetchColumn();

// Jumlah usulan jadwal/harga dari pembeli yang menunggu respons agen (pengusul bukan agen ini).
$sUsulan = $pdo->prepare('SELECT COUNT(*) FROM usulan x JOIN permintaan r ON r.id_permintaan = x.id_permintaan JOIN properti p ON p.id_properti = r.id_properti WHERE p.id_agen = ? AND x.status = "Menunggu" AND x.id_pengusul != ?');
$sUsulan->execute([$u['id'], $u['id']]);
$totalMenunggu = (int)$sUsulan->fetchColumn();

// Jumlah transaksi penjualan yang sukses (status Selesai).
$sDeal = $pdo->prepare('SELECT COUNT(*) FROM transaksi_penjualan t JOIN properti p ON p.id_properti = t.id_properti WHERE p.id_agen = ? AND t.status = "Selesai"');
$sDeal->execute([$u['id']]);
$totalDeal = (int)$sDeal->fetchColumn();

// Judul halaman.
$title = 'Dashboard Agen';
require '../includes/header.php';
?>
<h2>Dashboard Agen: <?= e($u['nama']) ?></h2>
<p class="mut">Kelola komunikasi dengan calon pembeli, atur jadwal survei lapangan, lakukan tawar-menawar harga, dan catat transaksi final properti.</p>

<?php /* KARTU STATISTIK: grid 4 kotak. Kotak 'Usulan Butuh Respons' diberi warna peringatan bila ada yang menunggu. */ ?>
<div class="stat">
    <div class="box">
        <b><?= $totalProperti ?></b>
        Properti Ditangani
    </div>
    <div class="box">
        <b><?= $totalAktif ?></b>
        Pengajuan Berjalan
    </div>
    <div class="box" style="<?= $totalMenunggu > 0 ? 'border-color:#f59e0b' : '' ?>">
        <b style="<?= $totalMenunggu > 0 ? 'color:#d97706' : '' ?>"><?= $totalMenunggu ?></b>
        Usulan Butuh Respons
    </div>
    <div class="box">
        <b style="color:#059669"><?= $totalDeal ?></b>
        Transaksi Penjualan Sukses
    </div>
</div>

<?php /* Tombol pintas ke daftar pengajuan dan katalog publik. */ ?>
<div class="actions" style="margin-top:20px; gap:20px">
    <a class="btn" href="permintaan.php">Lihat Pengajuan & Chat Pembeli</a>
    <a class="btn sec" href="<?= BASE ?>/">Lihat Katalog Publik</a>
</div>

<?php require '../includes/footer.php'; ?>