<?php
// =====================================================================
// includes/header.php - BAGIAN ATAS HALAMAN (dipakai semua halaman)
// Berisi: <head>, link CSS, dan bilah navigasi (menu berubah sesuai role).
// Pemakaian di halaman: $title = 'Judul'; require 'includes/header.php';
// Pasangannya: includes/footer.php (menutup <main>, footer, dan memuat JS).
// =====================================================================
require_once __DIR__ . '/../config.php';
// Ambil data user yang sedang login supaya menu bisa disesuaikan (null = pengunjung).
$u = user();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <?php /* Agar tampilan responsif di HP (lebar layar mengikuti perangkat). */ ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php /* Judul tab browser: memakai variabel $title dari halaman yang memanggil. */ ?>
    <title><?= e($title ?? 'Sistem Informasi Penjualan Properti') ?> | SIPRO</title>
    <?php /* Memuat file CSS utama proyek. */ ?>
    <link rel="stylesheet" href="<?= BASE ?>/assets/style.css">
</head>

<body>
    <?php /* BILAH NAVIGASI (menempel di atas karena CSS position: sticky). */ ?>
    <header class="nav">
        <div class="wrap navinner">
            <a class="logo" href="<?= BASE ?>/">
                <img src="<?= BASE ?>/assets/sipro.png" alt="Logo SIPRO">
                <span>SIPRO</span>
            </a>
            <nav>
                <a href="<?= BASE ?>/">Katalog Properti</a>
                <?php /* Jika sudah login: tampilkan menu sesuai role. Jika belum: tombol Masuk & Daftar (lihat bagian else di bawah). */ ?>
                <?php if ($u): ?>
                    <?php /* MENU ADMIN: dashboard, kelola properti, kelola akun agen. */ ?>
                    <?php if ($u['role'] === 'admin'): ?>
                        <a href="<?= BASE ?>/admin/">Dashboard</a>
                        <a href="<?= BASE ?>/admin/properti.php">Properti</a>
                        <a href="<?= BASE ?>/admin/akun.php">Kelola Agen</a>
                        <?php /* MENU AGEN: dashboard agen dan daftar pengajuan pembeli. */ ?>
                    <?php elseif ($u['role'] === 'agen'): ?>
                        <a href="<?= BASE ?>/agen/">Dashboard Agen</a>
                        <a href="<?= BASE ?>/agen/permintaan.php">Pengajuan Pembeli</a>
                        <?php /* MENU PEMBELI: hanya halaman pengajuan miliknya. */ ?>
                    <?php else: ?>
                        <a href="<?= BASE ?>/akun.php">Pengajuan Saya</a>
                    <?php endif; ?>
                    <?php /* Menampilkan nama dan role user yang sedang login. */ ?>
                    <span class="user-pill"><?= e($u['nama']) ?> (<?= e(ucfirst($u['role'])) ?>)</span>
                    <?php /* Tautan keluar (logout.php menghapus session). */ ?>
                    <a class="btn-logout" href="<?= BASE ?>/logout.php">Keluar</a>
                <?php else: ?>
                    <a href="<?= BASE ?>/login.php">Masuk</a>
                    <a class="btn" href="<?= BASE ?>/register.php">Daftar</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <?php /* Pembuka area isi halaman. Ditutup </main> di includes/footer.php. */ ?>
    <main class="wrap">