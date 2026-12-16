# Catatan Perubahan Aplikasi

Seluruh pembaruan, peningkatan, dan perbaikan aplikasi dicatat di sini agar Anda selalu mengetahui perkembangan terbaru.

## [2.0.6] - 2026-12-16
### FITUR BARU
- **Metode Bayar Voucher di Kasir**: Menambahkan pilihan metode pembayaran **Voucher** serta kolom **Gunakan Voucher** pada halaman Penjualan sehingga bisa dikombinasikan dengan Tunai/Transfer/QRIS/Saldo WB, mewajibkan pemilihan Anggota, menampilkan sisa saldo voucher di kasir, serta menolak transaksi otomatis jika saldo habis atau tidak mencukupi.
- **Pengaturan Akun Penampungan Voucher**: Menambahkan opsi **Akun Penampungan / Voucher Anggota** pada menu Pengaturan Akuntansi agar akun liabilitas penampungan dapat dipilih sesuai kebutuhan koperasi.
- **Filter Metode Bayar di Laporan Penjualan**: Menambahkan filter metode bayar (termasuk **Voucher**) pada halaman Laporan Penjualan untuk memudahkan rekapitulasi pemakaian voucher anggota.

### PENINGKATAN
- **Optimasi Performa Pelunasan Konsinyasi**: Menambahkan *lazy-load* pada tab Riwayat Pelunasan (hanya dimuat saat tab dibuka), pagination 20 data per halaman, serta optimasi pencarian riwayat pembayaran agar halaman tidak lambat saat data sudah banyak.
- **Peningkatan UI/UX & Komponen Form Modern**: Memperbarui jenis huruf aplikasi menggunakan *Plus Jakarta Sans*, menyempurnakan tampilan pemilih tanggal (*date picker*) agar lebih modern di mode terang maupun gelap, serta menambahkan fitur **dropdown auto-ketik** (ketik langsung untuk mencari akun, anggota, pemasok, atau kategori).
- **Menu Laporan Lebih Terstruktur**: Mengelompokkan sub-menu Laporan ke dalam 4 kategori (**Penjualan**, **Pembelian & Stok**, **Pertumbuhan & Analisis**, serta **Keuangan & Audit**) agar lebih mudah dicari.
- **Tampilan Catatan Perubahan Minimalis**: Menyederhanakan tampilan halaman Catatan Perubahan agar lebih ringkas, bersih, dan nyaman dibaca.

### PERBAIKAN
- **Akurasi Piutang & Struk Pembayaran Voucher**: Memastikan transaksi kombinasi Voucher dan Hutang menghitung sisa piutang dengan benar di Laporan Piutang (web & PDF), profil anggota, cetak struk PDF, serta fitur Audit Saldo & Audit Transaksi.

## [2.0.4] - 2026-12-10
### PENINGKATAN
- **Tampilan Login Baru**: Memperbarui halaman login operator agar lebih rapi, responsif di layar komputer maupun ponsel, serta menampilkan logo aplikasi yang lebih jelas.
- **Tampilan PDF Laporan Keuangan**: Menyeragamkan format cetak PDF Neraca, Laba Rugi, dan Arus Kas dalam ukuran tegak (*portrait*) dengan garis tabel lebih rapi, jarak teks lebih nyaman dibaca, dan judul kolom otomatis berulang di halaman berikutnya.
- **Laporan Lebih Ringkas & Konsisten**: Menyembunyikan baris akun bernilai Rp0 pada Neraca dan Laba Rugi agar laporan lebih fokus, serta menyamakan saldo kas akhir pada Laporan Arus Kas dengan Laporan Neraca.

### PERBAIKAN
- **Backup Database Lebih Stabil**: Mempercepat dan menstabilkan proses cadangan (*backup*) data berukuran besar agar tidak gagal atau terputus di tengah jalan, serta menampilkan pesan kendala yang lebih jelas.
- **Perbaikan Neraca & Arus Kas**: Menampilkan kembali judul kelompok akun pada Neraca tanpa angka Rp0 dan menyelaraskan perhitungan laba bersih pada Arus Kas agar angkanya sesuai dengan kondisi kas sebenarnya.
- **Unggah Logo Pengaturan**: Menjaga logo lama tetap aman apabila proses unggah logo baru gagal, serta memberikan pemberitahuan yang lebih jelas jika ukuran atau format gambar tidak sesuai.

