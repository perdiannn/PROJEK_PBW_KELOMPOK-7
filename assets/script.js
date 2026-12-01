/**
 * SIPRO - Sistem Informasi Penjualan Properti
 * Interaktivitas JavaScript (UX, Currency Formatter, Photo Preview, Auto-scroll)
 */

// Semua kode di bawah dijalankan setelah seluruh HTML selesai dimuat (event DOMContentLoaded),
// sehingga elemen yang dicari (querySelector) sudah ada. File ini dimuat di includes/footer.php.
document.addEventListener('DOMContentLoaded', function () {
    // 1. Enter to send pesan pada chat WhatsApp & Auto-resize textarea sejajar
    // Kotak ketik chat (hanya ada di halaman percakapan.php). Bila tidak ada, bagian ini dilewati.
    const chatTextarea = document.querySelector('.chat-input-bar textarea');
    if (chatTextarea) {
        // Tombol Enter = kirim pesan; Shift+Enter = baris baru (seperti WhatsApp).
        chatTextarea.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                // Cegah Enter menambah baris baru di textarea.
                e.preventDefault();
                if (this.value.trim() !== '') {
                    // Kirim form chat hanya bila isi pesan tidak kosong.
                    this.form.submit();
                }
            }
        });
        // Tinggi textarea menyesuaikan isi (otomatis membesar sampai maksimal 120px).
        chatTextarea.addEventListener('input', function () {
            // Reset ke tinggi awal dulu agar scrollHeight dihitung ulang dengan benar.
            this.style.height = '44px';
            // Tinggi baru = tinggi isi, dibatasi maksimal 120px.
            const newHeight = Math.min(this.scrollHeight, 120);
            if (newHeight > 44) {
                this.style.height = newHeight + 'px';
                this.style.borderRadius = '14px';
            } else {
                this.style.borderRadius = '22px';
            }
        });
    }

    // 2. Format Rupiah Live Preview pada input harga
    // formatRupiahString(): mengubah angka mentah menjadi teks Rupiah.
    // Contoh: '750000000' -> 'Rp 750.000.000'. Hanya untuk pratinjau tampilan, nilai yang dikirim ke server tetap angka biasa.
    function formatRupiahString(val) {
        // Buang semua karakter selain angka dan koma.
        let number_string = val.replace(/[^,\d]/g, '').toString();
        // Pisahkan bagian bulat dan desimal (sebelum/sesudah koma).
        let split = number_string.split(',');
        // Sisa digit di depan yang tidak membentuk kelompok 3 (agar titik ribuan jatuh di tempat yang benar).
        let sisa = split[0].length % 3;
        // Mulai dari digit sisa di depan.
        let rupiah = split[0].substr(0, sisa);
        // Ambil sisanya per kelompok 3 digit.
        let ribuan = split[0].substr(sisa).match(/\d{3}/gi);

        // Gabungkan kelompok ribuan dengan pemisah titik.
        if (ribuan) {
            let separator = sisa ? '.' : '';
            rupiah += separator + ribuan.join('.');
        }
        // Tambahkan bagian desimal bila ada.
        rupiah = split[1] !== undefined ? rupiah + ',' + split[1] : rupiah;
        // Beri awalan 'Rp' (atau kosong bila tidak ada angka).
        return rupiah ? 'Rp ' + rupiah : '';
    }

    // Pilih semua kolom harga di seluruh halaman: input harga/harga_usulan, filter min/max, dan class 'format-rupiah'.
    const priceInputs = document.querySelectorAll(
        'input[type="number"][name*="harga"], input[name="harga_usulan"], input[name="harga"], input[name="min"], input[name="max"], .format-rupiah'
    );

    // Untuk tiap kolom harga, buat lencana kecil (badge) di bawahnya yang menampilkan format Rupiah secara langsung.
    priceInputs.forEach(input => {
        // Membuat elemen badge baru (awalnya disembunyikan).
        const badge = document.createElement('div');
        badge.className = 'rupiah-live-badge';
        badge.style.display = 'none';
        input.parentNode.appendChild(badge);

        // Menampilkan badge bila nilai valid (angka > 0), menyembunyikannya bila tidak.
        function updatePreview() {
            const val = input.value.trim();
            if (val && !isNaN(val) && Number(val) > 0) {
                badge.textContent = 'Format: ' + formatRupiahString(val);
                badge.style.display = 'inline-block';
            } else {
                badge.style.display = 'none';
            }
        }

        // Perbarui badge saat mengetik atau saat kolom mendapat fokus; juga langsung bila sudah ada nilai awal.
        input.addEventListener('input', updatePreview);
        input.addEventListener('focus', updatePreview);
        if (input.value) updatePreview();
    });

    // 3. Image Upload Preview di Form Properti Admin
    // Input upload foto (hanya ada di admin/properti.php).
    const fotoInput = document.querySelector('input[type="file"][name="foto[]"]');
    if (fotoInput) {
        // Wadah pratinjau gambar; dibuat otomatis bila belum ada di HTML.
        let previewWrap = document.getElementById('foto-preview');
        if (!previewWrap) {
            previewWrap = document.createElement('div');
            previewWrap.id = 'foto-preview';
            previewWrap.className = 'foto-preview-grid';
            fotoInput.parentNode.appendChild(previewWrap);
        }

        // Saat admin memilih file: tampilkan pratinjau setiap gambar sebelum diunggah.
        fotoInput.addEventListener('change', function () {
            previewWrap.innerHTML = '';
            if (!this.files || !this.files.length) return;

            Array.from(this.files).forEach(file => {
                // Lewati file yang bukan gambar.
                if (!file.type.startsWith('image/')) return;
                // FileReader membaca file di browser (tanpa upload ke server) menjadi data URL untuk <img>.
                const reader = new FileReader();
                // Setelah file terbaca, buat elemen gambar pratinjau (judul = nama file + ukuran KB).
                reader.onload = function (e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.className = 'foto-preview-item';
                    img.title = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
                    previewWrap.appendChild(img);
                };
                // Mulai membaca file.
                reader.readAsDataURL(file);
            });
        });
    }

    // 4. Flash Message Auto-Dismiss & Tombol Tutup
    // Setiap kotak pesan (flash message): tambah tombol tutup (x) dan hilang otomatis setelah 6 detik.
    document.querySelectorAll('.msg').forEach(msg => {
        // Tombol tutup manual.
        const closeBtn = document.createElement('span');
        closeBtn.innerHTML = '&times;';
        closeBtn.className = 'msg-close';
        closeBtn.title = 'Tutup pesan';
        closeBtn.onclick = function () {
            msg.style.display = 'none';
        };
        // Letakkan tombol tutup di bagian awal kotak pesan.
        msg.prepend(closeBtn);

        // Setelah 6000 ms: pudar perlahan (opacity ke 0), lalu disembunyikan setelah 600 ms.
        setTimeout(() => {
            msg.style.transition = 'opacity 0.6s ease';
            msg.style.opacity = '0';
            setTimeout(() => { msg.style.display = 'none'; }, 600);
        }, 6000);
    });

    // Inisialisasi toggle jenis usulan jika elemen ada di halaman
    // Jika ada dropdown jenis usulan (halaman percakapan), sesuaikan isian yang tampil sejak halaman dibuka.
    if (document.getElementById('jenis')) {
        toggleProposal();
    }
});

// 5. Global Toggle Jenis Usulan (Jadwal vs Harga)
// toggleProposal(): menampilkan isian sesuai jenis usulan yang dipilih.
// Dibuat global (window.) supaya bisa dipanggil lewat atribut onchange pada dropdown di HTML.
window.toggleProposal = function () {
    const sel = document.getElementById('jenis');
    if (!sel) return;
    const v = sel.value;
    // datefield = isian tanggal survei, pricefield = isian harga.
    const dateField = document.getElementById('datefield');
    const priceField = document.getElementById('pricefield');

    // Tampilkan isian tanggal hanya untuk jenis 'Jadwal'; atribut required hanya aktif pada isian yang tampil.
    if (dateField) {
        dateField.hidden = (v !== 'Jadwal');
        const input = dateField.querySelector('input');
        if (input) input.required = (v === 'Jadwal');
    }
    // Tampilkan isian harga hanya untuk jenis 'Harga'.
    if (priceField) {
        priceField.hidden = (v !== 'Harga');
        const input = priceField.querySelector('input');
        if (input) input.required = (v === 'Harga');
    }
};
