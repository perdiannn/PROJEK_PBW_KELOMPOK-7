<?php
// akun.php - 'PENGAJUAN SAYA' (khusus role pembeli).
// Daftar semua pengajuan minat milik pembeli, status, jadwal survei, dan tombol menuju ruang percakapan.
require_once 'config.php';
// Halaman hanya untuk pembeli; role lain dialihkan ke login.
need(['pembeli']);
$u = user();

// Query daftar pengajuan milik pembeli yang login. Kolom tambahan memakai subquery:
//  - survei        : tanggal survei terdekat yang sudah terjadwal/terkonfirmasi (MIN)
//  - total_pesan   : jumlah pesan chat pada pengajuan itu
//  - perlu_respons : jumlah usulan 'Menunggu' yang diajukan ORANG LAIN (agen), artinya menunggu jawaban pembeli
// Tanda ? pertama = id user (untuk perlu_respons), ? kedua = id user (untuk WHERE r.id_user).
$s = $pdo->prepare(
    'SELECT r.*, p.judul, p.tipe, p.lokasi, p.harga, ag.nama AS nama_agen,
            (SELECT MIN(j.tanggal_survei) FROM jadwal_survei j WHERE j.id_permintaan = r.id_permintaan AND j.status_survei IN ("Dijadwalkan", "Dikonfirmasi")) AS survei,
            (SELECT COUNT(*) FROM pesan m WHERE m.id_permintaan = r.id_permintaan) AS total_pesan,
            (SELECT COUNT(*) FROM usulan x WHERE x.id_permintaan = r.id_permintaan AND x.status = "Menunggu" AND x.id_pengusul != ?) AS perlu_respons
    FROM permintaan r
    JOIN properti p ON p.id_properti = r.id_properti
    JOIN users ag ON ag.id_user = p.id_agen
    WHERE r.id_user = ?
    ORDER BY r.tanggal DESC'
);
// Dua tanda ? diisi dengan id pembeli yang sedang login.
$s->execute([$u['id'], $u['id']]);
$rows = $s->fetchAll();

// Judul halaman.
$title = 'Pengajuan Saya';
require 'includes/header.php';
?>
<h2>Pengajuan & Minat Properti Saya</h2>
<p class="mut">Pantau status pengajuan, jadwal survei fisik, dan buka ruang percakapan dua arah dengan agen.</p>

<?php /* Pesan sekali-tampil (sukses/error) dari proses sebelumnya. */ ?>
<?php tampil_flash(); ?>

<?php /* Pembungkus tabel (bisa discroll horizontal di layar kecil). */ ?>
<div class="tablewrap">
    <table>
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Properti</th>
                <th>Agen Pengelola</th>
                <th>Status</th>
                <th>Jadwal Survei</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php /* Satu baris tabel per pengajuan. */ ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(tgl($r['tanggal'])) ?></td>
                    <td>
                        <b><?= e($r['judul']) ?></b>
                        <div class="mut"><?= e($r['tipe']) ?> · <?= e($r['lokasi']) ?> · <?= rp($r['harga']) ?></div>
                    </td>
                    <td><?= e($r['nama_agen']) ?></td>
                    <td>
                        <?php /* Badge status. Nama class dibuat dari kata pertama status (spasi dihapus) agar cocok dengan CSS .tag. */ ?>
                        <span class="tag <?= e(str_replace(' ', '', strtok($r['status'], ' '))) ?>"><?= e($r['status']) ?></span>
                        <?php /* Jika harga sudah disepakati, tampilkan nilainya. */ ?>
                        <?php if ($r['harga_sepakat']): ?>
                            <div class="mut" style="font-size:12px;margin-top:4px">Harga deal: <b><?= rp($r['harga_sepakat']) ?></b></div>
                        <?php endif; ?>
                        <?php /* Penanda bila ada usulan dari agen yang menunggu tanggapan pembeli. */ ?>
                        <?php if ($r['perlu_respons'] > 0): ?>
                            <div style="margin-top:4px"><span class="badge" style="background:#fef3c7;color:#92400e"> Butuh respon</span></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php /* Tanggal survei terdekat (atau '-' bila belum ada). */ ?>
                        <?= $r['survei'] ? '<span class="tag" style="background:#e0f2fe;color:#0369a1">' . e(tgl($r['survei'])) . '</span>' : '<span class="mut">-</span>' ?>
                    </td>
                    <td>
                        <?php /* Tombol menuju ruang percakapan + negosiasi untuk pengajuan ini. */ ?>
                        <a class="btn" href="<?= BASE ?>/percakapan.php?id=<?= (int)$r['id_permintaan'] ?>">Buka Percakapan</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php /* Pesan kosong bila pembeli belum punya pengajuan. */ ?>
            <?php if (!$rows): ?>
                <tr>
                    <td colspan="6" class="mut" style="text-align:center;padding:24px">
                        Belum ada pengajuan properti. Silakan jelajahi <a href="<?= BASE ?>/">Katalog Properti</a> dan kirimkan minat Anda.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>


<?php require 'includes/footer.php'; ?>
