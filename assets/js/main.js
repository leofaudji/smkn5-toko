// =================================================================================
// APLIKASI KEUANGAN - SINGLE PAGE APPLICATION (SPA) CORE
// =================================================================================

// --- CSRF Protection Interceptor ---
(function() {
    const originalFetch = window.fetch;
    window.fetch = async (...args) => {
        let [resource, config] = args;
        
        // Cek jika config ada dan metode bukan GET (case insensitive)
        const method = config?.method?.toUpperCase() || 'GET';
        
        if (method !== 'GET') {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (csrfToken) {
                if (!config) config = {};
                if (!config.headers) config.headers = {};
                
                // Tambahkan header CSRF
                if (config.headers instanceof Headers) {
                    config.headers.set('X-CSRF-TOKEN', csrfToken);
                } else {
                    config.headers['X-CSRF-TOKEN'] = csrfToken;
                }
            }
        }
        
        return originalFetch(resource, config);
    };
})();
/**
 * Displays a toast notification.
 * @param {string} message The message to display.
 * @param {string} type The type of toast: 'success', 'error', or 'info'.
 * @param {string|null} title Optional title for the toast.
 */
function showToast(message, type = 'success', title = null) {
    const toastContainer = document.getElementById('toast-container');
    if (!toastContainer) return;

    const toastId = 'toast-' + Date.now();
    let toastIcon, defaultTitle, colors;

    switch (type) {
        case 'error':
            colors = {
                bg: 'bg-red-50 dark:bg-red-800/20',
                text: 'text-red-800 dark:text-red-200',
                icon: 'text-red-500',
                border: 'border-red-200 dark:border-red-700'
            };
            toastIcon = '<i class="bi bi-x-circle-fill"></i>';
            defaultTitle = 'Error';
            break;
        case 'info':
            colors = {
                bg: 'bg-blue-50 dark:bg-blue-800/20',
                text: 'text-blue-800 dark:text-blue-200',
                icon: 'text-blue-500',
                border: 'border-blue-200 dark:border-blue-700'
            };
            toastIcon = '<i class="bi bi-bell-fill"></i>';
            defaultTitle = 'Notifikasi';
            break;
        case 'success':
        default:
            colors = {
                bg: 'bg-green-50 dark:bg-green-800/20',
                text: 'text-green-800 dark:text-green-200',
                icon: 'text-green-500',
                border: 'border-green-200 dark:border-green-700'
            };
            toastIcon = '<i class="bi bi-check-circle-fill"></i>';
            defaultTitle = 'Sukses';
            break;
    }

    const toastTitle = title || defaultTitle;

    const toastHTML = `
        <div id="${toastId}" class="max-w-lg w-full ${colors.bg} ${colors.border} shadow-lg rounded-lg pointer-events-auto ring-1 ring-black ring-opacity-5 overflow-hidden transition-transform transform translate-x-full">
            <div class="p-4">
                <div class="flex items-start">
                    <div class="flex-shrink-0 text-xl ${colors.icon}">
                        ${toastIcon}
                    </div>
                    <div class="ml-3 w-0 flex-1 pt-0.5">
                        <p class="text-sm font-medium text-gray-900 dark:text-white">${toastTitle}</p>
                        <p class="mt-1 text-sm ${colors.text}">${message}</p>
                    </div>
                    <div class="ml-4 flex-shrink-0 flex">
                        <button onclick="document.getElementById('${toastId}').remove()" class="inline-flex text-gray-400 hover:text-gray-500 focus:outline-none">
                            <i class="bi bi-x"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;

    toastContainer.insertAdjacentHTML('beforeend', toastHTML);
    const toastElement = document.getElementById(toastId);
    
    // Animate in
    setTimeout(() => {
        toastElement.classList.remove('translate-x-full');
        toastElement.classList.add('translate-x-0');
    }, 100);

    // Auto-hide
    setTimeout(() => {
        if (toastElement) toastElement.remove();
    }, 8000);
}

/**
 * Formats a number into standard Rupiah string.
 * @param {number|string} value The number to format.
 * @returns {string} The formatted string (e.g. "Rp 1.000.000")
 */
function formatRupiah(value) {
    const num = parseFloat(value);
    if (isNaN(num)) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', { 
        style: 'currency', 
        currency: 'IDR', 
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(num);
}

/**
 * Prints a PDF report using a POST request with CSRF token.
 * Automatically handles the creation of a temporary form and submission to a new tab.
 * @param {Object} params The parameters to send to the PDF generator.
 */
function printPdf(params) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = `${basePath}/api/pdf`;
    form.target = '_blank';

    // Add CSRF token from meta tag
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (csrfToken) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'csrf_token';
        input.value = csrfToken;
        form.appendChild(input);
    }

    // Add other parameters
    for (const key in params) {
        if (params.hasOwnProperty(key)) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = params[key];
            form.appendChild(input);
        }
    }

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

/**
 * Formats a number into accounting-style currency string.
 * Negative numbers are shown in red and parentheses.
 * @param {number} value The number to format.
 * @returns {string} The formatted HTML string.
 */
function formatCurrencyAccounting(value) {
    const formatter = new Intl.NumberFormat('id-ID', { 
        style: 'decimal', // Use decimal to avoid currency symbol inside parentheses
        minimumFractionDigits: 0 
    });

    if (value < 0) {
        return `<span class="text-danger">(Rp ${formatter.format(Math.abs(value))})</span>`;
    } else if (value > 0) {
        return `Rp ${formatter.format(value)}`;
    } else {
        return `Rp 0`;
    }
}

/**
 * Updates the active link in the sidebar based on the current URL.
 * @param {string} path The path of the page being navigated to.
 */
function updateActiveSidebarLink(path) {
    const sidebarLinks = document.querySelectorAll('#sidebar a');
    const cleanCurrentPath = path.length > 1 ? path.replace(/\/$/, "") : path;

    sidebarLinks.forEach(link => {
        const linkPath = new URL(link.href).pathname;
        const cleanLinkPath = linkPath.length > 1 ? linkPath.replace(/\/$/, "") : linkPath;

        // Reset all links first
        link.classList.remove('bg-primary-50', 'dark:bg-gray-800', 'text-primary', 'font-semibold', 'shadow-sm');
        const parentCollapseTrigger = link.closest('[data-controller="collapse"]')?.querySelector('button');
        if (parentCollapseTrigger) {
            parentCollapseTrigger.classList.remove('text-primary', 'font-semibold');
        }

        if (cleanLinkPath === cleanCurrentPath) {
            // Style the active link
            link.classList.add('bg-primary-50', 'dark:bg-gray-800', 'text-primary', 'font-semibold', 'shadow-sm');

            // Check if it's inside a collapsible menu
            const parentCollapseContent = link.closest('.collapse-content');
            if (parentCollapseContent) {
                // Show the content
                parentCollapseContent.classList.remove('hidden');
                
                // Style the trigger button
                const triggerButton = parentCollapseContent.previousElementSibling;
                if (triggerButton) {
                    triggerButton.classList.add('text-primary', 'font-semibold');
                    const icon = triggerButton.querySelector('.bi-chevron-down');
                    if (icon) icon.classList.add('rotate-180');
                }
            }
        }
    });
}

/**
 * Main navigation function for the SPA.
 * Fetches page content and injects it into the main content area.
 * @param {string} url The URL to navigate to.
 * @param {boolean} pushState Whether to push a new state to the browser history.
 */
async function navigate(url, pushState = true) {
    const mainContent = document.getElementById('main-content');
    const loadingBar = document.getElementById('spa-loading-bar');
    if (!mainContent) return;

    // --- Start Loading (Not implemented in Tailwind version, can be added) ---
    if (loadingBar) {
        loadingBar.classList.remove('is-finished'); // Reset state
        loadingBar.classList.add('is-loading');
    }

    // 1. Mulai animasi fade-out
    mainContent.classList.add('is-transitioning');

    // 2. Tunggu animasi fade-out selesai (durasi harus cocok dengan CSS)
    await new Promise(resolve => setTimeout(resolve, 200));

    try {
        const response = await fetch(url, {
            headers: {
                'X-SPA-Request': 'true'
            }
        });

        // --- Finish Loading ---
        if (loadingBar) {
            loadingBar.classList.add('is-finished');
        }

        if (!response.ok) {
            throw new Error(`Server responded with status ${response.status}`);
        }

        const html = await response.text();

        if (pushState) {
            history.pushState({ path: url }, '', url);
        }

        // 3. Ganti konten saat tidak terlihat
        mainContent.innerHTML = html;
        const pageTitle = document.querySelector('#main-content .h2, #main-content h1')?.textContent || 'Dashboard';
        document.getElementById('page-title').textContent = pageTitle;
        updateActiveSidebarLink(new URL(url).pathname);
        
        // 4. Mulai animasi fade-in
        mainContent.classList.remove('is-transitioning');


        runPageScripts(new URL(url).pathname); // Run scripts for the new page
        if (typeof window.initSearchableSelects === 'function') {
            setTimeout(() => window.initSearchableSelects(mainContent), 80);
        }

        // Handle hash for scrolling to a specific item
        const hash = new URL(url).hash;
        if (hash) { 
            // Use a small timeout to ensure the element is rendered by the page script
            setTimeout(() => {
                const element = document.querySelector(hash);
                if (element) {
                    element.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    // Add a temporary highlight effect
                    element.classList.add('highlight-item');
                    setTimeout(() => element.classList.remove('highlight-item'), 3000);
                }
            }, 300); // 300ms delay should be enough
        } 
    } catch (error) {
        console.error('Navigation error:', error);
        let errorMessage = 'Gagal memuat halaman. Silakan coba lagi.';
        if (error.message.includes('403')) {
            errorMessage = 'Akses Ditolak. Anda tidak memiliki izin untuk mengakses halaman ini.';
        } else if (error.message.includes('404')) {
            errorMessage = 'Halaman tidak ditemukan. Halaman yang Anda cari tidak ada atau telah dipindahkan.';
        }
        mainContent.innerHTML = `<div class="alert alert-danger m-3">${errorMessage}</div>`;
        // Tampilkan juga pesan error dengan fade-in
        mainContent.classList.remove('is-transitioning');
    } finally {
        // Hide the loading bar after a short delay to let the 'finished' animation complete
        if (loadingBar) {
            setTimeout(() => {
                loadingBar.classList.remove('is-loading');
                loadingBar.classList.remove('is-finished');
            }, 500); // 500ms delay
        }
    }
}

/**
 * A client-side router to run page-specific JavaScript after content is loaded.
 * @param {string} path The current page's path.
 */
function runPageScripts(path) {
    // Normalisasi path untuk mencocokkan rute, menghapus base path dan query string.
    const cleanPath = path.replace(basePath, '').split('?')[0].replace(/\/$/, "") || '/';

    if (cleanPath === '/dashboard') {
        loadScript(`${basePath}/assets/js/dashboard.js`)
            .then(() => initDashboardPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/transaksi') {
        loadScript(`${basePath}/assets/js/transaksi.js`)
            .then(() => initTransaksiPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/wajib-belanja') {
        loadScript(`${basePath}/assets/js/wajib_belanja.js`)
            .then(() => initWajibBelanjaPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-wb-tahunan') {
        loadScript(`${basePath}/assets/js/laporan_wb_tahunan.js`)
            .then(() => initLaporanWbTahunanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/entri-jurnal') {
        loadScript(`${basePath}/assets/js/entri_jurnal.js`)
            .then(() => initEntriJurnalPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/coa') {
        loadScript(`${basePath}/assets/js/coa.js`)
            .then(() => initCoaPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/saldo-awal') {
        loadScript(`${basePath}/assets/js/saldoawal.js`)
            .then(() => initSaldoAwalPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan') {
        loadScript(`${basePath}/assets/js/laporan.js`)
            .then(() => initLaporanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-harian') {
        loadScript(`${basePath}/assets/js/laporan_harian.js`)
            .then(() => initLaporanHarianPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-stok') {
        loadScript(`${basePath}/assets/js/laporan_stok.js`)
            .then(() => initLaporanStokPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/buku-besar') {
        loadScript(`${basePath}/assets/js/buku_besar.js`)
            .then(() => initBukuBesarPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/settings') {
        loadScript(`${basePath}/assets/js/settings.js`)
            .then(() => initSettingsPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/my-profile/change-password') {
        loadScript(`${basePath}/assets/js/myprofile.js`)
            .then(() => initMyProfilePage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/daftar-jurnal') {
        loadScript(`${basePath}/assets/js/daftar_jurnal.js`)
            .then(() => initDaftarJurnalPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/konsinyasi') {
        loadScript(`${basePath}/assets/js/konsinyasi.js`)
            .then(() => initKonsinyasiPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/pelunasan-konsinyasi') {
        loadScript(`${basePath}/assets/js/pelunasan_konsinyasi.js?v=${Date.now()}`)
            .then(() => initPelunasanKonsinyasiPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/transaksi-berulang') {
        loadScript(`${basePath}/assets/js/transaksi_berulang.js`)
            .then(() => initTransaksiBerulangPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-laba-ditahan') {
        loadScript(`${basePath}/assets/js/laporan_laba_ditahan.js`)
            .then(() => initLaporanLabaDitahanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/tutup-buku') {
        loadScript(`${basePath}/assets/js/tutupbuku.js`)
            .then(() => initTutupBukuPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/analisis-rasio') {
        loadScript(`${basePath}/assets/js/analisis_rasio.js`)
            .then(() => initAnalisisRasioPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/analisis-stok-reorder') {
        loadScript(`${basePath}/assets/js/analisis_stok_reorder.js`)
            .then(() => typeof initAnalisisStokReorderPage === 'function' ? initAnalisisStokReorderPage() : null)
            .catch(err => console.error(err));
    } else if (cleanPath === '/activity-log') {
        loadScript(`${basePath}/assets/js/activity_log.js`)
            .then(() => initActivityLogPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/changelog') {
        loadScript(`${basePath}/assets/js/changelog.js`)
            .then(() => initChangelogPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/anggaran') {
        loadScript(`${basePath}/assets/js/anggaran.js`)
            .then(() => initAnggaranPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/users') {
        loadScript(`${basePath}/assets/js/users.js`)
            .then(() => initUsersPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-pertumbuhan-laba') {
        loadScript(`${basePath}/assets/js/laporan_pertumbuhan_laba.js`)
            .then(() => initLaporanPertumbuhanLabaPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-pertumbuhan-laba-sales') {
        loadScript(`${basePath}/assets/js/laporan_pertumbuhan_laba_sales.js`)
            .then(() => initLaporanPertumbuhanLabaSalesPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/histori-rekonsiliasi') {
        loadScript(`${basePath}/assets/js/histori_rekonsiliasi.js`)
            .then(() => initHistoriRekonsiliasiPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/rekonsiliasi-bank') {
        loadScript(`${basePath}/assets/js/rekonsiliasi_bank.js`)
            .then(() => initRekonsiliasiBankPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/aset-tetap') {
        loadScript(`${basePath}/assets/js/aset_tetap.js`)
            .then(() => initAsetTetapPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/pembelian') {
        loadScript(`${basePath}/assets/js/pembelian.js`)
            .then(() => initPembelianPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/stok') {
        loadScript(`${basePath}/assets/js/stok.js`)
            .then(() => initStokPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/stok-opname') {
        loadScript(`${basePath}/assets/js/stok_opname.js`)
            .then(() => initStokOpnamePage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-kartu-stok') {
        loadScript(`${basePath}/assets/js/laporan_kartu_stok.js`)
            .then(() => initLaporanKartuStokPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-persediaan') {
        loadScript(`${basePath}/assets/js/laporan_persediaan.js`)
            .then(() => initLaporanPersediaanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-pertumbuhan-persediaan') {
        loadScript(`${basePath}/assets/js/laporan_pertumbuhan_persediaan.js`)
            .then(() => initLaporanPertumbuhanPersediaanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-penjualan-item') {
        loadScript(`${basePath}/assets/js/laporan_penjualan_item.js`)
            .then(() => initLaporanPenjualanItemPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-margin-kategori') {
        loadScript(`${basePath}/assets/js/laporan_margin_kategori.js`)
            .then(() => initLaporanMarginKategoriPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-kesehatan-bank') {
        loadScript(`${basePath}/assets/js/laporan_kesehatan_bank.js`)
            .then(() => initLaporanKesehatanBankPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-penjualan') {
        loadScript(`${basePath}/assets/js/laporan_penjualan.js`)
            .then(() => initLaporanPenjualanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-pembelian') {
        loadScript(`${basePath}/assets/js/laporan_pembelian.js`)
            .then(() => initLaporanPembelianPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/laporan-piutang') {
        loadScript(`${basePath}/assets/js/laporan_piutang.js`)
            .then(() => initLaporanPiutangPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/audit-saldo') {
        loadScript(`${basePath}/assets/js/audit_saldo.js`)
            .then(() => initAuditSaldoPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/audit-transaksi') {
        loadScript(`${basePath}/assets/js/audit_transaksi.js`)
            .then(() => initAuditTransaksiPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/leaderboard') {
        loadScript(`${basePath}/assets/js/leaderboard.js`)
            .then(() => typeof initLeaderboardPage === 'function' ? initLeaderboardPage() : loadLeaderboard())
            .catch(err => console.error(err));
    } else if (cleanPath === '/pembagian-shu') {
        loadScript(`${basePath}/assets/js/pembagian_shu.js`)
            .then(() => typeof initPembagianShuPage === 'function' ? initPembagianShuPage() : loadPembagianShu())
            .catch(err => console.error(err));
    } else if (cleanPath === '/penjualan') {
        loadScript(`${basePath}/assets/js/penjualan.js`)
            .then(() => initPenjualanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/neraca-saldo') {
        loadScript(`${basePath}/assets/js/neraca_saldo.js`)
            .then(() => initNeracaSaldoPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/roles') {
        loadScript(`${basePath}/assets/js/roles.js`)
            .then(() => initRolesPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/anggota' || cleanPath === '/anggota') {
        loadScript(`${basePath}/assets/js/ksp/anggota.js`)
            .then(() => initAnggotaPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/simpanan') {
        loadScript(`${basePath}/assets/js/ksp/simpanan.js`)
            .then(() => initSimpananPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/laporan-simpanan') {
        loadScript(`${basePath}/assets/js/ksp/laporan_simpanan.js`)
            .then(() => initLaporanSimpananPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/pinjaman') {
        loadScript(`${basePath}/assets/js/ksp/pinjaman.js`)
            .then(() => initPinjamanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/laporan-nominatif') {
        loadScript(`${basePath}/assets/js/ksp/laporan_nominatif.js`)
            .then(() => initLaporanNominatifPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/pengaturan') {
        loadScript(`${basePath}/assets/js/ksp/pengaturan.js`)
            .then(() => initPengaturanKspPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/penarikan') {
        loadScript(`${basePath}/assets/js/ksp/penarikan.js`)
            .then(() => initPenarikanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/generate-qr') {
        loadScript(`${basePath}/assets/js/ksp/generate_qr.js`)
            .then(() => initGenerateQrPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/simulasi') {
        loadScript(`${basePath}/assets/js/ksp/simulasi.js`)
            .then(() => initSimulasiPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/pengumuman') {
        loadScript(`${basePath}/assets/js/ksp/pengumuman.js`)
            .then(() => initPengumumanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/laporan-pinjaman') {
        loadScript(`${basePath}/assets/js/ksp/laporan_pinjaman.js`)
            .then(() => initLaporanPinjamanPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/statistik') {
        loadScript(`${basePath}/assets/js/ksp/statistik.js`)
            .then(() => initStatistikKspPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/poin-anggota') {
        loadScript(`${basePath}/assets/js/ksp/poin_anggota.js`)
            .then(() => initPoinAnggotaPage())
            .catch(err => console.error(err));
    } else if (cleanPath === '/ksp/menu') {
        initKspMenuPage();
    } else if (cleanPath === '/buku-panduan') {
        loadScript(`${basePath}/assets/js/buku_panduan.js`)
            .then(() => initBukuPanduanPage())
            .catch(err => console.error(err));
    }
}

/**
 * Loads a script dynamically and returns a promise that resolves when it's loaded.
 * @param {string} src The source URL of the script.
 * @returns {Promise<void>}
 */
function loadScript(src) {
    return new Promise((resolve, reject) => {
        const versionedSrc = window.jsVersion ? `${src}?v=${window.jsVersion}` : src;
        
        // Check if the script is already loaded
        if (document.querySelector(`script[ol-src="${src}"]`)) {
            resolve();
            return;
        }
        const script = document.createElement('script');
        script.src = versionedSrc;
        script.setAttribute('ol-src', src); // Original source for future detection
        script.onload = () => resolve();
        script.onerror = () => reject(new Error(`Failed to load script: ${src}`));
        document.body.appendChild(script);
    });
}


// =================================================================================
// PAGE-SPECIFIC INITIALIZATION FUNCTIONS
// =================================================================================

function initKategoriPage() {
    console.log("Halaman Kategori diinisialisasi. (Belum diimplementasikan)");
}

/**
 * Calculates time since a given date.
 * @param {Date} date The date to compare against.
 * @returns {string} A human-readable string like "5 menit lalu".
 */
function formatDate(dateString) {
    if (!dateString || dateString.startsWith('0000')) return '';
    try {
        const date = new Date(dateString);
        // Check if the date is valid
        if (isNaN(date.getTime())) {
            return dateString; // Return original string if invalid
        }
        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0'); // Months are 0-indexed
        const year = date.getFullYear();
        return `${day}-${month}-${year}`;
    } catch (e) {
        return dateString; // Return original string on error
    }
}

/**
 * Formats a date string into standard datetime format (DD-MM-YYYY HH:mm).
 * @param {string} dateString The date/datetime string to format.
 * @returns {string} The formatted datetime string.
 */
function formatDateTime(dateString) {
    if (!dateString || dateString.startsWith('0000')) return '';
    try {
        const date = new Date(dateString);
        if (isNaN(date.getTime())) {
            return dateString;
        }
        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = date.getFullYear();
        const hours = String(date.getHours()).padStart(2, '0');
        const minutes = String(date.getMinutes()).padStart(2, '0');
        return `${day}-${month}-${year} ${hours}:${minutes}`;
    } catch (e) {
        return dateString;
    }
}

function timeSince(date) {
    const seconds = Math.floor((new Date() - new Date(date)) / 1000);
    let interval = seconds / 31536000;
    if (interval > 1) return Math.floor(interval) + " tahun lalu";
    interval = seconds / 2592000;
    if (interval > 1) return Math.floor(interval) + " bulan lalu";
    interval = seconds / 86400;
    if (interval > 1) return Math.floor(interval) + " hari lalu";
    interval = seconds / 3600;
    if (interval > 1) return Math.floor(interval) + " jam lalu";
    interval = seconds / 60;
    if (interval > 1) return Math.floor(interval) + " menit lalu";
    return "Baru saja";
}

function initKspMenuPage() {
    checkAdminNotifications();
}

/**
 * Fetches pending request counts and updates sidebar badges.
 */
async function checkAdminNotifications() {
    // Jangan jalankan jika di halaman member atau login
    if (window.location.pathname.includes('/member/') || window.location.pathname.includes('/login')) return;

    try {
        const response = await fetch(`${basePath}/api/ksp/notifications`);
        const json = await response.json();
        
        if (json.success) {
            updateSidebarBadge('/ksp/pinjaman', json.data.pinjaman);
            updateSidebarBadge('/ksp/penarikan', json.data.penarikan);
            
            // Update Parent Badge (Simpan Pinjam)
            const totalSimpanPinjam = (json.data.pinjaman || 0) + (json.data.penarikan || 0);
            updateParentSidebarBadge('/ksp/pinjaman', totalSimpanPinjam);

            // Update KSP Grid Menu Badges
            updateKspGridBadge('/ksp/pinjaman', json.data.pinjaman, json.data.pinjaman_details);
            updateKspGridBadge('/ksp/penarikan', json.data.penarikan, json.data.penarikan_details);
        }
    } catch (e) {
        console.error('Gagal memuat notifikasi sidebar', e);
    }
}

function updateSidebarBadge(urlPart, count) {
    const links = document.querySelectorAll(`#sidebar a[href*="${urlPart}"]`);
    links.forEach(link => {
        const existingBadge = link.querySelector('.sidebar-badge');
        if (existingBadge) existingBadge.remove();

        if (count > 0) {
            const badge = document.createElement('span');
            badge.className = 'sidebar-badge ml-auto inline-flex items-center justify-center px-2 py-0.5 text-xs font-bold leading-none text-white bg-red-600 rounded-full animate-badge-blink';
            badge.textContent = count;
            link.appendChild(badge);
        }
    });
}