## [2.0.3] - 2026-12-07
### FITUR BARU
- **Menu Pembagian SHU**: Menghadirkan halaman khusus Pembagian SHU untuk mengelola perhitungan SHU Anggota, Pengurus, Pengawas, dan Cadangan dalam satu tempat.
- **Pengaturan Persentase SHU**: Menyediakan pengaturan persentase pembagian default (40% Anggota, 20% Pengurus & Pengawas, 40% Cadangan) beserta rincian bagian per jabatan yang dapat disesuaikan.
- **Pencarian & Navigasi Tabel**: Menambahkan kolom pencarian anggota dan gulir vertikal (*scroll*) agar daftar penerima SHU mudah ditelusuri.
- **Posting & Pembatalan Jurnal SHU**: Menambahkan tombol untuk langsung mencatat hasil pembagian SHU ke Jurnal Keuangan, fitur batalkan posting, serta label status **Belum Terposting** / **Sudah Terposting**.
- **Riwayat Pembagian SHU**: Menyediakan tab Riwayat untuk melihat arsip pembagian SHU yang pernah dilakukan beserta rincian penerimanya.
- **Cetak Laporan SHU**: Mendukung ekspor daftar pembagian SHU ke format PDF (dilengkapi kolom tanda tangan) dan Excel/CSV.

### PERBAIKAN
- **Akurasi Pertumbuhan Laba**: Memperbaiki perhitungan pertumbuhan laba awal tahun (Januari dan Triwulan 1) agar membandingkan dengan akhir tahun sebelumnya secara akurat tanpa terpengaruh jurnal tutup buku.
- **Ekspor Excel Pertumbuhan Laba**: Memperbaiki proses unduh data perbandingan tahun sebelumnya pada laporan pertumbuhan laba agar berjalan lancar.

## [2.0.2] - 2026-09-21
### FITUR BARU
- **Laporan Margin Stok**: Menambahkan menu baru untuk melihat ringkasan keuntungan (margin) per masing-masing barang.
- **Margin per Kategori**: Menambahkan menu analisis keuntungan yang dikelompokkan berdasarkan kategori produk.

### PENINGKATAN
- **Keandalan Tampilan**: Meningkatkan kestabilan halaman dan kelengkapan data agar tidak muncul pesan gangguan saat membuka menu.

### PERBAIKAN
- **Menu Analisis & Reorder Stok**: Memperbaiki kendala halaman yang sebelumnya perlu dimuat ulang agar menu dapat langsung dibuka dengan lancar.
- **Tautan Cetak Laporan**: Memperbaiki tombol unduh PDF dan Excel/CSV pada menu stok agar berfungsi normal dari halaman mana saja.

## [2.0.1] - 2026-06-11
### PENINGKATAN
- **Deteksi Otomatis Kurang Bayar**: Saat transaksi kasir memiliki pembayaran tunai/saldo yang lebih kecil dari total belanja, sistem otomatis mencatat kekurangannya sebagai piutang anggota.

### PERBAIKAN
- **Pencatatan Piutang di Buku Besar**: Memperbaiki pencatatan transaksi kurang bayar agar masuk ke akun Piutang Anggota, bukan tercatat sebagai kas tunai.
- **Kestabilan Proses Penjualan**: Memperbaiki gangguan teknis pada sistem penjualan agar transaksi kasir berjalan lancar.

## [2.0.0] - 2026-05-01
### PENINGKATAN
- **Akurasi Saldo Stok**: Menyempurnakan perhitungan Kartu Stok dan Laporan Stok agar urutan transaksi harian tetap akurat hingga ke detail waktu transaksi.
- **Pencatatan Otomatis Impor Barang**: Setiap impor data barang dari file Excel/CSV kini otomatis tercatat nilai persediaannya ke dalam pembukuan keuangan.
- **Sinkronisasi Data Persediaan**: Memastikan saldo akhir barang di seluruh menu persediaan selalu selaras.

### PERBAIKAN
- **Penyesuaian Stok Ganda**: Memperbaiki masalah pencatatan ganda pada fitur penyesuaian stok agar jumlah mutasi barang di Kartu Stok tetap akurat.
- **Tampilan Detail Jurnal Kas**: Memperbaiki kendala saat membuka detail jurnal pada menu Transaksi Kas.
- **Kompatibilitas Sistem**: Meningkatkan kecocokan sistem dengan berbagai versi lingkungan server agar tidak terjadi gangguan saat menyimpan transaksi.

