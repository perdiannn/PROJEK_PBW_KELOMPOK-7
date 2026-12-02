<?php require 'config.php';
// detail.php - DETAIL SATU PROPERTI + FORM MINAT PEMBELI.
// Fungsi: menampilkan foto, spesifikasi (menyesuaikan tipe), deskripsi, dan form 'Hubungi agen'.
// Saat pembeli mengirim form, dibuat satu pengajuan (permintaan) dan - bila diisi - usulan jadwal/harga awal,
// lalu pembeli diarahkan ke halaman percakapan (pengajuan.php).
// Memuat fungsi negosiasi; yang dipakai di halaman ini: neg_buat() untuk membuat usulan awal.
require 'includes/negosiasi.php';
// Data user login (null bila pengunjung).
$u = user();
// ID properti dari URL (?id=...), dipaksa menjadi angka.
$id = (int)($_GET['id'] ?? 0);
$msg = '';
$err = '';
// Ambil data properti + nama dan telepon agen penanggung jawab (JOIN ke tabel users).
$s = $pdo->prepare('SELECT p.*, us.nama agen, us.telepon telepon_agen FROM properti p JOIN users us ON us.id_user=p.id_agen WHERE p.id_properti=?');
$s->execute([$id]);
$r = $s->fetch();
// Properti tidak ada -> HTTP 404.
if (!$r) {
    http_response_code(404);
    die('Properti tidak ditemukan');
}
// Blok ini diproses saat pembeli menekan tombol Kirim pada form minat.
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Hanya pembeli yang login yang boleh mengajukan minat; selain itu diarahkan ke login.
    if (!$u || $u['role'] != 'pembeli') {
        header('Location: login.php');
        exit;
    }
    // Isi pesan pertama untuk agen.
    $pesan = trim($_POST['pesan'] ?? '');
    // Cek apakah pembeli ini sudah punya pengajuan AKTIF (belum Selesai/Dibatalkan) untuk properti yang sama.
    $ada = $pdo->prepare('SELECT id_permintaan FROM permintaan WHERE id_user=? AND id_properti=? AND status NOT IN ("Selesai","Dibatalkan") LIMIT 1');
    $ada->execute([$u['id'], $id]);
    // Urutan validasi: properti sudah terjual -> pesan kosong -> sudah ada pengajuan aktif -> baru simpan.
    if ($r['status'] == 'Terjual') {
        $err = 'Properti ini sudah terjual.';
    } elseif ($pesan === '') {
        $err = 'Pesan wajib diisi.';
        // Sudah ada pengajuan aktif: tidak membuat duplikat, langsung arahkan ke pengajuan tersebut.
    } elseif ($idAda = $ada->fetchColumn()) {
        flash('Anda sudah punya pengajuan aktif untuk properti ini. Lanjutkan di sini.');
        header('Location: pengajuan.php?id=' . $idAda);
        exit;
    } else {
        try {
            // Transaksi: pembuatan pengajuan + usulan awal harus berhasil semuanya atau dibatalkan semuanya.
            $pdo->beginTransaction();
            // Simpan pengajuan baru (status otomatis 'Diajukan').
            $pdo->prepare('INSERT INTO permintaan(id_user,id_properti,pesan) VALUES(?,?,?)')->execute([$u['id'], $id, $pesan]);
            // ID pengajuan yang baru dibuat, dipakai untuk usulan dan redirect.
            $nid = (int)$pdo->lastInsertId();
            // Simpan pesan pertama pembeli ke riwayat komunikasi.
            $pdo->prepare('INSERT INTO pesan(id_permintaan,id_pengirim,isi) VALUES(?,?,?)')
                ->execute([$nid, $u['id'], $pesan]);
            // Usulan awal dari pembeli (opsional): jadwal survei & harga tawaran, menunggu persetujuan agen
            // Jika pembeli mengisi usulan jadwal survei -> simpan sebagai usulan 'Jadwal' (menunggu persetujuan agen).
            if (!empty($_POST['tgl'])) neg_buat($pdo, $nid, (int)$u['id'], 'Jadwal');
            // Jika pembeli mengisi tawaran harga -> simpan usulan 'Harga' dan ubah status pengajuan jadi 'Negosiasi Harga'.
            if (!empty($_POST['harga'])) {
                neg_buat($pdo, $nid, (int)$u['id'], 'Harga');
                $pdo->prepare('UPDATE permintaan SET status="Negosiasi Harga" WHERE id_permintaan=?')->execute([$nid]);
            }
            // Simpan permanen.
            $pdo->commit();
            flash('Permintaan terkirim. Agen akan menanggapi usulan Anda di sini.');
            // Arahkan pembeli ke halaman percakapan pengajuan barunya.
            header('Location: pengajuan.php?id=' . $nid);
            exit;
            // Kesalahan validasi (mis. tanggal sudah lewat): batalkan transaksi dan tampilkan pesan di form.
        } catch (DomainException $x) {
            $pdo->rollBack();
            $err = $x->getMessage();
            // Kesalahan lain: batalkan transaksi dan lempar ulang.
        } catch (Throwable $x) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $x;
        }
    }
}
// Ambil semua nama file foto properti untuk galeri.
$f = $pdo->prepare('SELECT nama_file FROM foto_properti WHERE id_properti=? ORDER BY id_foto');
$f->execute([$id]);
// FETCH_COLUMN: hasil berupa array sederhana berisi nama file.
$fotos = $f->fetchAll(PDO::FETCH_COLUMN);

