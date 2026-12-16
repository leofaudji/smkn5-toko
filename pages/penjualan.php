<?php
$is_spa_request = isset($_SERVER['HTTP_X_SPA_REQUEST']) && $_SERVER['HTTP_X_SPA_REQUEST'] === 'true';
if (!$is_spa_request) {
    require_once PROJECT_ROOT . '/views/header.php';
}

// Security check
check_permission('penjualan', 'menu');
?>
<div class="flex flex-col sm:flex-row items-center justify-between mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-white mb-4 sm:mb-0">Transaksi Penjualan</h1>
    <button class="inline-flex items-center px-4 py-2 bg-primary border border-transparent rounded-md font-semibold text-sm text-white shadow-sm hover:bg-primary-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary transition ease-in-out duration-150" id="btn-tambah-penjualan">
        <i class="bi bi-plus-lg mr-2"></i> Buat Transaksi Baru
    </button>
</div>

<div class="bg-white dark:bg-gray-800 shadow rounded-lg mb-6">
    <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
        <h6 class="text-lg font-bold text-primary">Daftar Transaksi Penjualan</h6>
    </div>
    <div class="p-6">
        <div class="mb-6 bg-gray-50 dark:bg-gray-700/50 p-4 rounded-lg border border-gray-200 dark:border-gray-600">
            <div class="grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <div>
                    <label for="filter-start-date" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Dari Tanggal</label>
                    <input type="text" id="filter-start-date" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 text-sm" placeholder="Mulai...">
                </div>
                <div>
                    <label for="filter-end-date" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Sampai Tanggal</label>
                    <input type="text" id="filter-end-date" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 text-sm" placeholder="Selesai...">
                </div>
                <div>
                    <label for="filter-payment-method" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Metode Bayar</label>
                    <select id="filter-payment-method" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 text-sm">
                        <option value="">Semua Metode</option>
                        <option value="cash">Tunai</option>
                        <option value="transfer">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                        <option value="potong_saldo">Saldo WB</option>
                        <option value="voucher">Voucher</option>
                        <option value="hutang">Hutang</option>
                    </select>
                </div>
                <div>
                    <label for="filter-status" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Status</label>
                    <select id="filter-status" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 text-sm">
                        <option value="">Semua Status</option>
                        <option value="completed">Sukses</option>
                        <option value="void">Void</option>
                    </select>
                </div>
                <div class="md:col-span-2 flex gap-2">
                    <div class="flex-grow">
                        <label for="search-input" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Pencarian</label>
                        <input type="text" id="search-input" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 text-sm" placeholder="No. Faktur / Customer...">
                    </div>
                    <button id="btn-filter" class="inline-flex items-center px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-widest shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary transition ease-in-out duration-150 h-[38px]">
                        <i class="bi bi-funnel mr-2"></i> Filter
                    </button>
                </div>
            </div>
        </div>
        <div id="penjualanTableContainer" class="overflow-auto max-h-[65vh] border border-gray-200 dark:border-gray-700 rounded-md">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700" id="penjualanTable">
                <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">No. Faktur</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Tanggal</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Customer</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Total</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Kasir</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                    <!-- Data akan dimuat oleh JavaScript -->
                </tbody>
            </table>
            <div id="infinite-scroll-sentinel" class="h-4 w-full"></div>
        </div>
        <div class="flex justify-between items-center mt-4">
            <div class="flex flex-col md:flex-row items-center gap-4">
                <div id="pagination-info" class="text-sm text-gray-700 dark:text-gray-300 italic"></div>
                <div class="hidden md:block h-4 w-px bg-gray-300 dark:bg-gray-600"></div>
                <div class="text-sm font-bold text-gray-800 dark:text-white">
                    Total Nilai Penjualan: <span id="total-sales-value" class="text-primary">Rp 0</span>
                </div>
            </div>
            <div id="infinite-scroll-loader" class="hidden">
                <div class="flex items-center text-sm text-primary font-medium">
                    <div class="animate-spin rounded-full h-4 w-4 border-b-2 border-primary mr-2"></div>
                    Memuat lebih banyak...
                </div>
            </div>
            <!-- Pagination lama dihapus / disembunyikan -->
            <div id="pagination" class="hidden"></div>
        </div>

    </div>
</div>

