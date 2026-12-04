<?php require 'config.php';
// register.php - pendaftaran akun PEMBELI.
// Alur: form (POST) -> validasi -> simpan ke tabel users dengan role 'pembeli' -> redirect ke login.
// Akun agen tidak bisa mendaftar sendiri; dibuat oleh admin di halaman Kelola Agen.
// Variabel penampung pesan error untuk ditampilkan di form.
$err = '';
// Blok ini berjalan hanya saat form disubmit (metode POST).
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $telepon = trim($_POST['telepon']);
    if (!preg_match('/^[0-9+\-\s]{10,20}$/', $telepon)) {
        $err = 'Nomor telepon tidak valid.';
    }
    // Validasi: password minimal 6 karakter.
    if (strlen($_POST['password']) < 6) $err = 'Password minimal 6 karakter.';
    // Simpan ke database. password_hash() mengenkripsi password (tidak disimpan sebagai teks asli); role selalu 'pembeli'.
    else try {
        $pdo->prepare('INSERT INTO users(nama,email,telepon,password,role) VALUES(?,?,?,?,"pembeli")')->execute([trim($_POST['nama']), trim($_POST['email']), $telepon, password_hash($_POST['password'], PASSWORD_DEFAULT)]);
        // Simpan pesan sukses ke session, tampil di halaman login setelah redirect.
        flash('Pendaftaran berhasil! Silakan masuk dengan akun Anda.');
        header('Location: login.php');
        exit;
        // Gagal insert biasanya karena email sudah terdaftar (kolom email UNIQUE).
    } catch (PDOException $x) {
        $err = 'Email sudah terdaftar.';
    }
}
// Judul halaman untuk header.php, lalu muat bagian atas halaman.
$title = 'Daftar';
require 'includes/header.php'; ?>
<?php /* FORM PENDAFTARAN: kotak di tengah halaman. */ ?>
<div class="box" style="max-width:380px;margin:30px auto">
    <h2 style="margin-top:0">Daftar Pembeli</h2><?php if ($err): ?>
        <div class="msg err"><?= e($err) ?></div><?php endif; ?>
    <?php /* Form POST ke halaman ini sendiri. csrf() menyisipkan token keamanan. Isian: nama, email, password. */ ?>
    <form class="f" method="post"><?= csrf() ?>
    <input name="nama" placeholder="Nama lengkap" required>
    <input type="email" name="email" placeholder="Email" required>
    <input type="tel" name="telepon" placeholder="Nomor telepon" required>
    <input type="password" name="password" placeholder="Password" required>
    <button>Daftar</button>
    <p class="mut">Sudah memiliki akun? <a href="login.php">Masuk</a></p>
</form>
</div>
<?php require 'includes/footer.php';