// Informasi detail disesuaikan dengan tipe properti
// Menyusun daftar [label, nilai] untuk tabel spesifikasi: luas, sertifikat, lalu atribut khusus tipe.
$info = [];
// Konfigurasi tipe ini (apakah luas tanah/bangunan dipakai).
$c = TIPE_PROPERTI[$r['tipe']] ?? ['luas_tanah' => true, 'luas_bangunan' => true];
// Luas tanah hanya ditampilkan bila relevan untuk tipe tersebut dan terisi.
if ($c['luas_tanah'] && $r['luas_tanah'] !== null) $info[] = [label_luas($r['tipe'], 'luas_tanah'), $r['luas_tanah'] . ' m²'];
if ($c['luas_bangunan'] && $r['luas_bangunan'] !== null) $info[] = [label_luas($r['tipe'], 'luas_bangunan'), $r['luas_bangunan'] . ' m²'];
// Sertifikat ditampilkan bila diisi admin.
if ($r['sertifikat']) $info[] = ['Sertifikat', $r['sertifikat']];
// Tambahkan atribut khusus tipe (kamar tidur, peruntukan, dll) dari tabel properti_spesifikasi.
foreach (spek_tampil($r['tipe'], spek_ambil($pdo, $id)) as $x) $info[] = $x;

// Judul halaman = judul properti.
$title = $r['judul'];
require 'includes/header.php'; ?>
<?php /* Menampilkan pesan error/flash (mis. validasi gagal atau info dari redirect). */ ?>
<?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
<?php tampil_flash(); ?>
<?php /* KARTU DETAIL PROPERTI. */ ?>
<div class="card" style="padding:20px">
    <h2 style="margin-top:0"><?= e($r['judul']) ?></h2><span class="tag <?= strtok($r['status'], ' ') ?>"><?= e($r['status']) ?></span> <span class="tag"><?= e($r['tipe']) ?></span>
    <p class="price"><?= rp($r['harga']) ?></p>
    <p class="mut"><?= e($r['lokasi']) ?> · Agen: <?= e($r['agen']) ?><?= $r['telepon_agen'] && $r['telepon_agen'] !== '-' ? ' (' . e($r['telepon_agen']) . ')' : '' ?></p>
    <?php /* GALERI FOTO: tampil semua foto, atau placeholder bila belum ada. */ ?>
    <div class="gal"><?php foreach ($fotos as $x): ?><img src="uploads/<?= e($x) ?>" alt=""><?php endforeach;
        if (!$fotos) echo '<div class="ph" style="grid-column:1/-1">Belum ada foto</div>'; ?></div>
    <?php /* TABEL SPESIFIKASI: array_chunk membagi data jadi 2 pasang label-nilai per baris. */ ?>
    <?php if ($info): ?>
        <table style="margin-top:16px">
            <?php foreach (array_chunk($info, 2) as $pair): ?>
                <tr>
                    <?php foreach ($pair as [$lb, $val]): ?><th><?= e($lb) ?></th>
                        <td><?= e($val) ?></td><?php endforeach; ?>
                    <?php if (count($pair) < 2): ?><th></th>
                        <td></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
    <?php /* Deskripsi: e() mengamankan HTML, nl2br() mengubah baris baru menjadi <br>. */ ?>
    <p><?= nl2br(e($r['deskripsi'])) ?></p>
</div>
<?php /* FORM MINAT: hanya tampil bila properti belum terjual. */ ?>
<?php if ($r['status'] != 'Terjual'): ?><div class="box">
        <h3 style="margin-top:0">Tertarik? Hubungi agen</h3>
        <?php /* Pembeli login melihat form; pengunjung/role lain melihat ajakan untuk masuk. */ ?>
        <?php if ($u && $u['role'] == 'pembeli'): ?>
            <form class="f" method="post"><?= csrf() ?>
                <?php /* Pesan wajib diisi. Dua isian di bawah (jadwal & harga) bersifat opsional. */ ?>
                <textarea name="pesan" rows="3" required placeholder="Tulis pesan untuk agen"></textarea>
                <div class="row">
                    <div><label>Usulan jadwal survei (opsional)</label><input type="datetime-local" name="tgl" min="<?= date('Y-m-d\TH:i') ?>"></div>
                    <div><label>Tawaran harga (opsional, Rp)</label><input type="number" name="harga" min="1" step="1"></div>
                </div>
                <p class="mut" style="margin:0">Jadwal dan harga baru berlaku setelah disetujui agen. Agen juga bisa mengajukan usulan tandingan.</p>
                <button>Kirim</button>
            </form>
        <?php else: ?><p class="mut"><a href="login.php">Masuk</a> sebagai pembeli untuk menghubungi agen.</p><?php endif; ?>
    </div><?php endif; ?>
<?php require 'includes/footer.php';
