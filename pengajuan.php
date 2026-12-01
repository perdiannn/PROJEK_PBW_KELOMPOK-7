<?php
// (Komentar bawaan) File ini hanya meneruskan ke percakapan.php supaya tautan lama pengajuan.php?id=... tetap berfungsi.
// Jembatan agar tautan pengajuan.php langsung membuka ruang percakapan & negosiasi
// Memuat dan menjalankan percakapan.php (parameter ?id= tetap terbaca karena berada pada request yang sama).
require_once __DIR__ . '/percakapan.php';
