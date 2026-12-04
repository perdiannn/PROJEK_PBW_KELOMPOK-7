<?php require 'config.php';
// login.php - halaman masuk untuk semua role (admin, agen, pembeli).
// Alur: cek email -> cocokkan password (hash) -> simpan data ke $_SESSION['u'] -> arahkan sesuai role.
// Penampung pesan error login.
$err = '';
// Proses hanya saat form login dikirim.
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Cari user berdasarkan email memakai prepared statement (tanda ? diisi lewat execute) agar aman dari SQL Injection.
    $s = $pdo->prepare('SELECT * FROM users WHERE email=?');
    $s->execute([$_POST['email']]);
    $x = $s->fetch();
    // Kasus khusus: password benar tetapi akun AGEN berstatus Nonaktif -> login ditolak dengan pesan khusus.
    if ($x && password_verify($_POST['password'], $x['password']) && $x['role'] == 'agen' && $x['status_akun'] !== 'Aktif') {
        $err = 'Akun agen Anda dinonaktifkan. Hubungi admin.';
        // Login sukses: password_verify() membandingkan password input dengan hash di database.
    } elseif ($x && password_verify($_POST['password'], $x['password'])) {
        // Ganti ID session setelah login (mencegah session fixation).
        session_regenerate_id(true);
        // Simpan identitas user di session: dipakai user() dan need() di halaman lain.
        $_SESSION['u'] = ['id' => $x['id_user'], 'nama' => $x['nama'], 'role' => $x['role']];
        // Tujuan default pembeli = beranda. Admin dan agen diarahkan ke dashboard masing-masing di bawah.
        $dest = BASE . '/';
        if ($x['role'] === 'admin') $dest = BASE . '/admin/';
        elseif ($x['role'] === 'agen') $dest = BASE . '/agen/';
        header('Location: ' . $dest);
        exit;
    }
    
    // Jika sampai sini berarti login gagal. Pesan dibuat umum agar tidak membocorkan apakah email terdaftar.
    if (!$err) $err = 'Email atau password salah.';
}

// Judul halaman, lalu muat header.
$title = 'Masuk';
require 'includes/header.php'; ?>
<div class="box" style="max-width:380px;margin:30px auto">
    <h2 style="margin-top:0">Masuk</h2>
    <?php /* Menampilkan pesan sukses dari pendaftaran (flash message), bila ada. */ ?>
    <?php tampil_flash(); ?>
    <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
    <?php /* FORM LOGIN: email & password, dilindungi token csrf(). */ ?>
    <form class="f" method="post"><?= csrf() ?><input type="email" name="email" placeholder="Email" required><input type="password" name="password" placeholder="Password" required><button>Masuk</button></form>
    <p class="mut">Belum punya akun? <a href="register.php">Daftar Sekarang</a></p>
</div>
<?php require 'includes/footer.php';
