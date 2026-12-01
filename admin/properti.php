<?php
// admin/properti.php - KELOLA PROPERTI (khusus admin): tambah, edit, hapus, upload foto.
// Form menyesuaikan tipe properti (Rumah/Ruko/Tanah/Apartemen) dengan bantuan includes/properti_tipe.php + JavaScript.
// Admin juga menugaskan agen penanggung jawab untuk setiap properti.
require '../config.php';
// Admin HANYA mengelola data properti (agen mengelola pengajuan & survei).
need(['admin']);
$msg = '';
$err = '';
// Daftar status properti yang valid.
$STATUS = ['Tersedia', 'Dalam Negosiasi', 'Terjual'];

// Agen aktif yang boleh ditugaskan (+ agen yang sedang memegang properti saat edit)
// daftar_agen(): agen untuk dropdown 'penanggung jawab': agen yang Aktif, ditambah agen yang sedang memegang properti (agar tetap tampil saat edit).
function daftar_agen(PDO $pdo, int $termasuk = 0): array
{
    $s = $pdo->prepare(
        'SELECT id_user, nama, status_akun AS status FROM users
        WHERE role = "agen" AND (status_akun = "Aktif" OR id_user = ?) ORDER BY nama'
    );
    $s->execute([$termasuk]);
    return $s->fetchAll();
}