<!-- Modal Transaksi Penjualan -->
<div id="penjualanModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="penjualanModalLabel" role="dialog" aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeModal('penjualanModal')"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div id="penjualanModalContent" class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-6xl sm:w-full">
            <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
                <div class="flex items-center gap-4">
                    <h5 class="text-lg font-medium text-gray-900 dark:text-white" id="penjualanModalLabel">Transaksi Penjualan Baru</h5>
                    <button type="button" id="btn-pos-mode" class="inline-flex items-center px-3 py-1 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 rounded-full text-xs font-bold hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors">
                        <i class="bi bi-display mr-1"></i> POS MODE
                    </button>
                </div>
                <button type="button" class="text-gray-400 hover:text-gray-500 focus:outline-none" onclick="closeModal('penjualanModal')">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <div class="p-6">
                <form id="form-penjualan">
                    <input type="hidden" id="penjualan_id" name="id">
                    <!-- Form Header -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                        <div>
                            <label for="tanggal" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Tanggal</label>
                            <input type="text" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" id="tanggal" name="tanggal" required placeholder="DD-MM-YYYY">
                        </div>
                        <div>
                            <label for="member_search" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Pelanggan / Anggota</label>
                            <div class="relative">
                                <input type="text" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 pr-8" id="member_search" placeholder="Cari Nama / No. Anggota...">
                                <input type="hidden" id="anggota_id" name="anggota_id">
                                <div id="member-suggestions" class="absolute z-20 w-full bg-white dark:bg-gray-700 shadow-lg rounded-md mt-1 max-h-60 overflow-y-auto hidden"></div>
                            </div>
                            <div id="member-info" class="hidden mt-1 text-xs text-green-600 dark:text-green-400 font-medium"></div>
                            <!-- Member Purchase History Container -->
                            <div id="member-history-container" class="hidden mt-2">
                                <div class="text-[10px] uppercase font-bold text-gray-400 mb-1">Sering Dibeli Pelanggan:</div>
                                <div id="member-history-list" class="flex flex-wrap gap-1"></div>
                            </div>
                        </div>
                        <div>
                            <label for="kasir" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Kasir</label>
                            <input type="text" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-400 bg-gray-100 cursor-not-allowed shadow-sm" id="kasir" name="kasir" value="<?= htmlspecialchars($_SESSION['username']) ?>" readonly>
                        </div>
                    </div>

                    <!-- Pencarian Barang -->
                    <div class="mb-4 relative">
                        <label for="search-produk" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Cari Barang (Kode atau Nama)</label>
                        <div class="mt-1 relative rounded-md shadow-sm">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="bi bi-search text-gray-400"></i>
                            </div>
                            <input type="text" class="block w-full pl-10 rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" id="search-produk" placeholder="Ketik untuk mencari barang...">
                        </div>
                         <div id="product-suggestions" class="absolute z-50 w-full bg-white dark:bg-gray-700 shadow-lg rounded-md mt-1 max-h-60 overflow-y-auto hidden"></div>
                    </div>

                    <!-- Tabel Item -->
                    <div class="overflow-y-auto max-h-72 mb-4 border border-gray-200 dark:border-gray-700 rounded-md">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700" id="cart-table">
                            <thead class="bg-gray-50 dark:bg-gray-700 sticky top-0 z-10">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Nama Barang</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider w-32">Harga</th>
                                    <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider w-24">Qty</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider w-32">Diskon</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider w-40">Subtotal</th>
                                    <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider w-16">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="cart-items" class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                <!-- Item yang dipilih akan ditambahkan di sini -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Ringkasan Total -->
                    <div class="flex justify-end mt-6">
                        <div class="w-full md:w-1/2 lg:w-5/12 space-y-4">
                            <!-- Kalkulasi Total -->
                            <div class="space-y-2 p-4 border border-gray-200 dark:border-gray-700 rounded-lg">
                                <div class="flex justify-between items-center">
                                    <span class="text-sm text-gray-600 dark:text-gray-400">Subtotal</span>
                                    <span id="subtotal" class="text-sm font-medium text-gray-900 dark:text-white">Rp 0</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <label for="discount_total" class="text-sm text-gray-600 dark:text-gray-400">Diskon Global</label>
                                    <input type="number" id="discount_total" value="0" min="0" class="w-32 text-right rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm py-1">
                                </div>
                                <div class="flex justify-between items-center border-t border-gray-200 dark:border-gray-600 pt-2 mt-2">
                                    <span class="text-lg font-bold text-gray-900 dark:text-white">Total</span>
                                    <span id="total" class="text-lg font-bold text-red-600">Rp 0</span>
                                </div>
                                <!-- Profit Calculator (Hidden by Default) -->
                                <div id="profit-container" class="hidden mt-2 p-2 bg-blue-50 dark:bg-blue-900/20 border border-blue-100 dark:border-blue-800 rounded flex justify-between items-center transition-all animate-pulse-subtle">
                                    <span class="text-[10px] font-bold text-blue-600 dark:text-blue-400 uppercase">Estimasi Profit (Admin Only)</span>
                                    <span id="profit-value" class="text-sm font-bold text-blue-700 dark:text-blue-300">Rp 0</span>
                                </div>
                                <div class="flex justify-center">
                                    <button type="button" id="toggle-profit" class="text-[10px] text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 underline">Tampilkan Profit</button>
                                </div>
                            </div>

                            <!-- Pembayaran -->
                            <div class="space-y-2 p-4 border border-gray-200 dark:border-gray-700 rounded-lg">
                                <div class="flex justify-between items-center">
                                    <label for="payment_method" class="text-sm text-gray-600 dark:text-gray-400">Metode Bayar</label>
                                    <select id="payment_method" class="w-32 text-right rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm py-1">
                                        <option value="cash">Tunai</option>
                                        <option value="transfer">Transfer Bank</option>
                                        <option value="qris">QRIS</option>
                                        <option value="potong_saldo">Saldo WB</option>
                                        <option value="voucher">Voucher</option>
                                        <option value="hutang">Hutang (Tempo)</option>
                                    </select>
                                </div>
                                <div id="account-select-container" class="hidden flex justify-between items-center">
                                    <label for="payment_account_id" class="text-sm text-gray-600 dark:text-gray-400">Akun Tujuan <span class="text-red-500">*</span></label>
                                    <select id="payment_account_id" class="w-48 text-right rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm py-1">
                                        <option value="">-- Pilih Akun Bank --</option>
                                    </select>
                                </div>

                                <!-- Input Voucher Anggota (Split Payment) -->
                                <div id="voucher-payment-container" class="flex justify-between items-center bg-amber-50 dark:bg-amber-900/20 p-2 rounded">
                                    <label for="bayar_voucher" class="text-sm font-medium text-amber-800 dark:text-amber-300">Gunakan Voucher</label>
                                    <input type="number" id="bayar_voucher" min="0" class="w-32 text-right rounded-md border-amber-300 dark:border-amber-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-amber-500 focus:ring-amber-500 sm:text-sm py-1" placeholder="0">
                                </div>

                                <!-- Info Sisa Saldo Voucher / Penampungan -->
                                <div id="voucher-balance-container" class="hidden flex flex-col gap-1 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 p-2.5 rounded-md">
                                    <div class="flex justify-between items-center text-xs">
                                        <span class="font-medium text-amber-800 dark:text-amber-200">Sisa Saldo Penampungan Voucher</span>
                                        <span id="voucher-balance-display" class="font-bold text-amber-900 dark:text-amber-100">Memuat...</span>
                                    </div>
                                    <p id="voucher-balance-warning" class="hidden text-[11px] font-medium text-red-600 dark:text-red-400"></p>
                                </div>
                                
                                <!-- Input Saldo WB -->
                                <div id="wb-payment-container" class="hidden flex justify-between items-center bg-green-50 dark:bg-green-900/20 p-2 rounded">
                                    <label for="bayar_wb" class="text-sm font-medium text-green-700 dark:text-green-300">Gunakan Saldo WB</label>
                                    <input type="number" id="bayar_wb" min="0" class="w-32 text-right rounded-md border-green-300 dark:border-green-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-green-500 focus:ring-green-500 sm:text-sm py-1" placeholder="0">
                                </div>

                                <div class="flex justify-between items-center">
                                    <label for="bayar" class="text-sm text-gray-600 dark:text-gray-400">Jumlah Bayar</label>
                                    <input type="number" id="bayar" min="0" class="w-32 text-right rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring-primary sm:text-sm py-1">
                                </div>
                                <div class="flex justify-between items-center border-t border-gray-200 dark:border-gray-600 pt-2 mt-2">
                                    <span class="font-medium text-gray-900 dark:text-white">Kembali</span>
                                    <span id="kembali" class="font-medium text-gray-900 dark:text-white">Rp 0</span>
                                </div>
                                <button type="button" id="btn-uang-pas" class="w-full mt-2 py-2 px-4 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary">
                                    <i class="bi bi-cash-stack"></i> Uang Pas
                                </button>
                            </div>
                        </div>
                    </div>
                    <!-- Catatan -->
                    <div class="mt-4">
                        <label for="catatan" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Catatan (Opsional)</label>
                        <textarea class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50" id="catatan" name="catatan" rows="2"></textarea>
                    </div>
                </form>
            </div>
            <div class="bg-gray-50 dark:bg-gray-700 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                <button type="button" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-primary text-base font-medium text-white hover:bg-primary-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary sm:ml-3 sm:w-auto sm:text-sm" id="btn-simpan-penjualan">
                    <i class="bi bi-save mr-2"></i> Simpan Transaksi
                </button>
                <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 dark:border-gray-600 shadow-sm px-4 py-2 bg-white dark:bg-gray-800 text-base font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" onclick="closeModal('penjualanModal')">
                    Batal
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail Penjualan -->
<div id="detailModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="detailModalLabel" role="dialog" aria-modal="true">
  <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
    <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" onclick="closeModal('detailModal')"></div>
    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
    <div class="inline-block align-bottom bg-white dark:bg-gray-800 rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full">
      <div class="bg-white dark:bg-gray-800 px-4 pt-5 pb-4 sm:p-6 sm:pb-4 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
        <h5 class="text-lg font-medium text-gray-900 dark:text-white" id="detailModalLabel">Detail Transaksi</h5>
        <button type="button" class="text-gray-400 hover:text-gray-500 focus:outline-none" onclick="closeModal('detailModal')">
            <i class="bi bi-x-lg"></i>
        </button>
      </div>
      <div class="p-6" id="detailModalBody">
        <!-- Konten detail akan dimuat di sini -->
      </div>
      <div class="bg-gray-50 dark:bg-gray-700 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
        <button type="button" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-green-600 text-base font-medium text-white hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 sm:ml-3 sm:w-auto sm:text-sm" id="btn-cetak-struk">
            <i class="bi bi-printer mr-2"></i> Cetak Struk
        </button>
        <button type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 dark:border-gray-600 shadow-sm px-4 py-2 bg-white dark:bg-gray-800 text-base font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm" onclick="closeModal('detailModal')">
            Tutup
        </button>
      </div>
    </div>
  </div>
