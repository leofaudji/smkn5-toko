<?php
if (!isset($_SERVER['HTTP_X_SPA_REQUEST'])) {
    require_once __DIR__ . '/../views/header.php';
}
?>

<div class="p-4 md:p-8 max-w-6xl mx-auto animate-fadeIn">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Pembagian SHU</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Perhitungan, konfigurasi persentase, dan posting jurnal SHU Anggota, Pengurus & Pengawas, serta Cadangan.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex items-center gap-1.5 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg px-3 py-1.5 text-xs">
                <span class="text-gray-400 font-medium">Tahun:</span>
                <select id="shu-tahun" onchange="loadPembagianShu()" class="bg-transparent font-bold text-gray-800 dark:text-gray-100 border-none p-0 focus:ring-0 cursor-pointer"></select>
            </div>
            <span id="shu-post-status-badge" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-bold rounded-full bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-900/20 dark:text-amber-300 dark:border-amber-800/40">
                <i class="bi bi-clock-history"></i> Belum Terposting
            </span>
            <button type="button" onclick="exportPembagianShuPdf()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-lg bg-red-50 text-red-600 hover:bg-red-100 dark:bg-red-900/20 dark:text-red-400 dark:hover:bg-red-900/30 transition-colors">
                <i class="bi bi-file-earmark-pdf-fill"></i> Export PDF
            </button>
            <button type="button" onclick="exportPembagianShuCsv()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400 dark:hover:bg-blue-900/30 transition-colors">
                <i class="bi bi-file-earmark-spreadsheet-fill"></i> Export CSV
            </button>
            <button type="button" id="btn-post-shu-journal" onclick="openPostShuModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                <i class="bi bi-journal-check"></i> Posting ke Jurnal
            </button>
            <button type="button" id="btn-cancel-shu-journal" onclick="cancelShuJournal()" class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-lg bg-red-600 text-white hover:bg-red-700 shadow-sm transition-colors">
                <i class="bi bi-x-circle"></i> Batalkan Posting
            </button>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-900 rounded-xl border border-gray-100 dark:border-gray-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Laba Bersih Tahun <span class="shu-year-text">-</span></div>
            <div id="card-laba-bersih" class="text-lg font-bold text-gray-900 dark:text-white mt-1">-</div>
            <div class="text-[11px] text-gray-400 mt-1">Total Belanja Anggota: <span id="card-total-belanja" class="font-semibold text-gray-600 dark:text-gray-300">-</span></div>
        </div>
        <div class="bg-white dark:bg-gray-900 rounded-xl border border-gray-100 dark:border-gray-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">SHU Anggota (<span id="card-anggota-pct">40</span>%)</div>
            <div id="card-anggota-pool" class="text-lg font-bold text-emerald-600 dark:text-emerald-400 mt-1">-</div>
            <div class="text-[11px] text-gray-400 mt-1"><span id="card-anggota-count">0</span> anggota berbelanja</div>
        </div>
        <div class="bg-white dark:bg-gray-900 rounded-xl border border-gray-100 dark:border-gray-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Pengurus & Pengawas (<span id="card-pengurus-pct">20</span>%)</div>
            <div id="card-pengurus-pool" class="text-lg font-bold text-blue-600 dark:text-blue-400 mt-1">-</div>
            <div class="text-[11px] text-gray-400 mt-1">Terkonfigurasi: <span id="card-pengurus-cfg" class="font-semibold text-gray-600 dark:text-gray-300">-</span></div>
        </div>
        <div class="bg-white dark:bg-gray-900 rounded-xl border border-gray-100 dark:border-gray-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Cadangan (<span id="card-cadangan-pct">40</span>%)</div>
            <div id="card-cadangan-pool" class="text-lg font-bold text-purple-600 dark:text-purple-400 mt-1">-</div>
            <div class="text-[11px] text-gray-400 mt-1">Alokasi cadangan koperasi</div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="border-b border-gray-200 dark:border-gray-800 mb-4 flex flex-wrap gap-6">
        <button type="button" id="btn-tab-anggota" onclick="switchShuTab('anggota')" class="py-3 text-xs font-bold border-b-2 border-primary text-primary transition-colors">
            <i class="bi bi-people-fill mr-1"></i> SHU Anggota
        </button>
        <button type="button" id="btn-tab-pengurus" onclick="switchShuTab('pengurus')" class="py-3 text-xs font-bold border-b-2 border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300 transition-colors">
            <i class="bi bi-person-badge-fill mr-1"></i> Pengurus & Pengawas
        </button>
        <button type="button" id="btn-tab-config" onclick="switchShuTab('config')" class="py-3 text-xs font-bold border-b-2 border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300 transition-colors">
            <i class="bi bi-sliders mr-1"></i> Konfigurasi Persentase
        </button>
        <button type="button" id="btn-tab-history" onclick="switchShuTab('history')" class="py-3 text-xs font-bold border-b-2 border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300 transition-colors">
            <i class="bi bi-clock-history mr-1"></i> Riwayat Pembagian
        </button>
    </div>

    <!-- Tab 1: SHU Anggota -->
    <div id="panel-shu-anggota" class="bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-800 flex flex-wrap items-center justify-between gap-3 bg-gray-50/50 dark:bg-gray-800/30">
            <div class="relative w-full sm:w-72">
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" id="shu-anggota-search" oninput="filterShuAnggota()" placeholder="Cari nama atau no. anggota..." class="w-full pl-8 pr-3 py-1.5 text-xs rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-primary focus:border-primary">
            </div>
            <div id="shu-anggota-search-count" class="text-[11px] text-gray-400 font-medium">-</div>
        </div>
        <div class="max-h-[58vh] overflow-y-auto overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="sticky top-0 z-10 bg-gray-50 dark:bg-gray-800 shadow-sm">
                    <tr class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                        <th class="px-6 py-3.5 w-14 text-center">#</th>
                        <th class="px-6 py-3.5">Nama Anggota</th>
                        <th class="px-6 py-3.5 text-right">Total Belanja</th>
                        <th class="px-6 py-3.5 text-right">Trx</th>
                        <th class="px-6 py-3.5 text-right">Porsi</th>
                        <th class="px-6 py-3.5 text-right text-emerald-600 dark:text-emerald-400">SHU Anggota</th>
                    </tr>
                </thead>
                <tbody id="tbody-shu-anggota" class="divide-y divide-gray-50 dark:divide-gray-800 text-sm"></tbody>
            </table>
        </div>
    </div>

    <!-- Tab 2: SHU Pengurus & Pengawas -->
    <div id="panel-shu-pengurus" class="hidden bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
        <div class="max-h-[58vh] overflow-y-auto overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="sticky top-0 z-10 bg-gray-50 dark:bg-gray-800 shadow-sm">
                    <tr class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                        <th class="px-6 py-3.5 w-14 text-center">#</th>
                        <th class="px-6 py-3.5">Jabatan</th>
                        <th class="px-6 py-3.5">Nama</th>
                        <th class="px-6 py-3.5 text-center">Kategori</th>
                        <th class="px-6 py-3.5 text-right">Persentase</th>
                        <th class="px-6 py-3.5 text-right text-blue-600 dark:text-blue-400">Nominal SHU</th>
                    </tr>
                </thead>
                <tbody id="tbody-shu-pengurus" class="divide-y divide-gray-50 dark:divide-gray-800 text-sm"></tbody>
                <tfoot id="tfoot-shu-pengurus" class="bg-gray-50 dark:bg-gray-800/70 text-xs font-bold"></tfoot>
            </table>
        </div>
    </div>

    <!-- Tab 3: Konfigurasi Persentase -->
    <div id="panel-shu-config" class="hidden space-y-6">
        <form id="shu-config-form" onsubmit="saveShuConfig(event)" class="space-y-6">
            <!-- Alokasi Utama -->
            <div class="bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-5">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Alokasi Utama SHU (% dari Laba Bersih)</h3>
                        <p class="text-xs text-gray-400">Default: 40% Anggota, 20% Pengurus & Pengawas, 40% Cadangan.</p>
                    </div>
                    <span id="cfg-total-main-badge" class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700">Total: 100%</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div>
                        <label for="cfg-anggota-pct" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Anggota (%)</label>
                        <input type="number" id="cfg-anggota-pct" step="0.25" min="0" max="100" oninput="updateConfigTotals()" class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs font-bold">
                    </div>
                    <div>
                        <label for="cfg-pengurus-pct" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Pengurus & Pengawas (%)</label>
                        <input type="number" id="cfg-pengurus-pct" step="0.25" min="0" max="100" oninput="updateConfigTotals()" class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs font-bold">
                    </div>
                    <div>
                        <label for="cfg-cadangan-pct" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Cadangan (%)</label>
                        <input type="number" id="cfg-cadangan-pct" step="0.25" min="0" max="100" oninput="updateConfigTotals()" class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs font-bold">
                    </div>
                </div>
            </div>

            <!-- Rincian Jabatan Pengurus & Pengawas -->
            <div class="bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Rincian Persentase Pengurus & Pengawas (% dari Laba Bersih)</h3>
                        <p class="text-xs text-gray-400">Total persentase rincian saat ini: <strong id="cfg-total-roles-pct" class="text-gray-700 dark:text-gray-200">0%</strong></p>
                    </div>
                    <button type="button" onclick="addPengurusRoleRow()" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-bold rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400">
                        <i class="bi bi-plus-lg"></i> Tambah Baris
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="text-[10px] font-bold text-gray-400 uppercase tracking-wider border-b border-gray-100 dark:border-gray-800">
                                <th class="py-2 pr-2">Jabatan</th>
                                <th class="py-2 px-2">Nama</th>
                                <th class="py-2 px-2 w-32">Kategori</th>
                                <th class="py-2 px-2 w-28 text-right">Persen (%)</th>
                                <th class="py-2 pl-2 w-12 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-cfg-roles" class="divide-y divide-gray-50 dark:divide-gray-800"></tbody>
                    </table>
                </div>
                <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-800 flex justify-end">
                    <button type="submit" id="btn-save-shu-config" class="px-5 py-2 rounded-lg bg-primary text-white text-xs font-bold hover:opacity-90 shadow-sm">
                        <i class="bi bi-save mr-1"></i> Simpan Konfigurasi
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Tab 4: Riwayat Pembagian SHU -->
    <div id="panel-shu-history" class="hidden bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
        <div class="max-h-[58vh] overflow-y-auto overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="sticky top-0 z-10 bg-gray-50 dark:bg-gray-800 shadow-sm">
                    <tr class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                        <th class="px-6 py-3.5 text-center">Tahun</th>
                        <th class="px-6 py-3.5">No. Jurnal & Tanggal</th>
                        <th class="px-6 py-3.5 text-right">Anggota</th>
                        <th class="px-6 py-3.5 text-right">Pengurus</th>
                        <th class="px-6 py-3.5 text-right">Cadangan</th>
                        <th class="px-6 py-3.5 text-right">Total SHU</th>
                        <th class="px-6 py-3.5 text-center">Status</th>
                        <th class="px-6 py-3.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tbody-shu-history" class="divide-y divide-gray-50 dark:divide-gray-800 text-xs"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Posting SHU ke Jurnal Keuangan -->
