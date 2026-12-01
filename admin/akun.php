<?php require '../config.php';
// admin/akun.php - KELOLA AKUN AGEN (khusus admin).
// Fitur: tambah agen baru, aktifkan/nonaktifkan agen, dan hapus akun agen.
// Agen disimpan di tabel users dengan role 'agen' (telepon & status_akun ada di tabel yang sama).
// Hanya admin.
need(['admin']);
// Penampung pesan hasil proses (sukses/gagal).
$msg = '';
// Proses form. Aksi dibaca dari input hidden 'a': tambah | status | hapus.
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $a = $_POST['a'] ?? '';
    // AKSI TAMBAH: membuat akun agen baru.
    if ($a == 'tambah') {
        // Nomor telepon/WhatsApp agen.
        $tel = trim($_POST['telepon'] ?? '');
        // Validasi password minimal 6 karakter.
        if (strlen($_POST['password']) < 6) $msg = 'Password minimal 6 karakter.';
        // Validasi telepon dengan regex: hanya angka, +, -, dan spasi (8-20 karakter).
        elseif (!preg_match('/^[0-9+\-\s]{8,20}$/', $tel)) $msg = 'Nomor telepon tidak valid.';
        else {
            try {
                // Simpan akun dengan role 'agen'. Password di-hash (password_hash), tidak disimpan sebagai teks asli.
                $pdo->prepare('INSERT INTO users(nama,email,password,role,telepon) VALUES(?,?,?,"agen",?)')->execute([trim($_POST['nama']), trim($_POST['email']), password_hash($_POST['password'], PASSWORD_DEFAULT), $tel]);
                $msg = 'Akun agen dibuat.';
            } catch (PDOException $x) {
                // Gagal insert karena email sudah dipakai (kolom email UNIQUE).
                $msg = 'Email sudah terdaftar.';
            }
        }
    }
    // AKSI STATUS: mengaktifkan / menonaktifkan agen.
    if ($a == 'status') {
        // Nonaktifkan / aktifkan agen. Agen nonaktif tidak bisa login dan tidak bisa ditugaskan ke properti.
        // Status tujuan. Selain 'Aktif' dianggap 'Nonaktif'.
        $to = ($_POST['ke'] ?? '') === 'Aktif' ? 'Aktif' : 'Nonaktif';
        // Ubah status_akun. Klausa role="agen" memastikan hanya akun agen yang bisa diubah.
        $pdo->prepare('UPDATE users SET status_akun=? WHERE id_user=? AND role="agen"')->execute([$to, (int)$_POST['id']]);
        $msg = $to == 'Aktif' ? 'Agen diaktifkan.' : 'Agen dinonaktifkan. Pindahkan propertinya ke agen lain di Kelola Properti.';
    }
    // AKSI HAPUS: menghapus akun agen.
    if ($a == 'hapus') {
        try {
            // Hapus hanya bila role='agen'. Akan gagal bila agen masih terhubung ke properti/pengajuan (foreign key).
            $pdo->prepare('DELETE FROM users WHERE id_user=? AND role="agen"')->execute([(int)$_POST['id']]);
            $msg = 'Akun agen dihapus.';
        } catch (PDOException $x) {
            // Pesan bila hapus ditolak database: sarankan menonaktifkan akun saja.
            $msg = 'Gagal: agen masih punya properti, pengajuan, atau riwayat percakapan. Gunakan Nonaktifkan.';
        }
    }
}
// Daftar admin & agen, plus jumlah properti yang dipegang masing-masing (subquery n).
$l = $pdo->query('SELECT u.*,
    (SELECT COUNT(*) FROM properti p WHERE p.id_agen=u.id_user) n
    FROM users u WHERE u.role IN("admin","agen") ORDER BY u.role,u.nama');
// Judul halaman.
$title = 'Akun Agen';
require '../includes/header.php'; ?>
<p><a href="index.php">&larr; Dashboard</a></p>
<h2>Kelola Akun Agen</h2><?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>
<?php /* FORM TAMBAH AGEN: nama, email, telepon, password awal. */ ?>
<form class="box f" method="post"><?= csrf() ?><input type="hidden" name="a" value="tambah">
    <div class="row"><input name="nama" placeholder="Nama agen" required><input type="email" name="email" placeholder="Email" required><input name="telepon" placeholder="No. telepon / WhatsApp" required><input type="password" name="password" placeholder="Password awal" required><button>Tambah agen</button></div>
</form>
<?php /* TABEL AKUN: kolom nama, email, telepon, peran, status, jumlah properti, dan aksi. */ ?>
<table>
    <tr>
        <th>Nama</th>
        <th>Email</th>
        <th>Telepon</th>
        <th>Peran</th>
        <th>Status</th>
        <th>Properti</th>
        <th></th>
        <?php /* Satu baris per akun. Tombol aksi hanya muncul untuk akun ber-role agen. */ ?>
    </tr><?php foreach ($l as $x): ?><tr>
            <td><?= e($x['nama']) ?></td>
            <td><?= e($x['email']) ?></td>
            <td><?= e($x['telepon'] ?? '-') ?></td>
            <td><?= e($x['role']) ?></td>
            <td><?= $x['role'] == 'agen' ? '<span class="tag ' . ($x['status_akun'] == 'Aktif' ? 'Tersedia' : 'Terjual') . '">' . e($x['status_akun']) . '</span>' : '-' ?></td>
            <td><?= (int)$x['n'] ?></td>
            <td>
                <?php /* Dua form kecil: Nonaktifkan/Aktifkan (aksi 'status') dan Hapus (aksi 'hapus', ada konfirmasi). */ ?>
                <?php if ($x['role'] == 'agen'): ?>
                    <form method="post" style="display:inline"><?= csrf() ?><input type="hidden" name="a" value="status"><input type="hidden" name="id" value="<?= (int)$x['id_user'] ?>"><input type="hidden" name="ke" value="<?= $x['status_akun'] == 'Aktif' ? 'Nonaktif' : 'Aktif' ?>"><button class="sec"><?= $x['status_akun'] == 'Aktif' ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Hapus akun ini?')"><?= csrf() ?><input type="hidden" name="a" value="hapus"><input type="hidden" name="id" value="<?= (int)$x['id_user'] ?>"><button class="del">Hapus</button></form>
                <?php endif; ?>
            </td>
        </tr><?php endforeach; ?>
</table>
<?php require '../includes/footer.php';