## [1.9.0] - 2026-05-01
### FITUR BARU
- **Tampilan Baru Catatan Perubahan**: Memperbarui tampilan halaman Catatan Perubahan agar lebih modern, bersih, dan nyaman dibaca.
- **Daftar Versi Buka-Tutup**: Mengelompokkan pembaruan per versi yang dapat dibuka atau ditutup sesuai kebutuhan, dengan versi terbaru otomatis terbuka.

### PENINGKATAN
- **Tata Letak Lebih Nyaman**: Memperluas area baca agar informasi perubahan lebih lega dan mendukung navigasi menggunakan keyboard.

## [1.8.0] - 2026-05-01
### KEAMANAN
- **Perlindungan Transaksi Lebih Ketat**: Memperkuat sistem keamanan di seluruh aplikasi agar setiap perubahan data terlindungi secara otomatis.

### PENINGKATAN
- **Akses Aplikasi Lebih Cepat**: Memperbarui pengelolaan sesi pengguna agar aplikasi terasa lebih ringan, cepat, dan stabil saat digunakan bersamaan.

### PERBAIKAN
- **Kestabilan Menu Penjualan & Pilihan**: Memperbaiki kendala tampilan pada menu penjualan serta merapikan perilaku daftar pilihan (*dropdown*) saat diklik.

## [1.7.0] - 2026-04-10
### FITUR BARU
- **Tampilan Jurnal Dikelompokkan**: Daftar jurnal kini dikelompokkan per transaksi agar lebih rapi dan mudah diperiksa.
- **Tombol Pintas Tanggal**: Menambahkan tombol cepat **Hari Ini** dan **Bulan Ini** untuk mempermudah pencarian data.
- **Ikon Jenis Transaksi**: Menambahkan ikon pembeda berwarna untuk transaksi Penjualan, Kas Masuk/Keluar, dan Jurnal Umum.

### PENINGKATAN
- **Urutan Data Terbaru**: Transaksi yang baru saja dibuat atau diubah otomatis tampil di baris paling atas.
- **Detail Jam & Menit**: Menampilkan waktu transaksi hingga jam dan menit untuk memudahkan pelacakan.
- **Judul Tabel Tetap Terlihat**: Judul kolom tabel tetap menempel di bagian atas saat Anda menggulir daftar data yang panjang.

### PERBAIKAN
- **Jurnal Pembatalan Penjualan**: Memastikan transaksi yang dibatalkan (*void*) selalu tercatat dengan lengkap di laporan jurnal.
- **Kerapian Kolom & Reset Filter**: Merapikan posisi angka dan nama akun agar sejajar, serta menambahkan tombol Reset pencarian.

## [1.6.0] - 2026-04-09
### FITUR BARU
- **Tampilan Baru Papan Peringkat Anggota**: Memperbarui desain Papan Peringkat Belanja Anggota agar lebih bersih dan profesional.
- **Detail Riwayat Belanja Anggota**: Nama anggota kini dapat diklik untuk melihat rincian daftar barang yang dibeli maupun transaksi Wajib Belanja.
- **Pencarian & Filter Barang Konsinyasi**: Menambahkan pencarian nama/kode barang, filter pemasok, dan filter status stok pada menu Kelola Barang Konsinyasi.

### PENINGKATAN
- **Tampilan Jendela Detail Lebih Nyaman**: Menyesuaikan posisi jendela (*popup*) riwayat agar selalu pas di layar dan mempercepat pemuatan data.

## [1.5.0] - 2026-04-04
### FITUR BARU
- **Rincian Metode Pembayaran WB**: Menambahkan informasi metode pembayaran (Tunai, QRIS, Transfer, Saldo WB) pada riwayat transaksi Laporan Wajib Belanja Tahunan.

### PERBAIKAN
- **Keselarasan Stok & Kartu Stok**: Memastikan setiap penambahan barang baru dan stok opname selalu tercatat rapi di Kartu Stok agar selisih data tidak terjadi lagi.
- **Stok Barang Konsinyasi**: Memperbaiki pengurangan stok barang titipan agar otomatis berkurang setiap kali terjual di kasir.
- **Keakuratan Jumlah Scan Kasir**: Memperbaiki kendala scan barcode yang terkadang terbaca ganda saat kasir memindai barang dengan cepat.
- **Perbaikan Edit Transaksi & Halaman**: Memperbaiki kendala saat mengubah transaksi penjualan (termasuk pilihan metode pembayaran) serta memperbaiki keterangan nomor halaman pada laporan penjualan.