// PROSES FORM. Aksi dari input hidden 'a': hapus | simpan.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['a'] ?? '';
    // ID properti (0 = properti baru).
    $id = (int) ($_POST['id'] ?? 0);

    // AKSI HAPUS properti. Foto di folder uploads ikut dihapus.
    if ($a === 'hapus') {
        try {
            // Ambil nama file foto lebih dulu (sebelum barisnya terhapus oleh ON DELETE CASCADE).
            $fs = $pdo->prepare('SELECT nama_file FROM foto_properti WHERE id_properti = ?');
            $fs->execute([$id]);
            $fs = $fs->fetchAll(PDO::FETCH_COLUMN);
            // Hapus properti. Baris foto & spesifikasi ikut terhapus otomatis (CASCADE).
            $pdo->prepare('DELETE FROM properti WHERE id_properti = ?')->execute([$id]);
            foreach ($fs as $x) {
                // Hapus file foto dari disk (@ menekan peringatan bila file tidak ada).
                @unlink('../uploads/' . $x);
            }
            $msg = 'Properti dihapus.';
        } catch (PDOException $x) {
            // Penghapusan ditolak foreign key bila properti sudah punya transaksi penjualan.
            $err = 'Gagal: properti sudah punya transaksi.';
        }
    }

    // AKSI SIMPAN (tambah atau edit): ambil input, validasi, lalu simpan.
    if ($a === 'simpan') {
        // Ambil isian form. harga & id_agen diubah menjadi integer.
        $tipe = $_POST['tipe'] ?? '';
        $status = $_POST['status'] ?? '';
        $judul = trim($_POST['judul'] ?? '');
        $lokasi = trim($_POST['lokasi'] ?? '');
        $harga = (int) ($_POST['harga'] ?? 0);
        $idAgen = (int) ($_POST['id_agen'] ?? 0);
        $sert = $_POST['sertifikat'] ?? '';
        // Konfigurasi tipe terpilih; null bila tipe tidak valid.
        $cfg = TIPE_PROPERTI[$tipe] ?? null;

        // Agen harus aktif, kecuali tidak diganti saat edit
        // Cek bahwa agen yang dipilih benar-benar berrole agen dan statusnya Aktif.
        $cekAgen = $pdo->prepare('SELECT status_akun FROM users WHERE id_user = ? AND role = "agen"');
        $cekAgen->execute([$idAgen]);
        $stAgen = $cekAgen->fetchColumn();
        // Saat edit: ambil agen lama agar properti tetap bisa disimpan dengan agen nonaktif yang sama (tidak dipaksa ganti).
        $agenLama = 0;
        if ($id) {
            $q = $pdo->prepare('SELECT id_agen FROM properti WHERE id_properti = ?');
            $q->execute([$id]);
            $agenLama = (int) $q->fetchColumn();
        }

        // RANTAI VALIDASI: tipe, judul & lokasi, harga > 0, status valid, agen aktif. Pesan error pertama yang terkena dipakai.
        if (!$cfg) $err = 'Tipe properti tidak valid.';
        elseif ($judul === '' || $lokasi === '') $err = 'Judul dan lokasi wajib diisi.';
        elseif ($harga <= 0) $err = 'Harga harus lebih dari 0.';
        elseif (!in_array($status, $STATUS, true)) $err = 'Status tidak valid.';
        elseif (!$stAgen || ($stAgen !== 'Aktif' && $idAgen !== $agenLama)) $err = 'Pilih agen yang aktif.';

        // Lolos validasi -> proses penyimpanan.
        if (!$err) {
            // Luas tanah/bangunan hanya disimpan bila relevan untuk tipe tsb; selain itu NULL. max(0, ...) mencegah angka negatif.
            $lt = $cfg['luas_tanah'] && ($_POST['lt'] ?? '') !== '' ? max(0, (int) $_POST['lt']) : null;
            $lb = $cfg['luas_bangunan'] && ($_POST['lb'] ?? '') !== '' ? max(0, (int) $_POST['lb']) : null;
            // Sertifikat hanya diterima bila termasuk daftar pilihan.
            $sert = in_array($sert, SERTIFIKAT, true) ? $sert : null;
            // Validasi atribut khusus tipe (lihat properti_tipe.php).
            $spek = spek_bersihkan($tipe, $_POST);
            // Array parameter yang sama dipakai untuk INSERT maupun UPDATE.
            $d = [$judul, trim($_POST['deskripsi'] ?? ''), $harga, $lokasi, $tipe, $lt, $lb, $sert, $status, $idAgen];

            // Transaksi: data properti dan atribut khusus harus tersimpan bersamaan.
            $pdo->beginTransaction();
            try {
                // Jika ada id -> UPDATE properti yang ada; jika tidak -> INSERT properti baru.
                if ($id) {
                    $pdo->prepare(
                        'UPDATE properti SET judul=?, deskripsi=?, harga=?, lokasi=?, tipe=?, luas_tanah=?, luas_bangunan=?, sertifikat=?, status=?, id_agen=?
                        WHERE id_properti=?'
                    )->execute([...$d, $id]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO properti (judul, deskripsi, harga, lokasi, tipe, luas_tanah, luas_bangunan, sertifikat, status, id_agen)
                        VALUES (?,?,?,?,?,?,?,?,?,?)'
                    )->execute($d);
                    // Ambil id properti baru untuk menyimpan atribut dan foto.
                    $id = (int) $pdo->lastInsertId();
                }
                // Atribut khusus tipe: tulis ulang seluruhnya
                $pdo->prepare('DELETE FROM properti_spesifikasi WHERE id_properti = ?')->execute([$id]);
                // Simpan setiap atribut khusus sebagai satu baris (kunci, nilai).
                $ins = $pdo->prepare('INSERT INTO properti_spesifikasi (id_properti, kunci, nilai) VALUES (?,?,?)');
                foreach ($spek as $k => $v) $ins->execute([$id, $k, $v]);
                // Simpan permanen.
                $pdo->commit();
                // Jika gagal: batalkan semua perubahan lalu lempar ulang error.
            } catch (Throwable $x) {
                $pdo->rollBack();
                throw $x;
            }

            // Upload foto
            // UPLOAD FOTO (boleh banyak file). Lewati file bermasalah atau lebih dari 2 MB (2097152 byte).
            foreach ($_FILES['foto']['tmp_name'] ?? [] as $i => $t) {
                if (!$t || $_FILES['foto']['error'][$i] || $_FILES['foto']['size'][$i] > 2097152) continue;
                // Validasi jenis file dari ISI file (finfo), bukan dari ekstensi: hanya JPG, PNG, WEBP yang diterima.
                $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][(new finfo(FILEINFO_MIME_TYPE))->file($t)] ?? null;
                if (!$ext) continue;
                // Nama file acak agar tidak bentrok dan tidak bisa ditebak.
                $n = bin2hex(random_bytes(8)) . '.' . $ext;
                // Pindahkan file ke folder uploads/ lalu catat namanya di tabel foto_properti.
                move_uploaded_file($t, '../uploads/' . $n);
                $pdo->prepare('INSERT INTO foto_properti (id_properti, nama_file) VALUES (?,?)')->execute([$id, $n]);
            }
            $msg = 'Properti disimpan.';
        }
    }
}