<div id="post-shu-modal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closePostShuModal()"></div>
    <div class="relative w-full max-w-lg bg-white dark:bg-gray-900 rounded-2xl shadow-2xl overflow-hidden animate-modalIn">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-gray-900 dark:text-white">Posting Pembagian SHU ke Jurnal</h3>
                <p id="post-shu-subtitle" class="text-[11px] text-gray-400 mt-0.5">-</p>
            </div>
            <button type="button" onclick="closePostShuModal()" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-400">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <form id="post-shu-form" onsubmit="submitPostShuJournal(event)" class="p-6 space-y-3.5 text-xs">
            <div class="bg-gray-50 dark:bg-gray-800/60 rounded-xl p-3 space-y-1.5 border border-gray-100 dark:border-gray-800">
                <div class="flex justify-between"><span class="text-gray-500">SHU Anggota:</span><strong id="modal-amt-anggota">-</strong></div>
                <div class="flex justify-between"><span class="text-gray-500">SHU Pengurus & Pengawas:</span><strong id="modal-amt-pengurus">-</strong></div>
                <div class="flex justify-between"><span class="text-gray-500">Cadangan:</span><strong id="modal-amt-cadangan">-</strong></div>
                <div class="pt-1.5 border-t border-gray-200 dark:border-gray-700 flex justify-between text-emerald-600 dark:text-emerald-400">
                    <span class="font-bold">Total Diposting:</span><strong id="modal-amt-total" class="text-sm">-</strong>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="post-shu-tanggal" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Tanggal Jurnal</label>
                    <input type="date" id="post-shu-tanggal" required class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs">
                </div>
                <div>
                    <label for="post-shu-pengurus-basis" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Dasar Pengurus & Pengawas</label>
                    <select id="post-shu-pengurus-basis" onchange="updatePostModalPreview()" class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs">
                        <option value="pool">Alokasi Pool</option>
                        <option value="configured">Total Rincian Terkonfigurasi</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="post-shu-debit-acc" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Akun Debit (Sumber SHU / Laba)</label>
                <select id="post-shu-debit-acc" required class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs"></select>
            </div>
            <div>
                <label for="post-shu-credit-anggota" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Akun Kredit SHU Anggota</label>
                <select id="post-shu-credit-anggota" required class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs"></select>
            </div>
            <div>
                <label for="post-shu-credit-pengurus" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Akun Kredit SHU Pengurus & Pengawas</label>
                <select id="post-shu-credit-pengurus" required class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs"></select>
            </div>
            <div>
                <label for="post-shu-credit-cadangan" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Akun Kredit Cadangan</label>
                <select id="post-shu-credit-cadangan" required class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs"></select>
            </div>
            <div>
                <label for="post-shu-keterangan" class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Keterangan</label>
                <textarea id="post-shu-keterangan" rows="2" required class="w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closePostShuModal()" class="px-4 py-2 rounded-lg border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 font-bold hover:bg-gray-50 dark:hover:bg-gray-800">Batal</button>
                <button type="submit" id="btn-submit-post-shu" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-700 shadow-sm">Posting Jurnal</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Detail Snapshot Riwayat SHU -->
