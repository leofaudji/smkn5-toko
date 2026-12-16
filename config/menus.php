<?php
// Konfigurasi Struktur Menu Aplikasi
// Key harus unik untuk setiap item menu

return [
    ['type' => 'item', 'key' => 'dashboard', 'label' => 'Dashboard', 'url' => '/dashboard', 'icon' => 'bi bi-speedometer2'],
    ['type' => 'item', 'key' => 'anggota', 'label' => 'Daftar Anggota', 'url' => '/anggota', 'icon' => 'bi bi-people-fill'],
    ['type' => 'item', 'key' => 'leaderboard', 'label' => 'Member Leaderboard', 'url' => '/leaderboard', 'icon' => 'bi bi-award-fill'],
    ['type' => 'item', 'key' => 'pembagian_shu', 'label' => 'Pembagian SHU', 'url' => '/pembagian-shu', 'icon' => 'bi bi-pie-chart-fill'],
    ['type' => 'item', 'key' => 'buku_panduan', 'label' => 'Buku Panduan', 'url' => '/buku-panduan', 'icon' => 'bi bi-question-circle-fill'],

    ['type' => 'header', 'label' => 'Aktivitas Utama'],

    [
        'type' => 'collapse',
        'key' => 'transaksi',
        'label' => 'Transaksi',
        'icon' => 'bi bi-pencil-square',
        'children' => [
            ['key' => 'penjualan', 'label' => 'Penjualan', 'url' => '/penjualan'],
            ['key' => 'pembelian', 'label' => 'Pembelian', 'url' => '/pembelian'],
            ['key' => 'transaksi_kas', 'label' => 'Transaksi Kas', 'url' => '/transaksi'],
            ['key' => 'wajib_belanja', 'label' => 'Setor Wajib Belanja', 'url' => '/wajib-belanja'],
            ['key' => 'entri_jurnal', 'label' => 'Entri Jurnal', 'url' => '/entri-jurnal'],
        ]
    ],
    [
        'type' => 'collapse',
        'key' => 'konsinyasi_menu',
        'label' => 'Konsinyasi',
        'icon' => 'bi bi-shop',
        'children' => [
            ['key' => 'konsinyasi', 'label' => 'Daftar Barang', 'url' => '/konsinyasi'],
            ['key' => 'pelunasan_konsinyasi', 'label' => 'Pelunasan', 'url' => '/pelunasan-konsinyasi'],
        ]
    ],

    [
        'type' => 'collapse',
        'key' => 'akuntansi',
        'label' => 'Akuntansi',
        'icon' => 'bi bi-calculator',
        'children' => [
            ['key' => 'coa', 'label' => 'Bagan Akun (COA)', 'url' => '/coa'],
            ['key' => 'saldo_awal', 'label' => 'Saldo Awal', 'url' => '/saldo-awal'],
            ['key' => 'anggaran', 'label' => 'Anggaran', 'url' => '/anggaran'],
            ['key' => 'daftar_jurnal', 'label' => 'Daftar Jurnal', 'url' => '/daftar-jurnal'],
            ['key' => 'buku_besar', 'label' => 'Buku Besar', 'url' => '/buku-besar'],
        ]
    ],

    [
        'type' => 'collapse',
        'key' => 'stok',
        'label' => 'Stok & Inventaris',
        'icon' => 'bi bi-box-seam',
        'children' => [
            ['key' => 'barang_stok', 'label' => 'Barang & Stok', 'url' => '/stok'],
            ['key' => 'stok_opname', 'label' => 'Stok Opname', 'url' => '/stok-opname'],
            ['key' => 'laporan_stok', 'label' => 'Laporan Stok', 'url' => '/laporan-stok'],
            ['key' => 'kartu_stok', 'label' => 'Kartu Stok', 'url' => '/laporan-kartu-stok'],
            ['key' => 'nilai_persediaan', 'label' => 'Nilai Persediaan', 'url' => '/laporan-persediaan'],
            ['key' => 'pertumbuhan_persediaan', 'label' => 'Pertumbuhan Persediaan', 'url' => '/laporan-pertumbuhan-persediaan'],
            ['key' => 'aset_tetap', 'label' => 'Aset Tetap', 'url' => '/aset-tetap'],
        ]
    ],

    /*['type' => 'collapse', 'key' => 'simpan_pinjam', 'label' => 'Simpan Pinjam', 'icon' => 'bi bi-piggy-bank', 'children' => [
        ['key' => 'ksp_menu', 'label' => 'Menu Utama', 'url' => '/ksp/menu'],
        ['key' => 'statistik_ksp', 'label' => 'Statistik KSP', 'url' => '/ksp/statistik'],
        ['key' => 'laporan_kesehatan_bank', 'label' => 'Kesehatan KSP', 'url' => '/laporan-kesehatan-bank'],
        ['key' => 'anggota', 'label' => 'Pendaftaran Anggota', 'url' => '/ksp/anggota'],

        // Submenu Simpanan
        ['key' => 'group_simpanan', 'label' => 'Simpanan', 'type' => 'collapse', 'children' => [
            ['key' => 'simpanan', 'label' => 'Transaksi Simpanan', 'url' => '/ksp/simpanan'],
            ['key' => 'penarikan', 'label' => 'Persetujuan Penarikan', 'url' => '/ksp/penarikan'],
            ['key' => 'target_tabungan', 'label' => 'Target Tabungan', 'url' => '/ksp/target-tabungan'],
            ['key' => 'laporan_simpanan', 'label' => 'Laporan Simpanan', 'url' => '/ksp/laporan-simpanan'],
        ]],

        // Submenu Pinjaman
        ['key' => 'group_pinjaman', 'label' => 'Pinjaman', 'type' => 'collapse', 'children' => [
            ['key' => 'pinjaman', 'label' => 'Pinjaman Anggota', 'url' => '/ksp/pinjaman'],
            ['key' => 'simulasi_pinjaman', 'label' => 'Simulasi Kredit', 'url' => '/ksp/simulasi'],
            ['key' => 'laporan_pinjaman', 'label' => 'Laporan Pinjaman', 'url' => '/ksp/laporan-pinjaman'],
            ['key' => 'laporan_nominatif', 'label' => 'Laporan Nominatif', 'url' => '/ksp/laporan-nominatif'],
        ]],

        ['key' => 'wishlist_anggota', 'label' => 'Wishlist Barang', 'url' => '/ksp/wishlist'],
        ['key' => 'generate_qr', 'label' => 'Generate QR Bayar', 'url' => '/ksp/generate-qr'],
        ['key' => 'pengumuman', 'label' => 'Pengumuman KSP', 'url' => '/ksp/pengumuman'],
        ['key' => 'poin_anggota', 'label' => 'Poin & Reward', 'url' => '/ksp/poin-anggota'],
        ['key' => 'ksp_pengaturan', 'label' => 'Pengaturan KSP', 'url' => '/ksp/pengaturan'],
    ]],*/

    [
        'type' => 'collapse',
        'key' => 'laporan',
        'label' => 'Laporan',
        'icon' => 'bi bi-bar-chart-line-fill',
        'children' => [
            ['key' => 'group_laporan_penjualan', 'label' => 'Penjualan', 'type' => 'collapse', 'children' => [
                ['key' => 'laporan_harian', 'label' => 'Laporan Harian', 'url' => '/laporan-harian'],
                ['key' => 'laporan_penjualan', 'label' => 'Laporan Penjualan', 'url' => '/laporan-penjualan'],
                ['key' => 'penjualan_item', 'label' => 'Penjualan & Margin Stok', 'url' => '/laporan-penjualan-item'],
                ['key' => 'margin_kategori', 'label' => 'Margin per Kategori', 'url' => '/laporan-margin-kategori'],
                ['key' => 'laporan_piutang', 'label' => 'Laporan Piutang', 'url' => '/laporan-piutang'],
            ]],
            ['key' => 'group_laporan_pembelian', 'label' => 'Pembelian & Stok', 'type' => 'collapse', 'children' => [
                ['key' => 'laporan_pembelian', 'label' => 'Laporan Pembelian', 'url' => '/laporan-pembelian'],
                ['key' => 'analisis_stok_reorder', 'label' => 'Analisis ABC & Reorder Stok', 'url' => '/analisis-stok-reorder'],
            ]],
            ['key' => 'group_laporan_pertumbuhan', 'label' => 'Pertumbuhan & Analisis', 'type' => 'collapse', 'children' => [
                ['key' => 'pertumbuhan_laba', 'label' => 'Pertumbuhan Laba', 'url' => '/laporan-pertumbuhan-laba'],
                ['key' => 'pertumbuhan_laba_sales', 'label' => 'Pertumbuhan Laba (Sales)', 'url' => '/laporan-pertumbuhan-laba-sales'],
                ['key' => 'perubahan_laba', 'label' => 'Perubahan Laba', 'url' => '/laporan-laba-ditahan'],
                ['key' => 'analisis_rasio', 'label' => 'Analisis Rasio', 'url' => '/analisis-rasio'],
            ]],
            ['key' => 'group_laporan_keuangan', 'label' => 'Keuangan & Audit', 'type' => 'collapse', 'children' => [
                ['key' => 'laporan_keuangan', 'label' => 'Laporan Keuangan', 'url' => '/laporan'],
                ['key' => 'neraca_saldo', 'label' => 'Neraca Saldo', 'url' => '/neraca-saldo'],
                ['key' => 'audit_saldo', 'label' => 'Audit Saldo', 'url' => '/audit-saldo'],
                ['key' => 'laporan_wb_tahunan', 'label' => 'Rekap WB Tahunan', 'url' => '/laporan-wb-tahunan'],
            ]],
        ]
    ],

    [
        'type' => 'collapse',
        'key' => 'tools',
        'label' => 'Alat & Proses',
        'icon' => 'bi bi-tools',
        'children' => [
            ['key' => 'transaksi_berulang', 'label' => 'Transaksi Berulang', 'url' => '/transaksi-berulang'],
            ['key' => 'rekonsiliasi_bank', 'label' => 'Rekonsiliasi Bank', 'url' => '/rekonsiliasi-bank'],
            ['key' => 'audit_transaksi', 'label' => 'Audit Transaksi', 'url' => '/audit-transaksi'],
        ]
    ],

    ['type' => 'header', 'label' => 'Administrasi'],

    ['type' => 'item', 'key' => 'users', 'label' => 'Users', 'url' => '/users', 'icon' => 'bi bi-people-fill'],
    ['type' => 'item', 'key' => 'roles', 'label' => 'Manajemen Role', 'url' => '/roles', 'icon' => 'bi bi-shield-lock-fill'],
    ['type' => 'item', 'key' => 'activity_log', 'label' => 'Log Aktivitas', 'url' => '/activity-log', 'icon' => 'bi bi-list-check'],
    ['type' => 'item', 'key' => 'tutup_buku', 'label' => 'Tutup Buku', 'url' => '/tutup-buku', 'icon' => 'bi bi-archive-fill'],
    ['type' => 'item', 'key' => 'settings', 'label' => 'Pengaturan', 'url' => '/settings', 'icon' => 'bi bi-gear-fill'],
    ['type' => 'item', 'key' => 'changelog', 'label' => 'Changelog', 'url' => '/changelog', 'icon' => 'bi bi-journal-text'],
];