function updateParentSidebarBadge(childUrlPart, count) {
    const childLinks = document.querySelectorAll(`#sidebar a[href*="${childUrlPart}"]`);
    childLinks.forEach(childLink => {
        const parentContent = childLink.closest('.collapse-content');
        if (parentContent) {
            const parentTrigger = parentContent.previousElementSibling;
            if (parentTrigger) {
                const existingBadge = parentTrigger.querySelector('.sidebar-badge');
                if (existingBadge) existingBadge.remove();

                if (count > 0) {
                    const badge = document.createElement('span');
                    badge.className = 'sidebar-badge ml-auto mr-2 inline-flex items-center justify-center px-2 py-0.5 text-xs font-bold leading-none text-white bg-red-600 rounded-full animate-badge-blink';
                    badge.textContent = count;
                    
                    const chevron = parentTrigger.querySelector('.bi-chevron-down');
                    if (chevron) {
                        parentTrigger.insertBefore(badge, chevron);
                    } else {
                        parentTrigger.appendChild(badge);
                    }
                }
            }
        }
    });
}

function updateKspGridBadge(urlPart, count, details = []) {
    const badges = document.querySelectorAll(`.ksp-menu-badge[data-url="${urlPart}"]`);
    badges.forEach(badge => {
        if (count > 0) {
            badge.textContent = count;
            badge.classList.remove('hidden');
            
            // Populate dropdown if exists
            const dropdown = document.querySelector(`.ksp-dropdown[data-url="${urlPart}"]`);
            if (dropdown) {
                const content = dropdown.querySelector('.ksp-dropdown-content');
                if (content) {
                    if (details && details.length > 0) {
                        content.innerHTML = details.map(item => {
                            let text = '';
                            let subtext = '';
                            if (item.nomor_pinjaman) { // Pinjaman
                                text = item.nama_lengkap;
                                subtext = `Pengajuan: ${item.nomor_pinjaman}`;
                            } else { // Penarikan
                                text = item.nama_lengkap;
                                subtext = `Penarikan: ${formatRupiah(item.jumlah)}`;
                            }
                            return `
                                <div class="px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700 border-b border-gray-100 dark:border-gray-700 last:border-0 cursor-pointer transition-colors" onclick="navigate('${basePath}${urlPart}')">
                                    <div class="font-semibold text-gray-800 dark:text-gray-200 text-sm">${text}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">${subtext}</div>
                                </div>
                            `;
                        }).join('');
                    } else {
                        content.innerHTML = '<div class="p-3 text-center text-gray-500 text-xs">Tidak ada detail.</div>';
                    }
                }
            }
        } else {
            badge.classList.add('hidden');
        }
    });
}

