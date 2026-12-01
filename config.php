<?php
// =====================================================================
// config.php - FILE INTI YANG DIPANGGIL OLEH SEMUA HALAMAN
// Isinya: (1) memulai session, (2) koneksi database (PDO), (3) menentukan
// BASE URL proyek, (4) fungsi bantu (helper) yang dipakai di banyak halaman,
// (5) pengamanan CSRF untuk semua form POST.
// Cara pakai di halaman lain:  require 'config.php';
// =====================================================================
// SESSION: tempat PHP menyimpan data login pengguna antar halaman.
// Dicek dulu supaya session_start() tidak dipanggil dua kali (menimbulkan notice).
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Atur zona waktu PHP ke WIB agar fungsi date()/strtotime() sesuai jam lokal.
date_default_timezone_set('Asia/Jakarta');

// Konfigurasi Database (Laragon 6 Default)
// Variabel pengaturan koneksi MySQL. Ubah di sini bila nama database/user/password berbeda.
// $DB_NAME harus sama dengan nama database hasil import file .sql.
$DB_HOST = 'localhost';
$DB_NAME = 'sipro';
$DB_USER = 'root';
$DB_PASS = '';

try {
    // Membuat koneksi ke MySQL memakai PDO. Objek $pdo dipakai semua halaman untuk query.
    // DSN berisi: host, nama database, dan charset utf8mb4 (mendukung semua karakter).
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            // Jika query error, PHP melempar exception (mudah ditangkap dengan try/catch).
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Hasil query berupa array asosiatif, mis. $row['judul'] (bukan indeks angka).
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Memakai prepared statement asli dari MySQL agar lebih aman dari SQL Injection.
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    // Jika koneksi gagal (MySQL belum nyala / database belum diimpor), hentikan program dan tampilkan pesan.
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage() . "<br>Pastikan MySQL di Laragon sudah dinyalakan dan database 'sipro' sudah diimpor.");
}

// Deteksi Otomatis Base URL Proyek (Bekerja di http://localhost/sistem_penjualan_properti)
// BASE = alamat folder proyek pada URL (mis. /sistem_penjualan_properti).
// Dipakai untuk membuat link yang benar, mis. BASE . '/login.php'
// Dideteksi otomatis dengan membandingkan DOCUMENT_ROOT dan lokasi folder ini.
if (!defined('BASE')) {
    // Folder root web server (mis. C:/laragon/www), slash Windows diubah ke '/'.
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : '';
    // Lokasi folder proyek ini di komputer (folder tempat config.php berada).
    $appDir = str_replace('\\', '/', realpath(__DIR__));
    // Jika proyek berada di dalam document root, BASE = sisa path setelah document root.
    if ($docRoot !== '' && strpos($appDir, $docRoot) === 0) {
        $sub = trim(substr($appDir, strlen($docRoot)), '/');
        // Jika proyek ada di root (tanpa subfolder) BASE dikosongkan.
        define('BASE', $sub === '' ? '' : '/' . $sub);
    } else {
        // Cadangan: bila deteksi otomatis gagal, pakai nama folder default.
        define('BASE', '/sistem_penjualan_properti');
    }
}

// HELPER e(): mengamankan teks sebelum ditampilkan di HTML (anti XSS).
// Mengubah karakter berbahaya seperti < > \" ' menjadi entitas HTML. Selalu dipakai saat menampilkan data dari database/user.
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// HELPER rp(): memformat angka menjadi Rupiah. Contoh: 750000000 -> "Rp 750.000.000".
function rp($n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

// HELPER tgl(): memformat tanggal dari database menjadi d/m/Y H:i (mis. 25/11/2026 14:00).
// $showTime=false -> hanya tanggal. Mengembalikan '-' bila tanggal kosong.
function tgl($s, $showTime = true): string
{
    if (!$s) return '-';
    $format = $showTime ? 'd/m/Y H:i' : 'd/m/Y';
    return date($format, strtotime($s));
}

// HELPER user(): mengembalikan data user yang sedang login (id, nama, role) dari session, atau null bila belum login.
function user(): ?array
{
    return $_SESSION['u'] ?? null;
}

// HELPER need(): PENJAGA HALAMAN (otorisasi). Dipanggil di awal halaman terbatas.
// Contoh: need(['admin']) -> hanya admin yang boleh. Selain itu dialihkan ke halaman login.
function need(array $roles): void
{
    global $pdo;
    $u = user();
    // Belum login, atau role tidak termasuk daftar yang diizinkan -> kembali ke login.
    if (!$u || !in_array($u['role'], $roles, true)) {
        header('Location: ' . BASE . '/login.php');
        exit;
    }

    // Jika akun agen dinonaktifkan oleh admin, segera keluarkan dari sesi
    if ($u['role'] === 'agen') {
        // Cek status akun agen di database pada setiap request, sehingga penonaktifan oleh admin langsung berlaku.
        $st = $pdo->prepare('SELECT status_akun FROM users WHERE id_user = ?');
        $st->execute([$u['id']]);
        if ($st->fetchColumn() !== 'Aktif') {
            unset($_SESSION['u']);
            header('Location: ' . BASE . '/login.php?err=nonaktif');
            exit;
        }
    }
}

// HELPER flash(): pesan sekali-tampil (flash message) antar halaman.
// flash('teks')       -> menyimpan pesan ke session (biasanya sebelum redirect).
// flash('teks', true) -> pesan error.
// flash()             -> mengambil pesan lalu menghapusnya agar tidak tampil lagi.
function flash(?string $m = null, bool $err = false): ?array
{
    if ($m !== null) {
        $_SESSION['flash'] = [$m, $err];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// HELPER tampil_flash(): mencetak kotak pesan (hijau = sukses, merah = error) bila ada flash message.
function tampil_flash(): void
{
    if ($f = flash()) {
        $cls = $f[1] ? 'msg err' : 'msg ok';
        echo '<div class="' . $cls . '">' . e($f[0]) . '</div>';
    }
}

// HELPER csrf(): membuat input hidden berisi token rahasia untuk SETIAP form POST.
// Tujuannya mencegah serangan CSRF (form palsu dari situs lain). Pasang di dalam tag form dengan memanggil csrf() (lihat contoh di login.php)
function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    // Set token session cadangan untuk kompatibilitas
    $_SESSION['t'] = $_SESSION['csrf'];
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="t" value="' . e($_SESSION['csrf']) . '">';
}

// HELPER verify_csrf(): memeriksa token pada setiap request POST. Jika tidak cocok, proses dihentikan (HTTP 400).
function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? $_POST['t'] ?? '';
        $sessionToken = $_SESSION['csrf'] ?? $_SESSION['t'] ?? '';
        if (!$sessionToken || !hash_equals($sessionToken, $token)) {
            http_response_code(400);
            exit('Token keamanan tidak valid. Silakan muat ulang halaman.');
        }
    }
}

// HELPER go(): redirect ke URL lain lalu hentikan script (exit agar kode di bawahnya tidak berjalan).
function go(string $url): void
{
    header('Location: ' . $url);
    exit;
}

// Verifikasi CSRF dijalankan otomatis setiap config.php dimuat, jadi semua form POST terlindungi.
verify_csrf();
// Memuat definisi tipe properti (Rumah/Ruko/Tanah/Apartemen) agar tersedia di semua halaman.
require_once __DIR__ . '/includes/properti_tipe.php';
