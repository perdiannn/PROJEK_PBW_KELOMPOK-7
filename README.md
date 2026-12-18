SIPRO — Sistem Informasi Penjualan Properti

SIPRO (Sistem Informasi Penjualan Properti) adalah platform berbasis internet yang dirancang untuk mempermudah pengaturan informasi serta proses penjualan properti secara terpadu. Sistem ini berfungsi untuk menghubungkan Admin, Agen, dan Pembeli di dalam satu tempat guna mendukung usaha pencarian properti, pengajuan minat, komunikasi, negosiasi harga, penjadwalan survei, hingga dokumentasi transaksi penjualan. SIPRO menawarkan katalog properti yang dilengkapi dengan gambar, rincian harga, lokasi, dan spesifikasi agar calon pembeli dapat menemukan properti yang sesuai dengan kebutuhan mereka. Di samping itu, sistem ini menyediakan fitur komunikasi dua arah antara agen dan pembeli untuk memfasilitasi setiap proses pengajuan, kesepakatan jadwal, serta negosiasi harga agar dapat diatur dan dipantau dengan lebih sistematis.

Projek ini sebagai suatu penerapan pengembangan aplikasi berbasis web dan desain basis data menggunakan MySQL, dengan penekanan pada pengelolaan data yang terstruktur, hubungan antar tabel, serta penerapan integritas data dalam proses penjualan properti.

Latar Belakang SIPRO:

Perkembangan teknologi mendorong sektor properti untuk memanfaatkan platform digital dalam pencarian informasi dan transaksi. Proses pemasaran dan pencatatan yang masih dilakukan secara manual dapat menyulitkan calon pembeli memperoleh informasi serta meningkatkan risiko kesalahan dalam pengelolaan data (Wijayanto dkk., 2025; Rahmaddion & Arrribe, 2024).

Penjualan properti melibatkan beberapa tahapan, mulai dari pencarian informasi, komunikasi dengan agen, penjadwalan survei, negosiasi harga, hingga pencatatan transaksi. Jika proses tersebut tidak dikelola dalam satu sistem, riwayat komunikasi dan kesepakatan akan sulit dipantau (Pratomo & Wicaksono, 2025).

Untuk mengatasi hal tersebut, dikembangkan SIPRO (Sistem Informasi Penjualan Properti), yaitu aplikasi berbasis web yang mengintegrasikan katalog properti, pengajuan minat, komunikasi antara pembeli dan agen, penjadwalan survei, negosiasi harga, serta pencatatan transaksi. Seluruh data dikelola menggunakan database MySQL yang terdiri dari 10 tabel dan 18 foreign key.

Perancangan database SIPRO menggunakan Entity Relationship Diagram (ERD), normalisasi hingga bentuk 3NF, serta penerapan primary key dan foreign key untuk mengurangi redundansi dan menjaga integritas data (Khomsi Pane dkk., 2022; Maharani dkk., 2026). Hubungan antar tabel juga menerapkan aturan CASCADE untuk menghapus data yang berkaitan dan RESTRICT untuk mencegah penghapusan data yang masih dibutuhkan.

Selain itu, stored function digunakan untuk membantu pengolahan data berulang, seperti menghitung jumlah properti dan selisih harga penawaran dengan harga akhir. Database juga dilengkapi pencadangan untuk melindungi informasi penting, seperti akun pengguna, nomor telepon, dan data transaksi, dari risiko kehilangan atau kerusakan (Wuryanto, 2026).