## [1.4.0] - 2026-04-01
### FITUR BARU
- **Laporan Pembelian**: Menambahkan menu Laporan Pembelian lengkap dengan filter tanggal, pemasok, dan pencarian barang.
- **Cetak PDF & Excel Laporan Pembelian**: Laporan pembelian kini dapat diunduh dalam bentuk PDF siap cetak maupun file Excel/CSV.

### PENINGKATAN
- **Pengaturan Struk Otomatis**: Perubahan Nama Toko, Alamat, dan catatan kaki pada menu Pengaturan kini langsung diterapkan pada struk belanja.
- **Pembaruan Tampilan Otomatis**: Memastikan tampilan aplikasi di browser selalu menggunakan versi terbaru setelah ada pembaruan sistem, serta mempercepat perpindahan antar menu.

## [1.3.0] - 2026-03-27
### FITUR BARU
- **Sinkronisasi Data Anggota**: Kini data anggota dapat ditarik otomatis dari aplikasi Simpan Pinjam tanpa perlu input manual satu per satu.
- **Data & Pencarian NIK**: Menambahkan kolom NIK pada data anggota serta fitur pencarian berdasarkan nomor NIK.
- **Deteksi Data Baru**: Proses sinkronisasi otomatis hanya menambahkan anggota baru agar data anggota yang sudah diubah secara lokal tidak tertimpa.

## [1.2.0] - 2026-03-27
### FITUR BARU
- **Menu Catatan Perubahan**: Menambahkan halaman khusus untuk memantau riwayat pembaruan aplikasi.
- **Info Versi Aplikasi**: Menampilkan nomor versi aplikasi di bagian bawah menu samping.

### PERBAIKAN
- **Akses Login & Laporan Keuangan**: Memperbaiki kendala gagal masuk saat login di beberapa perangkat serta menyempurnakan keakuratan tampilan Neraca dan Laba Rugi agar laporan lebih cepat dibuka.

## [1.1.5] - 2026-03-25
### FITUR BARU
- **Laporan Konsinyasi**: Menambahkan sistem pencatatan barang titipan (konsinyasi) dari pemasok mulai dari stok masuk hingga pelunasan.
- **Audit Saldo Otomatis**: Menambahkan fitur pemeriksaan silang otomatis untuk mendeteksi selisih antara stok fisik dan catatan sistem.

## [1.1.0] - 2026-03-15
### FITUR BARU
- **Pencarian Global & Transisi Halus**: Menambahkan kotak pencarian cepat untuk seluruh data serta efek perpindahan antar menu yang lebih nyaman.

### PENINGKATAN
- **Menu Samping & Mode Gelap**: Merapikan tampilan menu samping agar tulisan lebih jelas dan menyelaraskan tampilan Mode Gelap agar nyaman digunakan di ruangan minim cahaya.

## [1.0.5] - 2026-03-05
### FITUR BARU
- **Pemantauan Piutang**: Menambahkan fitur pencatatan piutang anggota dan laporan jatuh tempo otomatis.
- **Kartu Stok per Barang**: Pergerakan keluar-masuk setiap barang kini dapat dipantau secara rinci dalam satu Kartu Stok.

## [1.0.0] - 2026-03-01
### FITUR BARU
- **Sistem Wajib Belanja (WB)**: Menambahkan modul untuk mencatat dan memantau kewajiban belanja anggota koperasi.
- **Koperasi Simpan Pinjam**: Peluncuran fitur simpanan, penarikan, dan pengajuan pinjaman bagi anggota.
- **Potong Stok Otomatis**: Stok barang otomatis berkurang setiap kali terjadi transaksi penjualan.
- **Laporan Akuntansi Otomatis**: Menyajikan Laporan Buku Besar, Neraca, dan Laba Rugi secara otomatis dari setiap transaksi.

### PENINGKATAN
- **Hak Akses Pengguna & Kecepatan Cetak**: Memperketat pengaturan hak akses per jabatan serta mempercepat proses cetak PDF untuk laporan bulanan.

## [0.9.0] - 2026-02-15
### FITUR BARU
- **Dashboard Toko**: Menampilkan ringkasan penjualan, total stok, dan statistik anggota secara visual.
- **Kasir (Point of Sale)**: Fitur transaksi penjualan cepat dengan dukungan pemindai barcode.
- **Buku Panduan Digital**: Menambahkan menu bantuan untuk memudahkan pengguna mempelajari cara kerja aplikasi.
