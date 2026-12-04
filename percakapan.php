<?php require 'config.php';
// percakapan.php - RUANG PERCAKAPAN + NEGOSIASI SATU PENGAJUAN (halaman inti fitur dua arah).
// Dipakai oleh PEMBELI dan AGEN (admin hanya melihat/memantau, mode baca).
// Fitur: (1) chat dua arah, (2) usulan jadwal survei & harga yang harus DISETUJUI pihak lawan,
// (3) agen mencatat transaksi setelah harga disepakati.
// Aksi form dibedakan lewat input hidden name='a': pesan | usul | respon | transaksi.
// Semua role yang login boleh membuka halaman ini, tetapi hak aksesnya diperiksa lebih lanjut di bawah.
need(['admin', 'agen', 'pembeli']);
$u = user();
// ID pengajuan (permintaan) dari URL ?id=...
$id = (int)($_GET['id'] ?? 0);
// Ambil pengajuan + nama pembeli, data properti (judul, harga, status, agen), dan nama agen dengan beberapa JOIN.
$q = $pdo->prepare('SELECT r.*,b.nama pembeli,b.id_user pembeli_id,p.judul,p.id_agen,p.harga,p.status status_properti,a.nama agen FROM permintaan r JOIN users b ON b.id_user=r.id_user JOIN properti p ON p.id_properti=r.id_properti JOIN users a ON a.id_user=p.id_agen WHERE r.id_permintaan=?');
$q->execute([$id]);
$r = $q->fetch();
// Pengajuan tidak ada -> hentikan.
if (!$r) exit('Pengajuan tidak ditemukan.');
// Penanda apakah yang membuka adalah pembeli (dipakai untuk link kembali dan pengecekan hak akses).
$isBuyer = $u['role'] === 'pembeli';
// HAK AKSES: admin boleh melihat semua; pembeli hanya pengajuan miliknya;
// agen hanya pengajuan untuk properti yang ia tangani.
$allowed = ($u['role'] === 'admin') || ($isBuyer ? (int)$r['pembeli_id'] === (int)$u['id'] : (int)$r['id_agen'] === (int)$u['id']);
// Tidak berhak -> HTTP 403 dan hentikan.
if (!$allowed) {
    http_response_code(403);
    exit('Anda tidak memiliki akses ke percakapan ini.');
}
// $err = pesan error untuk ditampilkan di halaman.
$err = '';
$msg = '';
// PEMROSES FORM: dijalankan saat ada form yang dikirim. Jenis aksi dibaca dari $_POST['a'].
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Nama aksi: 'pesan', 'usul', 'respon', atau 'transaksi'.
    $a = $_POST['a'] ?? '';
    // Semua proses dibungkus try/catch; exception ditangkap di bagian catch di bawah dan ditampilkan sebagai pesan error.
    try {
        // AKSI 'pesan': kirim chat. Pesan tidak boleh kosong.
        if ($a === 'pesan') {
            $body = trim($_POST['isi'] ?? '');
            if ($body === '') throw new Exception('Pesan tidak boleh kosong.');
            // Simpan pesan ke tabel pesan (pengirim = user yang login).
            $pdo->prepare('INSERT INTO pesan(id_permintaan,id_pengirim,isi) VALUES(?,?,?)')->execute([$id, $u['id'], $body]);
            // AKSI 'usul': mengajukan usulan jadwal survei atau harga.
        } elseif ($a === 'usul') {
            // Jenis usulan hanya boleh 'Jadwal' atau 'Harga'.
            $kind = $_POST['jenis'] ?? '';
            if (!in_array($kind, ['Jadwal', 'Harga'], true)) throw new Exception('Jenis usulan tidak valid.');
            // Aturan: hanya boleh ada SATU usulan 'Menunggu' per jenis. Harus ditanggapi dulu sebelum membuat yang baru.
            $pending = $pdo->prepare("SELECT COUNT(*) FROM usulan WHERE id_permintaan=? AND jenis=? AND status='Menunggu'");
            $pending->execute([$id, $kind]);
            if ($pending->fetchColumn() > 0) throw new Exception('Masih ada usulan ' . $kind . ' yang menunggu respons. Tanggapi usulan tersebut terlebih dahulu.');
            // Salah satu dari $date (untuk jadwal) atau $price (untuk harga) akan terisi, yang lain tetap null.
            $date = null;
            $price = null;
            // Validasi jadwal: input datetime-local berformat 2026-11-25T14:00 diubah ke format MySQL, dan harus di masa depan.
            if ($kind === 'Jadwal') {
                $date = str_replace('T', ' ', $_POST['tanggal_usulan'] ?? '');
                if (!$date || strtotime($date) <= time()) throw new Exception('Jadwal harus berada di masa mendatang.');
            } else {
                // Validasi harga: harus lebih dari nol.
                $price = (int)($_POST['harga_usulan'] ?? 0);
                if ($price <= 0) throw new Exception('Harga harus lebih dari nol.');
            }
            // Catatan opsional dari pengusul.
            $note = trim($_POST['catatan'] ?? '');
            // Simpan usulan (status otomatis 'Menunggu'). id_pengusul = user yang mengajukan.
            $pdo->prepare('INSERT INTO usulan(id_permintaan,jenis,id_pengusul,tanggal_usulan,harga_usulan,catatan) VALUES(?,?,?,?,?,?)')->execute([$id, $kind, $u['id'], $date, $price, $note]);
            // Status pengajuan ikut berubah menjadi 'Menunggu Persetujuan Jadwal' / 'Menunggu Persetujuan Harga'.
            $status = $kind === 'Jadwal' ? 'Menunggu Persetujuan Jadwal' : 'Menunggu Persetujuan Harga';
            $pdo->prepare('UPDATE permintaan SET status=? WHERE id_permintaan=?')->execute([$status, $id]);
            // AKSI 'respon': pihak LAWAN menyetujui atau menolak usulan. Inilah mekanisme SALING APPROVE.
        } elseif ($a === 'respon') {
            // ID usulan yang ditanggapi.
            $uid = (int)($_POST['id_usulan'] ?? 0);
            // Keputusan: 'Disetujui' atau 'Ditolak'.
            $decision = $_POST['decision'] ?? '';
            if (!in_array($decision, ['Disetujui', 'Ditolak'], true)) throw new Exception('Respons tidak valid.');
            // Mulai transaksi database agar semua perubahan berhasil bersama-sama (atau dibatalkan semua).
            $pdo->beginTransaction();
            // Ambil usulan yang masih 'Menunggu' dan kunci barisnya (FOR UPDATE) agar tidak ditanggapi dua kali bersamaan.
            $st = $pdo->prepare("SELECT * FROM usulan WHERE id_usulan=? AND id_permintaan=? AND status='Menunggu' FOR UPDATE");
            $st->execute([$uid, $id]);
            $proposal = $st->fetch();
            // Usulan tidak ada atau sudah ditanggapi.
            if (!$proposal) throw new Exception('Usulan sudah ditanggapi atau tidak ditemukan.');
            // ATURAN INTI: pengusul TIDAK boleh menyetujui usulannya sendiri; harus pihak lawan.
            if ((int)$proposal['id_pengusul'] === (int)$u['id']) throw new Exception('Pengusul tidak dapat menyetujui usulannya sendiri.');
            // Catat keputusan, siapa yang menanggapi (responded_by), dan waktunya (responded_at).
            $pdo->prepare('UPDATE usulan SET status=?,responded_by=?,responded_at=NOW() WHERE id_usulan=?')->execute([$decision, $u['id'], $uid]);
            // JIKA DISETUJUI: efeknya tergantung jenis usulan.
            if ($decision === 'Disetujui') {
                // Usulan JADWAL disetujui: dicatat ke tabel jadwal_survei dan status pengajuan menjadi 'Survei Dijadwalkan'.
                if ($proposal['jenis'] === 'Jadwal') {
                    // Jadwal survei resmi (terhubung ke usulan lewat id_usulan).
                    $pdo->prepare("INSERT INTO jadwal_survei(id_permintaan,id_usulan,tanggal_survei,status_survei) VALUES(?,?,?,'Dijadwalkan')")->execute([$id, $uid, $proposal['tanggal_usulan']]);
                    $pdo->prepare("UPDATE permintaan SET status='Survei Dijadwalkan' WHERE id_permintaan=?")->execute([$id]);
                } else {
                    // Usulan HARGA disetujui: harga disimpan sebagai harga_sepakat dan status pengajuan menjadi 'Harga Disepakati'.
                    $pdo->prepare("UPDATE permintaan SET harga_sepakat=?,status='Harga Disepakati' WHERE id_permintaan=?")->execute([$proposal['harga_usulan'], $id]);
                }
            } else {
                // JIKA DITOLAK: status pengajuan kembali ke 'Dihubungi' agar negosiasi bisa dilanjutkan.
                $pdo->prepare("UPDATE permintaan SET status='Dihubungi' WHERE id_permintaan=? AND status IN ('Menunggu Persetujuan Jadwal','Menunggu Persetujuan Harga')")->execute([$id]);
            }
            // Simpan permanen perubahan.
            $pdo->commit();
            // AKSI 'transaksi': agen mencatat penjualan final.
        } elseif ($a === 'transaksi') {
            // Hanya agen yang boleh mencatat transaksi.
            if ($u['role'] !== 'agen') throw new Exception('Hanya agen yang dapat mencatat transaksi.');
            // Transaksi hanya boleh dibuat bila harga sudah disepakati kedua pihak (status 'Harga Disepakati').
            $check = $pdo->prepare("SELECT harga_sepakat FROM permintaan WHERE id_permintaan=? AND status='Harga Disepakati'");
            $check->execute([$id]);
            $final = $check->fetchColumn();
            if (!$final) throw new Exception('Transaksi hanya dapat dicatat setelah harga disepakati kedua pihak.');
            $pdo->beginTransaction();
            // Simpan transaksi: harga_final = harga yang disepakati, tanggal = hari ini (CURDATE).
            $pdo->prepare("INSERT INTO transaksi_penjualan(id_properti,id_pembeli,id_permintaan,tanggal_transaksi,harga_final,status) VALUES(?,?,?,CURDATE(),?,'Selesai')")->execute([$r['id_properti'], $r['pembeli_id'], $id, $final]);
            // Properti ditandai 'Terjual' sehingga hilang dari pilihan aktif.
            $pdo->prepare("UPDATE properti SET status='Terjual' WHERE id_properti=?")->execute([$r['id_properti']]);
            // Pengajuan ditutup dengan status 'Selesai'.
            $pdo->prepare("UPDATE permintaan SET status='Selesai' WHERE id_permintaan=?")->execute([$id]);
            // Simpan permanen transaksi.
            $pdo->commit();
        }
        // Redirect ke halaman ini lagi (pola Post-Redirect-Get) dan langsung loncat ke bagian #detail-komunikasi.
        go('percakapan.php?id=' . $id . '#detail-komunikasi');
        // Jika terjadi kesalahan: batalkan transaksi yang sedang berjalan lalu simpan pesan error untuk ditampilkan.
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof PDOException ? 'Terjadi kesalahan penyimpanan. Periksa apakah transaksi sudah tercatat.' : $e->getMessage();
    }
}
// DATA TAMPILAN 1: semua pesan chat pengajuan ini beserta nama & role pengirim (urut waktu).
$msgs = $pdo->prepare('SELECT m.*,u.nama,u.role FROM pesan m JOIN users u ON u.id_user=m.id_pengirim WHERE m.id_permintaan=? ORDER BY m.created_at');
$msgs->execute([$id]);
$messages = $msgs->fetchAll();
// DATA TAMPILAN 2: semua usulan (jadwal & harga) beserta nama pengusul dan penanggap (LEFT JOIN karena penanggap bisa belum ada).
$props = $pdo->prepare('SELECT x.*,u.nama pengusul,u.role role_pengusul,v.nama penanggap FROM usulan x JOIN users u ON u.id_user=x.id_pengusul LEFT JOIN users v ON v.id_user=x.responded_by WHERE x.id_permintaan=? ORDER BY x.created_at DESC');
$props->execute([$id]);
$proposals = $props->fetchAll();
// DATA TAMPILAN 3: jadwal survei yang sudah disepakati.
$sched = $pdo->prepare('SELECT * FROM jadwal_survei WHERE id_permintaan=? ORDER BY tanggal_survei DESC');
$sched->execute([$id]);
$schedules = $sched->fetchAll();
// Judul halaman.
$title = 'Percakapan Pengajuan';
require 'includes/header.php'; ?>
<?php /* Tautan kembali: pembeli ke akun.php, admin ke monitoring, agen ke daftar pengajuan agen. */ ?>
<p><a href="<?= $isBuyer ? BASE . '/akun.php' : ($u['role'] === 'admin' ? BASE . '/admin/permintaan.php' : BASE . '/agen/permintaan.php') ?>">&larr; Kembali ke daftar pengajuan</a></p>
<h2><?= e($r['judul']) ?></h2>
<?php /* Ringkasan: nama pembeli, nama agen, dan harga awal properti. */ ?>
<p class="mut">Pembeli: <?= e($r['pembeli']) ?> · Agen: <?= e($r['agen']) ?> · Harga awal: <?= rp($r['harga']) ?></p><?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif ?><div class="box" id="detail-komunikasi">
    <h3>Detail Komunikasi</h3>
    <?php /* DAFTAR CHAT bergaya WhatsApp. Pesan milik user yang login diberi class 'mine' (rata kanan, biru). */ ?>
    <div class="chatlist">
        <?php foreach ($messages as $m): ?>
            <div class="chat <?= (int)$m['id_pengirim'] === (int)$u['id'] ? 'mine' : '' ?>">
                <div class="chat-header">
                    <b><?= e($m['nama']) ?></b>
                    <small class="chat-role"><?= (int)$m['id_pengirim'] === (int)$u['id'] ? '(Anda)' : '(' . e(ucfirst($m['role'])) . ')' ?></small>
                </div>
                <div class="chat-body"><?= nl2br(e($m['isi'])) ?></div>
                <div class="chat-time">
                    <small><?= e(tgl($m['created_at'])) ?></small>
                </div>
            </div>
        <?php endforeach; ?>
        <?php /* Teks pengganti bila belum ada pesan. */ ?>
        <?php if (!$messages): ?>
            <p class="mut" style="text-align:center; padding:20px;">Belum ada pesan. Agen atau pembeli dapat memulai percakapan di sini.</p>
        <?php endif; ?>
    </div>
    <?php /* Form kirim pesan hanya untuk pembeli/agen; admin melihat catatan 'mode baca'. */ ?>
    <?php if ($u['role'] !== 'admin'): ?>
        <form method="post" class="chat-input-bar">
            <?= csrf() ?>
            <input type="hidden" name="a" value="pesan">
            <textarea name="isi" rows="1" placeholder="Ketik pesan..." required></textarea>
            <button class="btn btn-send">Kirim</button>
        </form>
    <?php else: ?>
        <p class="mut" style="margin-top:10px; font-size:13px;"><i>Administrator hanya memantau percakapan dalam mode baca (read-only).</i></p>
    <?php endif; ?>