window.toggleBadgeDropdown = function(event, element) {
    event.preventDefault();
    event.stopPropagation();
    
    const url = element.getAttribute('data-url');
    const dropdown = document.querySelector(`.ksp-dropdown[data-url="${url}"]`);
    
    // Close other dropdowns
    document.querySelectorAll('.ksp-dropdown').forEach(d => {
        if (d !== dropdown) d.classList.add('hidden');
    });

    if (dropdown) {
        dropdown.classList.toggle('hidden');
    }
}

// Close dropdowns when clicking outside
document.addEventListener('click', function(event) {
    if (!event.target.closest('.ksp-menu-badge') && !event.target.closest('.ksp-dropdown')) {
        document.querySelectorAll('.ksp-dropdown').forEach(d => d.classList.add('hidden'));
    }
});

// =================================================================================
// GLOBAL INITIALIZATION
// =================================================================================

document.addEventListener('DOMContentLoaded', function () {
    // Sidebar logic is now handled by inline `onclick="toggleSidebar()"` in header.php
    // and the `toggleSidebar` function in footer.php

    // --- Theme Switcher ---
    const themeSwitcher = document.getElementById('theme-switcher');
    if (themeSwitcher) {
        const themeText = document.getElementById('theme-switcher-text');
        const htmlEl = document.documentElement;

        // Function to set the switcher state
        const setSwitcherState = (theme) => {
            if (theme === 'dark') {
                themeText.textContent = 'Mode Terang';
            } else {
                themeText.textContent = 'Mode Gelap';
            }
        };

        // Apply saved theme on load
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme) {
            htmlEl.classList.toggle('dark', savedTheme === 'dark');
            setSwitcherState(savedTheme);
        } else {
            // Set initial state based on default
            const currentTheme = htmlEl.classList.contains('dark') ? 'dark' : 'light';
            setSwitcherState(currentTheme);
        }

        themeSwitcher.addEventListener('click', (e) => {
            e.preventDefault();
            const isDark = htmlEl.classList.toggle('dark');
            const newTheme = isDark ? 'dark' : 'light';
            localStorage.setItem('theme', newTheme);
            setSwitcherState(newTheme);
        });
    }
    // --- Panic Button Logic ---
    const panicButton = document.getElementById('panic-button');
    if (panicButton) {
        let holdTimeout;
        const originalButtonHtml = panicButton.innerHTML;

        const startHold = (e) => {
            e.preventDefault();
            // Prevent action if button is already processing
            if (panicButton.disabled) return;

            panicButton.classList.add('is-holding');

            holdTimeout = setTimeout(async () => {
                panicButton.disabled = true;
                panicButton.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Mengirim...`;

                try {
                    const response = await fetch(`${basePath}/api/panic`, { method: 'POST' });
                    const result = await response.json();

                    if (!response.ok) {
                        throw new Error(result.message || 'Server error');
                    }

                    showToast(result.message, 'success');
                    panicButton.classList.remove('btn-danger');
                    panicButton.classList.add('btn-success');
                    panicButton.innerHTML = `<i class="bi bi-check-circle-fill"></i> Terkirim`;

                } catch (error) {
                    // Use error.message if available from the thrown error
                    showToast(error.message || 'Gagal mengirim sinyal darurat.', 'error');
                    panicButton.innerHTML = `<i class="bi bi-x-circle-fill"></i> Gagal`;
                } finally {
                    // Reset button to original state after a few seconds
                    setTimeout(() => {
                        panicButton.classList.remove('is-holding', 'btn-success');
                        panicButton.classList.add('btn-danger');
                        panicButton.innerHTML = originalButtonHtml;
                        panicButton.disabled = false;
                    }, 5000); // Reset after 5 seconds
                }
            }, 3000); // 3 seconds
        };

        const cancelHold = () => {
            if (panicButton.disabled) return;
            clearTimeout(holdTimeout);
            panicButton.classList.remove('is-holding');
        };

        panicButton.addEventListener('mousedown', startHold);
        panicButton.addEventListener('touchstart', startHold, { passive: false });
        panicButton.addEventListener('mouseup', cancelHold);
        panicButton.addEventListener('mouseleave', cancelHold);
        panicButton.addEventListener('touchend', cancelHold);
    }

    // --- Live Clock in Header ---
    const clockElement = document.getElementById('live-clock');
    if (clockElement) {
        const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        function updateLiveClock() {
            const now = new Date();
            const dayName = days[now.getDay()];
            const day = now.getDate().toString().padStart(2, '0');
            const monthName = months[now.getMonth()];
            const year = now.getFullYear();
            const hours = now.getHours().toString().padStart(2, '0');
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const seconds = now.getSeconds().toString().padStart(2, '0');

            clockElement.textContent = `${dayName}, ${day} ${monthName} ${year} ${hours}:${minutes}:${seconds}`;
        }

        updateLiveClock(); // Initial call
        setInterval(updateLiveClock, 1000); // Update every second
    }

    // --- SPA Navigation Listeners ---
    // Intercept clicks on internal links
    document.body.addEventListener('click', e => {
        const link = e.target.closest('a');
        // Check if it's an internal, navigable link that doesn't open a new tab or has the 'data-spa-ignore' attribute
        if (link && link.href && link.target !== '_blank' && new URL(link.href).origin === window.location.origin && link.getAttribute('data-spa-ignore') === null) {
            e.preventDefault();
            if (new URL(link.href).pathname !== window.location.pathname) {
                navigate(link.href);
            }
        }
    });

    // Handle browser back/forward buttons
    window.addEventListener('popstate', e => {
        if (e.state && e.state.path) {
            navigate(e.state.path, false); // false = don't push a new state
        }
    });

    // --- Initial Page Load ---
    updateActiveSidebarLink(window.location.pathname);
    runPageScripts(window.location.pathname);
    
    // --- Check Notifications ---
    checkAdminNotifications();

    // --- Initialize Global Components ---
    initRecurringModal();
});

// --- Global Theme Color Picker Logic ---
document.addEventListener('DOMContentLoaded', function() {
    const savedColor = localStorage.getItem('theme_color');
    const colorPicker = document.getElementById('theme-color-picker');

    const applyThemeColor = (color) => {
        if (!color) return;
        document.documentElement.style.setProperty('--theme-color', color);
    };

    if (savedColor) {
        applyThemeColor(savedColor);
        if (colorPicker) {
            colorPicker.value = savedColor;
        }
    }

    if (colorPicker) {
        colorPicker.addEventListener('input', (e) => {
            applyThemeColor(e.target.value);
            localStorage.setItem('theme_color', e.target.value);
        });
    }
});
// --- Recurring Modal Logic (Global) ---
function initRecurringModal() {
    const saveBtn = document.getElementById('save-recurring-template-btn');
    const form = document.getElementById('recurring-form');
    if (!saveBtn || !form) return;

    saveBtn.addEventListener('click', async () => {
        const response = await fetch(`${basePath}/api/recurring`, { method: 'POST', body: new FormData(form) });
        const result = await response.json();
        showToast(result.message, result.status === 'success' ? 'success' : 'error');
        if (result.status === 'success') closeModal('recurringModal');
    });
}

function openRecurringModal(type, data, existingTemplate = null) {
    const recurringForm = document.getElementById('recurring-form');
    const startDateEl = document.getElementById('recurring-start-date');
    const endDateEl = document.getElementById('recurring-end-date');

    if (!recurringForm || !startDateEl || !endDateEl) return;

    recurringForm.reset();
    document.getElementById('recurring-template-type').value = type;
    document.getElementById('recurring-template-data').value = JSON.stringify(data);

    // Ambil instance flatpickr yang sudah diinisialisasi di footer.php
    const startDatePicker = startDateEl._flatpickr;
    const endDatePicker = endDateEl._flatpickr;

    if (existingTemplate) {
        document.getElementById('recurringModalLabel').textContent = 'Edit Jadwal Berulang';
        document.getElementById('recurring-id').value = existingTemplate.id;
        document.getElementById('recurring-name').value = existingTemplate.name;
        document.getElementById('recurring-frequency-interval').value = existingTemplate.frequency_interval;
        document.getElementById('recurring-frequency-unit').value = existingTemplate.frequency_unit;
        if (startDatePicker) startDatePicker.setDate(existingTemplate.start_date, true, "Y-m-d");
        if (endDatePicker && existingTemplate.end_date) endDatePicker.setDate(existingTemplate.end_date, true, "Y-m-d");
    } else {
        document.getElementById('recurringModalLabel').textContent = 'Atur Jadwal Berulang';
        document.getElementById('recurring-id').value = '';
        if (startDatePicker) startDatePicker.setDate(new Date(), true);
    }

    openModal('recurringModal');
}

/**
 * Renders pagination controls.
 * @param {HTMLElement} container The container element for the pagination.
 * @param {object|null} pagination The pagination object from the API.
 * @param {function} onPageClick The callback function to execute when a page link is clicked.
 */
function renderPagination(container, pagination, onPageClick) {
    if (!container) return;
    container.innerHTML = '';
    if (!pagination || pagination.total_pages <= 1) {
        const info = document.getElementById(container.id.replace('pagination', 'pagination-info'));
        if (info && pagination && pagination.total_records > 0) {
            info.textContent = `Menampilkan ${pagination.total_records} dari ${pagination.total_records} data.`;
        }
        return;
    }

    const { current_page, total_pages } = pagination;

    const createPageItem = (page, text, isDisabled = false, isActive = false) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.page = page;
        btn.setAttribute('data-spa-ignore', 'true');
        btn.innerHTML = text;
        if (isDisabled || isActive) {
            btn.disabled = true;
        }

        let baseClasses = 'flex items-center justify-center px-3 h-8 leading-tight transition-colors focus:outline-none';
        let stateClasses = '';
        if (isDisabled) {
            stateClasses = 'text-gray-400 bg-white border border-gray-300 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-500 cursor-not-allowed opacity-60';
        } else if (isActive) {
            stateClasses = 'text-white bg-primary border border-primary z-10 font-bold';
        } else {
            stateClasses = 'text-gray-600 bg-white border border-gray-300 hover:bg-gray-100 hover:text-gray-800 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white cursor-pointer';
        }
        btn.className = `${baseClasses} ${stateClasses}`;

        if (!isDisabled && !isActive && typeof onPageClick === 'function') {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                if (page && page !== current_page) {
                    onPageClick(page);
                }
            });
        }

        const li = document.createElement('li');
        li.appendChild(btn);
        return li;
    };

    const targetList = (container.tagName === 'UL') ? container : document.createElement('ul');
    targetList.className = 'inline-flex -space-x-px text-sm';

    const prevLi = createPageItem(current_page - 1, '<i class="bi bi-chevron-left text-xs mr-1"></i> Prev', current_page <= 1);
    prevLi.firstElementChild.classList.add('rounded-l-lg');
    targetList.appendChild(prevLi);

    const maxPagesToShow = 5;
    let startPage, endPage;
    if (total_pages <= maxPagesToShow) {
        startPage = 1; 
        endPage = total_pages;
    } else {
        const maxPagesBeforeCurrent = Math.floor(maxPagesToShow / 2);
        const maxPagesAfterCurrent = Math.ceil(maxPagesToShow / 2) - 1;
        if (current_page <= maxPagesBeforeCurrent) { 
            startPage = 1; 
            endPage = maxPagesToShow; 
        } else if (current_page + maxPagesAfterCurrent >= total_pages) { 
            startPage = total_pages - maxPagesToShow + 1; 
            endPage = total_pages; 
        } else { 
            startPage = current_page - maxPagesBeforeCurrent; 
            endPage = current_page + maxPagesAfterCurrent; 
        }
    }

    if (startPage > 1) {
        targetList.appendChild(createPageItem(1, '1'));
        if (startPage > 2) targetList.appendChild(createPageItem(0, '...', true));
    }

    for (let i = startPage; i <= endPage; i++) {
        targetList.appendChild(createPageItem(i, String(i), false, i === current_page));
    }

    if (endPage < total_pages) {
        if (endPage < total_pages - 1) targetList.appendChild(createPageItem(0, '...', true));
        targetList.appendChild(createPageItem(total_pages, String(total_pages)));
    }

    const nextLi = createPageItem(current_page + 1, 'Next <i class="bi bi-chevron-right text-xs ml-1"></i>', current_page >= total_pages);
    nextLi.firstElementChild.classList.add('rounded-r-lg');
    targetList.appendChild(nextLi);

    if (container !== targetList) {
        container.appendChild(targetList);
    }
}

function formatNumber(value) {
    if (typeof value !== 'number') return value;
    return new Intl.NumberFormat('id-ID').format(value);
}

/**
 * Inisialisasi otomatis Tom Select (dropdown auto-ketik) untuk <select> dengan >= 6 opsi
 * atau atribut data-searchable="true", sekaligus menjaga sinkronisasi saat opsi/value diubah via JS.
 */
window.initSearchableSelects = function (root = document) {
    if (typeof TomSelect === 'undefined' || !root) return;

    const selects = root.querySelectorAll('select');
    selects.forEach((select) => {
        if (
            select.tomselect ||
            select.dataset.noSearch === 'true' ||
            select.classList.contains('no-search') ||
            select.multiple ||
            select.offsetParent === null
        ) {
            return;
        }

        const shouldUpgrade = select.dataset.searchable === 'true' || select.options.length >= 10;
        if (!shouldUpgrade) return;

        try {
            const origHeight = select.offsetHeight;
            const ts = new TomSelect(select, {
                create: false,
                allowEmptyOption: true,
                closeAfterSelect: true,
                maxOptions: 300,
                placeholder: select.getAttribute('placeholder') || 'Ketik untuk mencari...',
                dropdownParent: 'body'
            });
            if (origHeight > 0 && ts.control) {
                ts.control.style.minHeight = origHeight + 'px';
                ts.control.style.height = origHeight + 'px';
                ts.control.style.paddingTop = '0';
                ts.control.style.paddingBottom = '0';
            }
        } catch (e) {
            console.warn('TomSelect init skipped:', e);
        }
    });
};

document.addEventListener('DOMContentLoaded', () => {
    setTimeout(() => window.initSearchableSelects(document), 200);
});