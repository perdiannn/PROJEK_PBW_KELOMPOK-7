<?php /* Penutup area isi halaman (pasangan <main> di header.php). */ ?>
</main>
<?php /* FOOTER: tahun diambil otomatis dari date('Y'). Tetap di bawah layar berkat CSS flexbox pada body. */ ?>
<footer>
    <div class="wrap">&copy; <?= date('Y') ?> SIPRO - Sistem Informasi Penjualan Properti</div>
</footer>
<?php /* Memuat JavaScript global (format rupiah, preview foto, chat, dll). Diletakkan di akhir agar DOM sudah siap. */ ?>
<script src="<?= BASE ?>/assets/script.js"></script>
</body>

</html>