</div>

<?php
if (!$is_spa_request) {
    require_once PROJECT_ROOT . '/views/footer.php';
}
?>

<style>
/* POS Mode Styling */
.pos-mode-active #penjualanModalContent {
    max-width: 98vw !important;
    width: 98vw !important;
    height: 98vh !important;
    margin: 1vh auto !important;
}

.pos-mode-active #penjualanModal .p-6 {
    height: calc(98vh - 130px) !important;
    max-height: none !important;
    overflow-y: auto !important;
}

.pos-mode-active #cart-table thead th,
.pos-mode-active #cart-table tbody td {
    padding-top: 1rem !important;
    padding-bottom: 1rem !important;
    font-size: 1.1rem !important;
}

.pos-mode-active #total {
    font-size: 3rem !important;
}

.pos-mode-active #search-produk {
    font-size: 1.5rem !important;
    padding-top: 1rem;
    padding-bottom: 1rem;
}

.animate-pulse-subtle {
    animation: pulse-subtle 3s cubic-bezier(0.4, 0, 0.6, 1) infinite;
}

@keyframes pulse-subtle {
    0%, 100% { opacity: 1; }
    50% { opacity: .8; }
}

/* Shortcuts legend */
.pos-shortcuts {
    position: fixed;
    bottom: 10px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(0,0,0,0.8);
    color: white;
    padding: 5px 15px;
    border-radius: 20px;
    font-size: 10px;
    z-index: 100;
    pointer-events: none;
    display: none;
}
.pos-mode-active .pos-shortcuts { display: flex; gap: 15px; }
</style>

<div class="pos-shortcuts">
    <span><b class="text-primary">F2</b> Cari Barang</span>
    <span><b class="text-primary">F8</b> Member</span>
    <span><b class="text-primary">F9</b> Simpan</span>
    <span><b class="text-primary">F10</b> Uang Pas</span>
    <span><b class="text-primary">ESC</b> Keluar POS</span>
</div>