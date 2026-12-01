<?php
// logout.php - mengakhiri sesi login pengguna lalu kembali ke beranda.
require_once 'config.php';
// Kosongkan semua data session (id, nama, role, token).
$_SESSION = [];
// Hapus juga cookie session di browser dengan mengatur masa berlakunya ke masa lalu.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
// Hancurkan session di server.
session_destroy();
// Redirect ke beranda, lalu exit agar script berhenti.
header('Location: ' . BASE . '/');
exit;