</div>
<div class="box">
    <?php /* KOTAK USULAN: jadwal survei & kesepakatan harga. */ ?>
    <h3>Usulan Jadwal & Kesepakatan Harga</h3>
    <p class="mut" style="margin-top:0;">Pihak yang mengajukan usulan tidak dapat menyetujui usulannya sendiri. Persetujuan hanya dapat diberikan oleh pihak terkait.</p>

    <?php
    // Mencari usulan yang masih 'Menunggu' (aktif). Daftar sudah urut terbaru di atas.
    $activeProposal = null;
    foreach ($proposals as $item) {
        if ($item['status'] === 'Menunggu') {
            $activeProposal = $item;
            break;
        }
    }
    ?>

    <?php /* KARTU USULAN AKTIF: menampilkan jenis, nilai, pengusul, dan catatan. */ ?>
    <?php if ($activeProposal): ?>
        <div class="pending-box">
            <h4>Usulan Sedang Menunggu Konfirmasi</h4>
            <div class="pending-body">
                <p><strong>Jenis Usulan:</strong> <?= $activeProposal['jenis'] === 'Jadwal' ? 'Jadwal Survei Lapangan' : 'Negosiasi Harga Properti' ?></p>
                <p><strong>Nilai yang Diajukan:</strong> <b style="font-size:16px; color:#0f2a43"><?= $activeProposal['jenis'] === 'Jadwal' ? e(tgl($activeProposal['tanggal_usulan'])) : rp($activeProposal['harga_usulan']) ?></b></p>
                <p><strong>Diajukan oleh:</strong> <?= e($activeProposal['pengusul']) ?> (<?= e(ucfirst($activeProposal['role_pengusul'])) ?>) · <?= e(tgl($activeProposal['created_at'])) ?></p>
                <div class="pending-note">
                    <b>Catatan Pengusul:</b>
                    <div style="margin-top:4px"><?= $activeProposal['catatan'] ? e($activeProposal['catatan']) : '<em class="mut">Tidak ada catatan khusus yang dilampirkan.</em>' ?></div>
                </div>
            </div>
            <?php /* Tombol Setujui/Tolak hanya muncul untuk PIHAK LAWAN (bukan pengusul, bukan admin). */ ?>
            <?php if ($u['role'] !== 'admin' && (int)$activeProposal['id_pengusul'] !== (int)$u['id']): ?>
                <div class="pending-actions">
                    <form method="post" style="display:inline"><?= csrf() ?>
                        <input type="hidden" name="a" value="respon">
                        <input type="hidden" name="id_usulan" value="<?= $activeProposal['id_usulan'] ?>">
                        <?php /* Form 'Setujui': mengirim aksi 'respon' dengan keputusan Disetujui. */ ?>
                        <input type="hidden" name="decision" value="Disetujui">
                        <button class="btn btn-approve">Setujui Usulan</button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Apakah Anda yakin ingin menolak usulan ini?')"><?= csrf() ?>
                        <input type="hidden" name="a" value="respon">
                        <input type="hidden" name="id_usulan" value="<?= $activeProposal['id_usulan'] ?>">
                        <?php /* Form 'Tolak': keputusan Ditolak (ada konfirmasi JavaScript pada tag form). */ ?>
                        <input type="hidden" name="decision" value="Ditolak">
                        <button class="btn btn-reject">Tolak Usulan</button>
                    </form>
                </div>
                <?php /* Bagi pengusul: hanya info bahwa usulannya menunggu tanggapan pihak lawan. */ ?>
            <?php elseif ((int)$activeProposal['id_pengusul'] === (int)$u['id']): ?>
                <small class="mut">ℹAnda yang mengajukan usulan ini. Menunggu tanggapan dari pihak terkait.</small>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php /* RIWAYAT SEMUA USULAN dalam bentuk tabel. */ ?>
    <h4 style="margin:20px 0 8px 0;">Riwayat Pengajuan Usulan</h4>
    <?php if ($proposals): ?>
        <div class="tablewrap">
            <table>
                <thead>
                    <tr>
                        <th>Waktu Usul</th>
                        <th>Jenis</th>
                        <th>Detail Usulan</th>
                        <th>Pengusul</th>
                        <th>Catatan Pengusul</th>
                        <th>Status</th>
                        <th>Keterangan Tanggapan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php /* Satu baris per usulan: waktu, jenis, nilai, pengusul, catatan, status, penanggap. */ ?>
                    <?php foreach ($proposals as $x): ?>
                        <tr>
                            <td><?= e(tgl($x['created_at'])) ?></td>
                            <td><b><?= $x['jenis'] === 'Jadwal' ? 'Jadwal' : 'Harga' ?></b></td>
                            <td><b><?= $x['jenis'] === 'Jadwal' ? e(tgl($x['tanggal_usulan'])) : rp($x['harga_usulan']) ?></b></td>
                            <td><?= e($x['pengusul']) ?> <small class="mut">(<?= e($x['role_pengusul']) ?>)</small></td>
                            <td style="max-width:220px">
                                <?php if ($x['catatan']): ?>
                                    <span class="note-pill" title="<?= e($x['catatan']) ?>"> <?= e($x['catatan']) ?></span>
                                <?php else: ?>
                                    <span class="mut">-</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="tag <?= e($x['status']) ?>"><?= e($x['status']) ?></span></td>
                            <td>
                                <?php if ($x['status'] === 'Menunggu'): ?>
                                    <span class="mut">Menunggu tanggapan</span>
                                <?php elseif ($x['responded_by']): ?>
                                    <small><?= e($x['penanggap']) ?><br><span class="mut"><?= e(tgl($x['responded_at'])) ?></span></small>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="mut">Belum ada riwayat usulan jadwal maupun harga.</p>
    <?php endif; ?>

    <?php /* FORM USULAN BARU: hanya untuk pembeli/agen, dan selama pengajuan belum selesai & properti belum terjual. */ ?>
    <?php if ($u['role'] !== 'admin' && $r['status'] !== 'Selesai' && $r['status_properti'] !== 'Terjual'): ?>
        <div style="margin-top:24px; padding-top:16px; border-top:1px dashed #cbd5e1">
            <h4 style="margin:0 0 12px 0;">Ajukan Usulan Baru</h4>
            <?php if ($activeProposal): ?>
                <div class="alert" style="margin:0">
                    Saat ini masih ada usulan yang menunggu tanggapan. Selesaikan atau tanggapi usulan aktif di atas sebelum membuat usulan baru.
                </div>
            <?php else: ?>
                <?php /* Form ini mengirim aksi 'usul'. */ ?>
                <form method="post" class="f mutedbox">
                    <?= csrf() ?>
                    <input type="hidden" name="a" value="usul">
                    <div class="row">
                        <label>Jenis Usulan:
                            <?php /* Pilihan jenis usulan; fungsi toggleProposal() (JavaScript) menampilkan isian yang sesuai. */ ?>
                            <select name="jenis" id="jenis" onchange="toggleProposal()">
                                <option value="Jadwal">Usulan Jadwal Survei</option>
                                <option value="Harga">Usulan Negosiasi Harga</option>
                            </select>
                        </label>
                        <?php /* Isian untuk usulan JADWAL (datetime-local, minimal waktu sekarang). */ ?>
                        <label id="datefield">Tanggal dan Waktu Survei:
                            <input type="datetime-local" name="tanggal_usulan" min="<?= date('Y-m-d\TH:i') ?>">
                        </label>
                        <?php /* Isian untuk usulan HARGA; tersembunyi (atribut hidden) sampai jenis 'Harga' dipilih. */ ?>
                        <label id="pricefield" hidden>Penawaran Harga (Rp):
                            <input type="number" name="harga_usulan" min="1" placeholder="Contoh: 450000000" class="format-rupiah">
                        </label>
                    </div>
                    <label>Catatan Pengajuan (Opsional):
                        <input name="catatan" maxlength="255">
                    </label>
                    <button>Kirim Usulan</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<div class="box">
    <?php /* KOTAK JADWAL RESMI: jadwal yang sudah disetujui kedua pihak. */ ?>
    <h3>Jadwal survei yang disepakati</h3><?php if (!$schedules): ?><p class="mut">Belum ada jadwal yang disetujui kedua pihak.</p><?php else: ?><ul><?php foreach ($schedules as $sc): ?><li><?= e($sc['tanggal_survei']) ?> — <?= e($sc['status_survei']) ?></li><?php endforeach ?></ul><?php endif ?>
    <?php /* (setelah penutup kotak jadwal) KOTAK CATAT TRANSAKSI: hanya tampil untuk agen setelah harga disepakati. */ ?>
</div><?php if ($u['role'] === 'agen' && $r['status'] === 'Harga Disepakati'): ?><div class="box">
        <h3>Catat transaksi penjualan</h3>
        <p>Harga final yang disepakati: <b><?= rp($r['harga_sepakat']) ?></b></p>
        <form method="post" onsubmit="return confirm('Catat transaksi dan ubah status properti menjadi Terjual?')"><?= csrf() ?><input type="hidden" name="a" value="transaksi"><button>Catat transaksi selesai</button></form>
    </div><?php endif ?><script>
    // Menampilkan isian tanggal untuk jenis 'Jadwal' dan isian harga untuk jenis 'Harga' (versi lengkap ada di assets/script.js).
    function toggleProposal() {
        // Nilai jenis usulan yang dipilih.
        let v = document.getElementById('jenis').value;
        document.getElementById('datefield').hidden = v !== 'Jadwal';
        document.getElementById('pricefield').hidden = v !== 'Harga'
    }
</script><?php require 'includes/footer.php';
