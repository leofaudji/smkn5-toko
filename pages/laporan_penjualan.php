<?php
$is_spa_request = isset($_SERVER['HTTP_X_SPA_REQUEST']) && $_SERVER['HTTP_X_SPA_REQUEST'] === 'true';
if (!$is_spa_request) {
    require_once PROJECT_ROOT . '/views/header.php';
}

// Security check
check_permission('laporan_penjualan', 'menu');
?>

<div class="flex justify-between flex-wrap items-center pt-3 pb-2 mb-3 border-b border-gray-200 dark:border-gray-700">
    <h1 class="text-2xl font-semibold text-gray-800 dark:text-white flex items-center gap-2"><i class="bi bi-receipt"></i> Laporan Penjualan</h1>
    <div class="flex mb-2 md:mb-0">
        <button type="button" class="inline-flex items-center px-3 py-2 border border-red-300 dark:border-red-600 shadow-sm text-sm font-medium rounded-md text-red-700 dark:text-red-400 bg-white dark:bg-gray-800 hover:bg-red-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500" id="export-penjualan-pdf">
            <i class="bi bi-file-earmark-pdf mr-2"></i> Export PDF
        </button>
    </div>
</div>

<!-- Filter -->
<div class="bg-white dark:bg-gray-800 shadow rounded-lg mb-6">
    <div class="p-6">
        <form id="report-penjualan-form">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-3">
                    <label for="penjualan-tanggal-mulai" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Dari Tanggal</label>
                    <input type="date" id="penjualan-tanggal-mulai" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm">
                </div>
                <div class="md:col-span-3">
                    <label for="penjualan-tanggal-akhir" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Sampai Tanggal</label>
                    <input type="date" id="penjualan-tanggal-akhir" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm">
                </div>
                <div class="md:col-span-3">
                    <label for="penjualan-search" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Cari Customer / Kasir</label>
                    <input type="text" id="penjualan-search" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm" placeholder="Ketik nama...">
                </div>
                <div class="md:col-span-3">
                    <label for="penjualan-view-type" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Model Laporan</label>
                    <select id="penjualan-view-type" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm">
                        <option value="summary" selected>Ringkasan (Per Faktur)</option>
                        <option value="detail">Detail (Per Barang)</option>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label for="penjualan-payment-method" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Metode Bayar</label>
                    <select id="penjualan-payment-method" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm">
                        <option value="">Semua Metode</option>
                        <option value="cash">Tunai</option>
                        <option value="transfer">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                        <option value="potong_saldo">Saldo WB</option>
                        <option value="voucher">Voucher</option>
                        <option value="hutang">Hutang</option>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label for="penjualan-orientation" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Format Kertas PDF</label>
                    <select id="penjualan-orientation" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm">
                        <option value="landscape" selected>Landscape (Lebar - Anti Terpotong)</option>
                        <option value="portrait">Portrait (Tegak)</option>
                    </select>
                </div>
                <div class="md:col-span-12">
                    <div class="flex justify-end">
                        <button type="submit" class="inline-flex justify-center items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary hover:bg-primary-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary" id="penjualan-tampilkan-btn">
                            <i class="bi bi-search mr-2"></i> Tampilkan
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="bg-white dark:bg-gray-800 shadow rounded-lg">
    <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700" id="report-penjualan-header">
        <h5 class="text-lg font-medium text-gray-900 dark:text-white">Hasil Laporan</h5>
    </div>
    <div class="p-6">
        <div id="report-penjualan-summary" class="mb-6">
            <!-- Summary dimuat oleh JS -->
        </div>
        <div id="report-penjualan-content" class="overflow-x-auto">
            <div class="bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-200 p-4 rounded-md text-center">Silakan pilih rentang tanggal dan klik "Tampilkan".</div>
        </div>
        <div class="flex justify-between items-center mt-4">
            <div id="penjualan-pagination-info" class="text-sm text-gray-700 dark:text-gray-300"></div>
            <div id="penjualan-report-pagination">
                <!-- Pagination dimuat oleh JS -->
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail Penjualan -->
<div id="modal-detail-penjualan" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" id="close-modal-detail-overlay"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full">
            <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                <div class="flex justify-between items-center mb-4 border-b pb-2 dark:border-gray-700">
                    <h3 class="text-lg leading-6 font-medium text-gray-900 dark:text-white" id="modal-title">
                        Detail Transaksi <span id="detail-nomor-faktur" class="text-primary font-bold"></span>
                    </h3>
                    <button type="button" class="text-gray-400 hover:text-gray-500" id="close-modal-detail-btn">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="mt-2" id="modal-detail-body">
                    <!-- Detail content will be injected by JS -->
                </div>
            </div>
            <div class="bg-gray-50 dark:bg-gray-700 px-4 py-2 sm:px-6 sm:flex sm:flex-row-reverse border-t dark:border-gray-600">
                <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 dark:border-gray-600 shadow-sm px-4 py-2 bg-white dark:bg-gray-800 text-base font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" id="close-modal-detail-footer-btn">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<?php
if (!$is_spa_request) {
    // Kita akan membuat file JS terpisah untuk halaman ini
    require_once PROJECT_ROOT . '/views/footer.php';
}
?>