<div id="shu-history-modal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeHistoryDetailModal()"></div>
    <div class="relative w-full max-w-3xl max-h-[90vh] bg-white dark:bg-gray-900 rounded-2xl shadow-2xl overflow-hidden flex flex-col animate-modalIn">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between">
            <div>
                <h3 id="hist-modal-title" class="text-base font-bold text-gray-900 dark:text-white">Detail Riwayat Pembagian SHU</h3>
                <p id="hist-modal-subtitle" class="text-[11px] text-gray-400 mt-0.5">-</p>
            </div>
            <button type="button" onclick="closeHistoryDetailModal()" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-400">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div id="hist-modal-body" class="flex-1 overflow-y-auto p-6 space-y-5 text-xs"></div>
    </div>
</div>

<!-- Modal Konfirmasi Pembatalan Posting SHU -->
<div id="cancel-shu-modal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4">
    <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeCancelShuModal()"></div>
    <div class="relative w-full max-w-md bg-white dark:bg-gray-900 rounded-2xl shadow-2xl overflow-hidden animate-modalIn">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between">
            <div class="flex items-center gap-2 text-red-600 dark:text-red-400">
                <i class="bi bi-exclamation-triangle-fill text-lg"></i>
                <h3 class="text-base font-bold">Batalkan Posting SHU</h3>
            </div>
            <button type="button" onclick="closeCancelShuModal()" class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-400">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="p-6 space-y-4 text-xs">
            <p id="cancel-shu-message" class="text-gray-600 dark:text-gray-300 leading-relaxed">-</p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeCancelShuModal()" class="px-4 py-2 rounded-lg border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 font-bold hover:bg-gray-50 dark:hover:bg-gray-800">Tidak</button>
                <button type="button" id="btn-confirm-cancel-shu" onclick="confirmCancelShuJournal()" class="px-4 py-2 rounded-lg bg-red-600 text-white font-bold hover:bg-red-700 shadow-sm">Ya, Batalkan Posting</button>
            </div>
        </div>
    </div>
</div>

<?php
if (!isset($_SERVER['HTTP_X_SPA_REQUEST'])) {
    require_once __DIR__ . '/../views/footer.php';
}
?>
