<?php // Jalankan SEKALI lalu HAPUS file ini.
// Memuat koneksi database ($pdo) dari config.php.
require 'config.php';
// Membuat akun admin awal. INSERT IGNORE = diabaikan bila email sudah ada (tidak error).
// Password disimpan dalam bentuk hash (password_hash), bukan teks asli.
$pdo->prepare('INSERT IGNORE INTO users(nama,email,password,role) VALUES(?,?,?,?)')->execute(['Administrator', 'admin@sipro.com', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);
// Menampilkan informasi login. PENTING: hapus file setup.php setelah dijalankan karena berisi password default.
echo 'Admin dibuat: admin@sipro.com / admin123. Hapus setup.php sekarang.';
