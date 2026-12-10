let currentShuTab = 'anggota';
let shuState = null;
let shuAccountsLoaded = false;

function initShuYearSelect() {
    const sel = document.getElementById('shu-tahun');
    if (!sel || sel.options.length > 0) return;
    const currentYear = new Date().getFullYear();
    for (let i = 0; i < 6; i++) {
        const y = currentYear - i;
        sel.add(new Option(y, y));
    }
    sel.value = currentYear;
}

function formatShuCurrency(amount) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format(amount || 0);
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

async function loadPembagianShu() {
    initShuYearSelect();
    const tahun = document.getElementById('shu-tahun')?.value || new Date().getFullYear();

    const tbodyAnggota = document.getElementById('tbody-shu-anggota');
    const tbodyPengurus = document.getElementById('tbody-shu-pengurus');
    if (tbodyAnggota) tbodyAnggota.innerHTML = '<tr><td colspan="6" class="py-12 text-center text-gray-400 text-xs">Memuat data pembagian SHU...</td></tr>';
    if (tbodyPengurus) tbodyPengurus.innerHTML = '<tr><td colspan="6" class="py-12 text-center text-gray-400 text-xs">Memuat data...</td></tr>';

    try {
        const res = await fetch(`${basePath}/api/pembagian-shu?action=get_data&tahun=${tahun}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Gagal memuat data SHU.');

        shuState = json.data;
        renderShuSummary(shuState);
        renderShuAnggota(shuState.members || []);
        renderShuPengurus(shuState.pengurus_list || [], shuState.summary);
        renderShuConfigForm(shuState.config);
    } catch (err) {
        if (tbodyAnggota) tbodyAnggota.innerHTML = `<tr><td colspan="6" class="py-12 text-center text-red-500 text-xs">${escapeHtml(err.message)}</td></tr>`;
    }
}

function renderShuSummary(data) {
    const s = data.summary;
    document.querySelectorAll('.shu-year-text').forEach(el => { el.textContent = s.tahun; });

    const elLaba = document.getElementById('card-laba-bersih');
    elLaba.textContent = formatShuCurrency(s.laba_bersih);
    elLaba.className = `text-lg font-bold mt-1 ${s.laba_bersih < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white'}`;

    document.getElementById('card-total-belanja').textContent = formatShuCurrency(s.total_belanja_tahun);
    document.getElementById('card-anggota-pct').textContent = s.anggota_percent;
    document.getElementById('card-anggota-pool').textContent = formatShuCurrency(s.anggota_pool);
    document.getElementById('card-anggota-count').textContent = (data.members || []).length;

    document.getElementById('card-pengurus-pct').textContent = s.pengurus_percent;
    document.getElementById('card-pengurus-pool').textContent = formatShuCurrency(s.pengurus_pool);
    document.getElementById('card-pengurus-cfg').textContent = `${s.pengurus_configured_percent}% (${formatShuCurrency(s.pengurus_configured_total)})`;

    document.getElementById('card-cadangan-pct').textContent = s.cadangan_percent;
    document.getElementById('card-cadangan-pool').textContent = formatShuCurrency(s.cadangan_pool);

    const badge = document.getElementById('shu-post-status-badge');
    const postBtn = document.getElementById('btn-post-shu-journal');
    const cancelBtn = document.getElementById('btn-cancel-shu-journal');
    if (badge && postBtn) {
        if (s.posted_journal) {
            badge.className = 'inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-900/20 dark:text-emerald-300 dark:border-emerald-800/40';
            badge.innerHTML = `<i class="bi bi-check-circle-fill"></i> Sudah Terposting (${escapeHtml(s.posted_journal.nomor_referensi)})`;
            badge.title = `Tanggal: ${s.posted_journal.tanggal} | Nominal: ${formatShuCurrency(s.posted_journal.nominal)}`;
            postBtn.disabled = true;
            postBtn.title = `SHU tahun ${s.tahun} sudah terposting (${s.posted_journal.nomor_referensi})`;
            if (cancelBtn) cancelBtn.classList.remove('hidden');
        } else {
            badge.className = 'inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-bold rounded-full bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-900/20 dark:text-amber-300 dark:border-amber-800/40';
            badge.innerHTML = `<i class="bi bi-clock-history"></i> Belum Terposting`;
            badge.title = `Belum ada jurnal pembagian SHU untuk tahun ${s.tahun}`;
            if (s.laba_bersih <= 0) {
                postBtn.disabled = true;
                postBtn.title = `Laba bersih tahun ${s.tahun} <= Rp 0, tidak ada SHU untuk diposting`;
            } else {
                postBtn.disabled = false;
                postBtn.title = 'Posting alokasi SHU ke Jurnal Keuangan';
            }
            if (cancelBtn) cancelBtn.classList.add('hidden');
        }
    }
}

function renderShuAnggota(members) {
    const tbody = document.getElementById('tbody-shu-anggota');
    const countEl = document.getElementById('shu-anggota-search-count');
    if (!tbody) return;

    const query = (document.getElementById('shu-anggota-search')?.value || '').trim().toLowerCase();
    const filtered = query
        ? members.filter(m =>
            (m.nama_lengkap || '').toLowerCase().includes(query) ||
            (m.nomor_anggota || '').toLowerCase().includes(query)
        )
        : members;

    if (countEl) {
        countEl.textContent = query
            ? `Menampilkan ${filtered.length} dari ${members.length} anggota`
            : `Total ${members.length} anggota`;
    }

    if (filtered.length === 0) {
        const msg = query ? 'Tidak ada anggota yang cocok dengan pencarian.' : 'Tidak ada transaksi belanja anggota pada tahun ini.';
        tbody.innerHTML = `<tr><td colspan="6" class="py-12 text-center text-gray-400 text-xs">${msg}</td></tr>`;
        return;
    }

    tbody.innerHTML = filtered.map((m, idx) => `
        <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-800/40 transition-colors">
            <td class="px-6 py-3 text-center text-xs font-bold text-gray-400">${idx + 1}</td>
            <td class="px-6 py-3">
                <div class="font-bold text-gray-800 dark:text-gray-100">${escapeHtml(m.nama_lengkap)}</div>
                <div class="text-[10px] text-gray-400 uppercase tracking-wider">${escapeHtml(m.nomor_anggota)}</div>
            </td>
            <td class="px-6 py-3 text-right font-semibold text-gray-700 dark:text-gray-200">${formatShuCurrency(m.total_belanja)}</td>
            <td class="px-6 py-3 text-right text-xs text-gray-500">${m.total_transaksi}</td>
            <td class="px-6 py-3 text-right text-xs text-gray-500">${Number(m.porsi_persen || 0).toFixed(2)}%</td>
            <td class="px-6 py-3 text-right font-bold text-emerald-600 dark:text-emerald-400">${formatShuCurrency(m.shu)}</td>
        </tr>
    `).join('');
}

window.filterShuAnggota = function() {
    if (shuState?.members) {
        renderShuAnggota(shuState.members);
    }
};

function renderShuPengurus(list, summary) {
    const tbody = document.getElementById('tbody-shu-pengurus');
    const tfoot = document.getElementById('tfoot-shu-pengurus');
    if (!tbody || !tfoot) return;

    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="py-12 text-center text-gray-400 text-xs">Belum ada daftar pengurus & pengawas di konfigurasi.</td></tr>';
        tfoot.innerHTML = '';
        return;
    }

    tbody.innerHTML = list.map((r, idx) => {
        const badgeCls = r.kategori === 'Pengawas'
            ? 'bg-purple-50 text-purple-700 dark:bg-purple-900/20 dark:text-purple-300'
            : 'bg-blue-50 text-blue-700 dark:bg-blue-900/20 dark:text-blue-300';
        return `
            <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-800/40 transition-colors">
                <td class="px-6 py-3 text-center text-xs font-bold text-gray-400">${idx + 1}</td>
                <td class="px-6 py-3 font-semibold text-gray-800 dark:text-gray-100">${escapeHtml(r.jabatan)}</td>
                <td class="px-6 py-3 text-gray-600 dark:text-gray-300">${escapeHtml(r.nama)}</td>
                <td class="px-6 py-3 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badgeCls}">${escapeHtml(r.kategori)}</span></td>
                <td class="px-6 py-3 text-right font-semibold text-gray-700 dark:text-gray-200">${Number(r.persen).toFixed(2)}%</td>
                <td class="px-6 py-3 text-right font-bold text-blue-600 dark:text-blue-400">${formatShuCurrency(r.nominal)}</td>
            </tr>
        `;
    }).join('');

    tfoot.innerHTML = `
        <tr>
            <td colspan="4" class="px-6 py-3 text-right text-gray-600 dark:text-gray-300">Total Rincian Terkonfigurasi</td>
            <td class="px-6 py-3 text-right text-gray-800 dark:text-white">${Number(summary.pengurus_configured_percent).toFixed(2)}%</td>
            <td class="px-6 py-3 text-right text-blue-700 dark:text-blue-300">${formatShuCurrency(summary.pengurus_configured_total)}</td>
        </tr>
        <tr>
            <td colspan="4" class="px-6 py-2.5 text-right text-gray-500">Alokasi Pool Pengurus & Pengawas (${summary.pengurus_percent}%) • Sisa Belum Terbagi</td>
            <td class="px-6 py-2.5 text-right text-gray-500">${(summary.pengurus_percent - summary.pengurus_configured_percent).toFixed(2)}%</td>
            <td class="px-6 py-2.5 text-right ${summary.pengurus_sisa_pool < 0 ? 'text-red-500' : 'text-gray-600 dark:text-gray-300'}">${formatShuCurrency(summary.pengurus_sisa_pool)}</td>
        </tr>
    `;
}

function renderShuConfigForm(cfg) {
    if (!cfg) return;
    document.getElementById('cfg-anggota-pct').value = cfg.anggota_percent;
    document.getElementById('cfg-pengurus-pct').value = cfg.pengurus_percent;
    document.getElementById('cfg-cadangan-pct').value = cfg.cadangan_percent;

    const tbody = document.getElementById('tbody-cfg-roles');
    tbody.innerHTML = '';
    (cfg.pengurus_roles || []).forEach(r => addPengurusRoleRow(r));
    updateConfigTotals();
}

window.addPengurusRoleRow = function(role = {}) {
    const tbody = document.getElementById('tbody-cfg-roles');
    if (!tbody) return;
    const tr = document.createElement('tr');
    const kategori = role.kategori === 'Pengawas' ? 'Pengawas' : 'Pengurus';
    tr.innerHTML = `
        <td class="py-2 pr-2">
            <input type="text" class="cfg-role-jabatan w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs" value="${escapeHtml(role.jabatan || '')}" placeholder="Jabatan">
        </td>
        <td class="py-2 px-2">
            <input type="text" class="cfg-role-nama w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs" value="${escapeHtml(role.nama || '')}" placeholder="Nama">
        </td>
        <td class="py-2 px-2">
            <select class="cfg-role-kategori w-full rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs">
                <option value="Pengurus" ${kategori === 'Pengurus' ? 'selected' : ''}>Pengurus</option>
                <option value="Pengawas" ${kategori === 'Pengawas' ? 'selected' : ''}>Pengawas</option>
            </select>
        </td>
        <td class="py-2 px-2">
            <input type="number" step="0.05" min="0" max="100" oninput="updateConfigTotals()" class="cfg-role-persen w-full text-right rounded-lg border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-white text-xs font-bold" value="${role.persen ?? 0}">
        </td>
        <td class="py-2 pl-2 text-center">
            <button type="button" onclick="this.closest('tr').remove(); updateConfigTotals();" class="text-red-500 hover:text-red-700 p-1" title="Hapus">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;
    tbody.appendChild(tr);
};

window.updateConfigTotals = function() {
    const a = parseFloat(document.getElementById('cfg-anggota-pct')?.value || '0') || 0;
    const p = parseFloat(document.getElementById('cfg-pengurus-pct')?.value || '0') || 0;
    const c = parseFloat(document.getElementById('cfg-cadangan-pct')?.value || '0') || 0;
    const totalMain = a + p + c;

    const badge = document.getElementById('cfg-total-main-badge');
    if (badge) {
        badge.textContent = `Total: ${totalMain.toFixed(2)}%`;
        badge.className = Math.abs(totalMain - 100) < 0.01
            ? 'px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700'
            : 'px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700';
    }

    let rolesPct = 0;
    document.querySelectorAll('.cfg-role-persen').forEach(el => {
        rolesPct += parseFloat(el.value || '0') || 0;
    });
    const elRolesPct = document.getElementById('cfg-total-roles-pct');
    if (elRolesPct) elRolesPct.textContent = `${rolesPct.toFixed(2)}%`;
};

window.saveShuConfig = async function(e) {
    e.preventDefault();
    const btn = document.getElementById('btn-save-shu-config');
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = 'Menyimpan...';

    try {
        const roles = [];
        document.querySelectorAll('#tbody-cfg-roles tr').forEach(tr => {
            roles.push({
                jabatan: tr.querySelector('.cfg-role-jabatan').value.trim(),
                nama: tr.querySelector('.cfg-role-nama').value.trim(),
                kategori: tr.querySelector('.cfg-role-kategori').value,
                persen: parseFloat(tr.querySelector('.cfg-role-persen').value || '0') || 0
            });
        });

        const payload = {
            action: 'save_config',
            anggota_percent: parseFloat(document.getElementById('cfg-anggota-pct').value || '0'),
            pengurus_percent: parseFloat(document.getElementById('cfg-pengurus-pct').value || '0'),
            cadangan_percent: parseFloat(document.getElementById('cfg-cadangan-pct').value || '0'),
            pengurus_roles: roles
        };

        const res = await fetch(`${basePath}/api/pembagian-shu`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Gagal menyimpan konfigurasi.');

        if (typeof showToast === 'function') showToast('Konfigurasi SHU berhasil disimpan.', 'success');
        else alert('Konfigurasi SHU berhasil disimpan.');

        await loadPembagianShu();
    } catch (err) {
        if (typeof showToast === 'function') showToast(err.message, 'error');
        else alert(err.message);
    } finally {
        btn.disabled = false;
        btn.innerHTML = orig;
    }
};

window.switchShuTab = function(tab) {
    currentShuTab = tab;
    ['anggota', 'pengurus', 'config', 'history'].forEach(t => {
        const btn = document.getElementById(`btn-tab-${t}`);
        const panel = document.getElementById(`panel-shu-${t}`);
        if (!btn || !panel) return;
        if (t === tab) {
            btn.classList.add('border-primary', 'text-primary');
            btn.classList.remove('border-transparent', 'text-gray-500');
            panel.classList.remove('hidden');
        } else {
            btn.classList.remove('border-primary', 'text-primary');
            btn.classList.add('border-transparent', 'text-gray-500');
            panel.classList.add('hidden');
        }
    });
    if (tab === 'history') {
        loadShuHistory();
    }
};

window.loadShuHistory = async function() {
    const tbody = document.getElementById('tbody-shu-history');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="8" class="py-12 text-center text-gray-400 text-xs">Memuat riwayat pembagian SHU...</td></tr>';

    try {
        const res = await fetch(`${basePath}/api/pembagian-shu?action=get_history`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Gagal memuat riwayat.');

        const rows = json.data || [];
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="py-12 text-center text-gray-400 text-xs">Belum ada riwayat posting pembagian SHU.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(r => {
            const isPosted = r.status === 'posted';
            const badge = isPosted
                ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300">Terposting</span>'
                : '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-50 text-red-700 dark:bg-red-900/20 dark:text-red-300">Dibatalkan</span>';
            const cancelNote = (!isPosted && r.cancelled_at) ? `<div class="text-[10px] text-gray-400 mt-0.5">Batal: ${escapeHtml(r.cancelled_at)}</div>` : '';

            return `
                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-800/40 transition-colors">
                    <td class="px-6 py-3 text-center font-bold text-gray-800 dark:text-gray-100">${r.tahun}</td>
                    <td class="px-6 py-3">
                        <div class="font-bold text-gray-800 dark:text-gray-100">${escapeHtml(r.nomor_referensi)}</div>
                        <div class="text-[10px] text-gray-400">Tgl Jurnal: ${escapeHtml(r.tanggal)} • Diposting: ${escapeHtml(r.posted_at)}</div>
                    </td>
                    <td class="px-6 py-3 text-right">${formatShuCurrency(r.anggota_total)} <span class="text-[10px] text-gray-400">(${r.anggota_percent}%)</span></td>
                    <td class="px-6 py-3 text-right">${formatShuCurrency(r.pengurus_total)} <span class="text-[10px] text-gray-400">(${r.pengurus_percent}%)</span></td>
                    <td class="px-6 py-3 text-right">${formatShuCurrency(r.cadangan_total)} <span class="text-[10px] text-gray-400">(${r.cadangan_percent}%)</span></td>
                    <td class="px-6 py-3 text-right font-bold text-gray-900 dark:text-white">${formatShuCurrency(r.total_shu)}</td>
                    <td class="px-6 py-3 text-center">${badge}${cancelNote}</td>
                    <td class="px-6 py-3 text-center">
                        <button type="button" onclick="openHistoryDetailModal(${r.id})" class="px-2.5 py-1 rounded-md bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400 font-bold text-[11px]">
                            Detail
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="8" class="py-12 text-center text-red-500 text-xs">${escapeHtml(err.message)}</td></tr>`;
    }
};

window.openHistoryDetailModal = async function(id) {
    const modal = document.getElementById('shu-history-modal');
    const body = document.getElementById('hist-modal-body');
    if (!modal || !body) return;

    modal.classList.remove('hidden');
    body.innerHTML = '<div class="py-10 text-center text-gray-400">Memuat detail snapshot...</div>';

    try {
        const res = await fetch(`${basePath}/api/pembagian-shu?action=get_history_detail&id=${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Gagal memuat detail.');

        const r = json.data;
        const snap = r.snapshot || {};
        const pengurus = snap.pengurus_list || [];
        const members = snap.members || [];

        document.getElementById('hist-modal-title').textContent = `Riwayat SHU Tahun ${r.tahun} (${r.nomor_referensi})`;
        document.getElementById('hist-modal-subtitle').textContent = `${r.status === 'posted' ? 'Terposting' : 'Dibatalkan'} • ${r.keterangan || '-'}`;

        const pengurusRows = pengurus.map((p, idx) => `
            <tr>
                <td class="py-1.5 text-center text-gray-400">${idx + 1}</td>
                <td class="py-1.5 font-semibold text-gray-800 dark:text-gray-100">${escapeHtml(p.jabatan)}</td>
                <td class="py-1.5 text-gray-600 dark:text-gray-300">${escapeHtml(p.nama)}</td>
                <td class="py-1.5 text-right">${Number(p.persen).toFixed(2)}%</td>
                <td class="py-1.5 text-right font-bold text-blue-600 dark:text-blue-400">${formatShuCurrency(p.nominal)}</td>
            </tr>
        `).join('');

        const memberRows = members.map((m, idx) => `
            <tr>
                <td class="py-1.5 text-center text-gray-400">${idx + 1}</td>
                <td class="py-1.5 font-semibold text-gray-800 dark:text-gray-100">${escapeHtml(m.nama_lengkap)} <span class="text-[10px] text-gray-400">(${escapeHtml(m.nomor_anggota)})</span></td>
                <td class="py-1.5 text-right">${formatShuCurrency(m.total_belanja)}</td>
                <td class="py-1.5 text-right">${Number(m.porsi_persen).toFixed(2)}%</td>
                <td class="py-1.5 text-right font-bold text-emerald-600 dark:text-emerald-400">${formatShuCurrency(m.shu)}</td>
            </tr>
        `).join('');

        body.innerHTML = `
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-gray-50 dark:bg-gray-800/50 p-3 rounded-xl border border-gray-100 dark:border-gray-800">
                <div><div class="text-[10px] text-gray-400 uppercase">Laba Bersih</div><div class="font-bold text-gray-900 dark:text-white">${formatShuCurrency(r.laba_bersih)}</div></div>
                <div><div class="text-[10px] text-gray-400 uppercase">Anggota (${r.anggota_percent}%)</div><div class="font-bold text-emerald-600">${formatShuCurrency(r.anggota_total)}</div></div>
                <div><div class="text-[10px] text-gray-400 uppercase">Pengurus (${r.pengurus_percent}%)</div><div class="font-bold text-blue-600">${formatShuCurrency(r.pengurus_total)}</div></div>
                <div><div class="text-[10px] text-gray-400 uppercase">Cadangan (${r.cadangan_percent}%)</div><div class="font-bold text-purple-600">${formatShuCurrency(r.cadangan_total)}</div></div>
            </div>
            <div>
                <h4 class="font-bold text-gray-800 dark:text-gray-100 mb-2">Rincian Pengurus & Pengawas (${pengurus.length})</h4>
                <div class="overflow-x-auto border border-gray-100 dark:border-gray-800 rounded-lg p-2">
                    <table class="w-full text-left">
                        <thead><tr class="text-[10px] text-gray-400 uppercase border-b border-gray-100 dark:border-gray-800"><th class="py-1 text-center w-8">#</th><th class="py-1">Jabatan</th><th class="py-1">Nama</th><th class="py-1 text-right">Porsi</th><th class="py-1 text-right">Nominal</th></tr></thead>
                        <tbody class="divide-y divide-gray-50 dark:divide-gray-800">${pengurusRows || '<tr><td colspan="5" class="py-3 text-center text-gray-400">Tidak ada data</td></tr>'}</tbody>
                    </table>
                </div>
            </div>
            <div>
                <h4 class="font-bold text-gray-800 dark:text-gray-100 mb-2">Rincian SHU Anggota (${members.length} anggota)</h4>
                <div class="max-h-64 overflow-y-auto border border-gray-100 dark:border-gray-800 rounded-lg p-2">
                    <table class="w-full text-left">
                        <thead class="sticky top-0 bg-white dark:bg-gray-900"><tr class="text-[10px] text-gray-400 uppercase border-b border-gray-100 dark:border-gray-800"><th class="py-1 text-center w-8">#</th><th class="py-1">Anggota</th><th class="py-1 text-right">Belanja</th><th class="py-1 text-right">Porsi</th><th class="py-1 text-right">SHU</th></tr></thead>
                        <tbody class="divide-y divide-gray-50 dark:divide-gray-800">${memberRows || '<tr><td colspan="5" class="py-3 text-center text-gray-400">Tidak ada data</td></tr>'}</tbody>
                    </table>
                </div>
            </div>
        `;
    } catch (err) {
        body.innerHTML = `<div class="py-10 text-center text-red-500">${escapeHtml(err.message)}</div>`;
    }
};

window.closeHistoryDetailModal = function() {
    document.getElementById('shu-history-modal')?.classList.add('hidden');
};

window.exportPembagianShuPdf = function() {
    const tahun = document.getElementById('shu-tahun')?.value || new Date().getFullYear();
    printPdf({ report: 'pembagian-shu', tahun });
};

window.exportPembagianShuCsv = function() {
    const tahun = document.getElementById('shu-tahun')?.value || new Date().getFullYear();
    window.open(`${basePath}/api/csv?report=pembagian-shu&format=csv&tahun=${tahun}`, '_blank');
};

window.updatePostModalPreview = function() {
    if (!shuState?.summary) return;
    const s = shuState.summary;
    const basis = document.getElementById('post-shu-pengurus-basis')?.value || 'pool';
    const anggotaAmt = s.anggota_pool;
    const pengurusAmt = basis === 'configured' ? s.pengurus_configured_total : s.pengurus_pool;
    const cadanganAmt = s.cadangan_pool;
    const totalAmt = anggotaAmt + pengurusAmt + cadanganAmt;

    document.getElementById('modal-amt-anggota').textContent = formatShuCurrency(anggotaAmt);
    document.getElementById('modal-amt-pengurus').textContent = formatShuCurrency(pengurusAmt);
    document.getElementById('modal-amt-cadangan').textContent = formatShuCurrency(cadanganAmt);
    document.getElementById('modal-amt-total').textContent = formatShuCurrency(totalAmt);
};

window.openPostShuModal = async function() {
    if (!shuState?.summary) return;
    const s = shuState.summary;
    if (s.laba_bersih <= 0) {
        const msg = 'Laba bersih tahun terpilih <= Rp 0, tidak ada SHU untuk diposting.';
        if (typeof showToast === 'function') showToast(msg, 'error');
        else alert(msg);
        return;
    }

    document.getElementById('post-shu-subtitle').textContent = `Tahun ${s.tahun} • Laba Bersih ${formatShuCurrency(s.laba_bersih)}`;
    document.getElementById('post-shu-tanggal').value = `${s.tahun}-12-31`;
    document.getElementById('post-shu-keterangan').value = `Pembagian SHU Tahun ${s.tahun} (Anggota ${s.anggota_percent}%, Pengurus/Pengawas, Cadangan ${s.cadangan_percent}%) [SHU-${s.tahun}]`;
    updatePostModalPreview();

    document.getElementById('post-shu-modal')?.classList.remove('hidden');

    if (!shuAccountsLoaded) {
        try {
            const res = await fetch(`${basePath}/api/pembagian-shu?action=get_accounts`);
            const json = await res.json();
            if (json.success && Array.isArray(json.data)) {
                const sels = [
                    document.getElementById('post-shu-debit-acc'),
                    document.getElementById('post-shu-credit-anggota'),
                    document.getElementById('post-shu-credit-pengurus'),
                    document.getElementById('post-shu-credit-cadangan'),
                ];
                sels.forEach(sel => {
                    sel.innerHTML = '';
                    json.data.forEach(acc => sel.add(new Option(`${acc.kode_akun} - ${acc.nama_akun}`, acc.id)));
                });

                const setIfExists = (sel, val) => {
                    if ([...sel.options].some(o => o.value === val)) sel.value = val;
                };
                setIfExists(sels[0], '303'); // 3-1100 SHU Tahun Berjalan
                setIfExists(sels[1], '201'); // 2-1000 Hutang Wajib Belanja
                setIfExists(sels[2], '607'); // 1-1140-01 Kas Tunai di Toko
                setIfExists(sels[3], '302'); // 3-1200 Cadangan

                shuAccountsLoaded = true;
            }
        } catch (err) {
            console.error('Gagal memuat daftar akun:', err);
        }
    }
};

window.closePostShuModal = function() {
    document.getElementById('post-shu-modal')?.classList.add('hidden');
};

window.submitPostShuJournal = async function(e) {
    e.preventDefault();
    const btn = document.getElementById('btn-submit-post-shu');
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Memposting...';

    try {
        const tahun = parseInt(document.getElementById('shu-tahun')?.value || new Date().getFullYear(), 10);
        const payload = {
            action: 'post_shu_journal',
            tahun,
            tanggal: document.getElementById('post-shu-tanggal').value,
            pengurus_basis: document.getElementById('post-shu-pengurus-basis').value,
            debit_account_id: parseInt(document.getElementById('post-shu-debit-acc').value, 10),
            credit_anggota_id: parseInt(document.getElementById('post-shu-credit-anggota').value, 10),
            credit_pengurus_id: parseInt(document.getElementById('post-shu-credit-pengurus').value, 10),
            credit_cadangan_id: parseInt(document.getElementById('post-shu-credit-cadangan').value, 10),
            keterangan: document.getElementById('post-shu-keterangan').value.trim()
        };

        const res = await fetch(`${basePath}/api/pembagian-shu`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Gagal memposting jurnal.');

        closePostShuModal();
        const msg = `SHU berhasil diposting ke Jurnal (${json.data.nomor_referensi}) sebesar ${formatShuCurrency(json.data.nominal)}.`;
        if (typeof showToast === 'function') showToast(msg, 'success');
        else alert(msg);

        await loadPembagianShu();
    } catch (err) {
        if (typeof showToast === 'function') showToast(err.message, 'error');
        else alert(err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
};

window.cancelShuJournal = function() {
    if (!shuState?.summary?.posted_journal) return;
    const s = shuState.summary;
    const pj = s.posted_journal;

    const msgEl = document.getElementById('cancel-shu-message');
    if (msgEl) {
        msgEl.innerHTML = `Anda akan membatalkan posting SHU Tahun <strong>${s.tahun}</strong> (<strong>${escapeHtml(pj.nomor_referensi)}</strong> sebesar <strong>${formatShuCurrency(pj.nominal)}</strong>). Jurnal terkait di Buku Besar akan dihapus, dan riwayat pembatalan akan tetap tercatat.`;
    }
    document.getElementById('cancel-shu-modal')?.classList.remove('hidden');
};

window.closeCancelShuModal = function() {
    document.getElementById('cancel-shu-modal')?.classList.add('hidden');
};

window.confirmCancelShuJournal = async function() {
    if (!shuState?.summary?.posted_journal) return;
    const s = shuState.summary;
    const pj = s.posted_journal;

    const btn = document.getElementById('btn-confirm-cancel-shu');
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Membatalkan...';

    try {
        const res = await fetch(`${basePath}/api/pembagian-shu`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'cancel_shu_journal', tahun: s.tahun })
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Gagal membatalkan posting SHU.');

        closeCancelShuModal();
        const msg = json.data?.message || `Posting SHU ${pj.nomor_referensi} berhasil dibatalkan.`;
        if (typeof showToast === 'function') showToast(msg, 'success');
        else alert(msg);

        await loadPembagianShu();
    } catch (err) {
        if (typeof showToast === 'function') showToast(err.message, 'error');
        else alert(err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
};

window.initPembagianShuPage = function() {
    loadPembagianShu();
};

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('tbody-shu-anggota')) {
        loadPembagianShu();
    }
});