// Data form (default / edit)
// DATA AWAL FORM: nilai default untuk properti baru. Kunci array sama dengan nama kolom tabel properti.
$e = [
    'judul' => '',
    'deskripsi' => '',
    'harga' => '',
    'lokasi' => '',
    'tipe' => 'Rumah',
    'luas_tanah' => '',
    'luas_bangunan' => '',
    'sertifikat' => '',
    'status' => 'Tersedia',
    'id_agen' => 0,
    'id_properti' => 0,
];
$spekE = [];
// Mode EDIT (?edit=id): isi form dari data database dan atribut khususnya.
if (!empty($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM properti WHERE id_properti = ?');
    $s->execute([(int) $_GET['edit']]);
    if ($row = $s->fetch()) {
        $e = $row;
        $spekE = spek_ambil($pdo, (int) $row['id_properti']);
    }
    // Jika simpan gagal: isi form dengan input terakhir user agar tidak perlu mengetik ulang.
} elseif ($err) {
    // simpan gagal: pertahankan isian
    $e = array_merge($e, [
        'judul' => $_POST['judul'] ?? '',
        'deskripsi' => $_POST['deskripsi'] ?? '',
        'harga' => $_POST['harga'] ?? '',
        'lokasi' => $_POST['lokasi'] ?? '',
        'tipe' => $_POST['tipe'] ?? 'Rumah',
        'luas_tanah' => $_POST['lt'] ?? '',
        'luas_bangunan' => $_POST['lb'] ?? '',
        'sertifikat' => $_POST['sertifikat'] ?? '',
        'status' => $_POST['status'] ?? 'Tersedia',
        'id_agen' => (int) ($_POST['id_agen'] ?? 0),
        'id_properti' => (int) ($_POST['id'] ?? 0),
    ]);
    $spekE = $_POST['spek'] ?? [];
}
// Pilihan agen untuk dropdown (sesuai agen yang sedang dipilih).
$agenOpsi = daftar_agen($pdo, (int) $e['id_agen']);

// Daftar seluruh properti + nama dan status akun agen untuk tabel di bawah form.
$l = $pdo->query(
    'SELECT p.*, u.nama AS nama_agen, u.status_akun AS status_agen
    FROM properti p JOIN users u ON u.id_user = p.id_agen
    ORDER BY p.created_at DESC'
);

// Judul halaman.
$title = 'Kelola Properti';
require '../includes/header.php';
?>
<p><a href="index.php">&larr; Dashboard</a></p>
<h2>Kelola Properti</h2>
<?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>

<?php /* FORM PROPERTI. enctype multipart/form-data wajib agar upload foto bisa terkirim. */ ?>
<form class="box f" method="post" enctype="multipart/form-data" id="formProperti">
    <?= csrf() ?>
    <input type="hidden" name="a" value="simpan">
    <input type="hidden" name="id" value="<?= (int) $e['id_properti'] ?>">
    <h3 style="margin:0"><?= $e['id_properti'] ? 'Edit' : 'Tambah' ?> Properti</h3>

    <input name="judul" placeholder="Judul" value="<?= e($e['judul']) ?>" required>

    <div class="row">
        <div><label>Tipe properti</label>
            <?php /* Pilihan tipe; perubahan memicu fungsi terapkan() (JavaScript) menampilkan isian yang sesuai. */ ?>
            <select name="tipe" id="tipe">
                <?php foreach (array_keys(TIPE_PROPERTI) as $t): ?>
                    <option <?= $e['tipe'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div><label>Harga (Rp)</label><input type="number" name="harga" min="1" value="<?= e($e['harga']) ?>" required></div>
        <div><label>Lokasi</label><input name="lokasi" value="<?= e($e['lokasi']) ?>" required></div>
    </div>

    <div class="row">
        <div><label>Agen penanggung jawab</label>
            <?php /* Dropdown agen penanggung jawab (wajib). */ ?>
            <select name="id_agen" required>
                <option value="">- Pilih Agen -</option>
                <?php foreach ($agenOpsi as $g): ?>
                    <option value="<?= (int) $g['id_user'] ?>" <?= (int) $e['id_agen'] === (int) $g['id_user'] ? 'selected' : '' ?>>
                        <?= e($g['nama']) ?><?= $g['status'] !== 'Aktif' ? ' (nonaktif)' : '' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div><label>Status</label>
            <select name="status">
                <?php foreach ($STATUS as $t): ?>
                    <option <?= $e['status'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div><label>Sertifikat</label>
            <select name="sertifikat">
                <option value="">-</option>
                <?php foreach (SERTIFIKAT as $t): ?>
                    <option <?= $e['sertifikat'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="row">
        <?php /* Isian luas tanah/bangunan: bisa disembunyikan JavaScript sesuai tipe (mis. tanah tanpa luas bangunan). */ ?>
        <div id="boxLt"><label>Luas tanah (m²)</label><input type="number" min="0" name="lt" value="<?= e($e['luas_tanah']) ?>"></div>
        <div id="boxLb"><label id="lblLb">Luas bangunan (m²)</label><input type="number" min="0" name="lb" value="<?= e($e['luas_bangunan']) ?>"></div>
    </div>

    <?php /* ISIAN ATRIBUT KHUSUS: satu blok per tipe, dibuat otomatis dari TIPE_PROPERTI. Hanya blok tipe terpilih yang ditampilkan dan dikirim (hidden + disabled). */ ?>
    <?php foreach (TIPE_PROPERTI as $tp => $cfg): ?>
        <div class="spek row" data-tipe="<?= e($tp) ?>" hidden>
            <?php foreach ($cfg['spek'] as $k => [$label, $jenis, $satuan, $opsi]): $val = (string) ($spekE[$k] ?? ''); ?>
                <div><label><?= e($label) ?><?= $satuan ? ' (' . e($satuan) . ')' : '' ?></label>
                    <?php if ($jenis === 'select'): ?>
                        <select name="spek[<?= e($k) ?>]">
                            <option value="">-</option>
                            <?php foreach ($opsi as $o): ?><option <?= $val === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="<?= $jenis === 'number' ? 'number' : 'text' ?>" <?= $jenis === 'number' ? 'min="0"' : 'maxlength="100"' ?> name="spek[<?= e($k) ?>]" value="<?= e($val) ?>">
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php /* Deskripsi properti. */ ?>
    <textarea name="deskripsi" rows="12" placeholder="Deskripsi"><?= e($e['deskripsi']) ?></textarea>
    <div>
        <label>Foto (JPG/PNG/WEBP, maks 2 MB per file)</label>
        <?php /* Input foto banyak file; script.js menampilkan pratinjau gambar. */ ?>
        <input type="file" name="foto[]" multiple accept="image/*">
    </div>
    <button>Simpan</button>
</form>

<script>
    // Tampilkan hanya isian yang relevan untuk tipe terpilih. Isian yang disembunyikan di-disable
    // supaya tidak ikut terkirim (kunci yang sama, mis. kamar_tidur, ada di beberapa tipe).
    // Konfigurasi dari PHP dikirim ke JavaScript (JSON): tipe mana yang memakai luas tanah (lt) dan luas bangunan (lb).
    const CFG = <?= json_encode(array_map(fn($c) => ['lt' => $c['luas_tanah'], 'lb' => $c['luas_bangunan']], TIPE_PROPERTI)) ?>;
    // Elemen dropdown tipe.
    const tipe = document.getElementById('tipe');

    // terapkan(): menampilkan blok atribut sesuai tipe, dan menampilkan/menyembunyikan luas tanah & bangunan.
    function terapkan() {
        const t = tipe.value,
            c = CFG[t];
        // Untuk tiap blok atribut: tampil bila cocok dengan tipe terpilih, dan input pada blok tersembunyi di-disable supaya tidak ikut terkirim.
        document.querySelectorAll('.spek').forEach(el => {
            const aktif = el.dataset.tipe === t;
            el.hidden = !aktif;
            el.querySelectorAll('input,select').forEach(i => i.disabled = !aktif);
        });
        // Tampilkan/sembunyikan kotak luas tanah & luas bangunan sesuai konfigurasi tipe (pasangan [id elemen, dipakai atau tidak]).
        [
            ['boxLt', c.lt],
            ['boxLb', c.lb]
        ].forEach(([id, on]) => {
            const b = document.getElementById(id);
            b.hidden = !on;
            b.querySelector('input').disabled = !on;
        });
        // Label luas bangunan menjadi 'Luas unit' khusus Apartemen.
        document.getElementById('lblLb').textContent = t === 'Apartemen' ? 'Luas unit (m²)' : 'Luas bangunan (m²)';
    }
    // Jalankan terapkan() setiap kali tipe diganti, dan sekali saat halaman dimuat.
    tipe.addEventListener('change', terapkan);
    terapkan();
</script>

<?php /* TABEL DAFTAR PROPERTI dengan tombol Edit dan Hapus. */ ?>
<table>
    <tr>
        <th>Judul</th>
        <th>Tipe</th>
        <th>Harga</th>
        <th>Agen</th>
        <th>Status</th>
        <th></th>
    </tr>
    <?php /* Satu baris per properti. Agen nonaktif diberi penanda 'nonaktif'. */ ?>
    <?php foreach ($l as $r): ?>
        <tr>
            <td><?= e($r['judul']) ?></td>
            <td><?= e($r['tipe']) ?></td>
            <td><?= rp($r['harga']) ?></td>
            <td><?= e($r['nama_agen']) ?><?= $r['status_agen'] !== 'Aktif' ? ' <span class="tag Terjual">nonaktif</span>' : '' ?></td>
            <td><span class="tag <?= e(strtok($r['status'], ' ')) ?>"><?= e($r['status']) ?></span></td>
            <td>
                <?php /* Tombol Edit: memuat properti ke form di atas (?edit=id). */ ?>
                <a class="btn sec" href="?edit=<?= (int) $r['id_properti'] ?>">Edit</a>
                <?php /* Tombol Hapus: form kecil dengan konfirmasi sebelum mengirim aksi 'hapus'. */ ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus properti ini?')">
                    <?= csrf() ?>
                    <input type="hidden" name="a" value="hapus">
                    <input type="hidden" name="id" value="<?= (int) $r['id_properti'] ?>">
                    <button class="del">Hapus</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
<?php require '../includes/footer.php'; ?>