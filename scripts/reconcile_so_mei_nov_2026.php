<?php
/**
 * Skrip Rekonsiliasi Stok Opname Mei - November 2026 & Audit Saldo Persediaan
 *
 * Penggunaan di server produksi (CLI only):
 *   1. Dry-run (simulasi tanpa mengubah data):
 *      php scripts/reconcile_so_mei_nov_2026.php
 *   2. Eksekusi permanen (dengan backup otomatis):
 *      php scripts/reconcile_so_mei_nov_2026.php --execute
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden: Skrip ini hanya dapat dijalankan melalui CLI.\n");
}

$execute = in_array('--execute', $argv ?? [], true);

$_SERVER['REQUEST_METHOD'] = 'GET';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/Repositories/LaporanRepository.php';

echo "=================================================================\n";
echo " REKONSILIASI STOK OPNAME MEI-NOV 2026 & AUDIT SALDO PERSEDIAAN\n";
echo " Mode: " . ($execute ? "EXECUTE (PERMANEN + BACKUP)" : "DRY-RUN (SIMULASI, ROLLBACK)") . "\n";
echo "=================================================================\n\n";

$conn = Database::getInstance()->getConnection();
$owner_user_id = 1;
$default_inv_acc_id = (int) get_setting('default_inventory_account_id', null, $conn);
$adj_acc_reval = 603; // Beban Belanja Barang Kulakan
$rev_acc_kas = 401;   // Pendapatan Penjualan Barang

if (!$default_inv_acc_id) {
    exit("ERROR: default_inventory_account_id belum diatur.\n");
}

// 1. Backup otomatis sebelum eksekusi
if ($execute) {
    $ts = date('Ymd_His');
    $tables = [
        'stok_opname_draft_items',
        'stock_adjustments',
        'kartu_stok',
        'general_ledger',
        'jurnal_entries',
        'jurnal_details',
    ];
    echo "[1/5] Membuat backup tabel (*_bak_{$ts}_*)...\n";
    foreach ($tables as $t) {
        $bak = "_bak_{$ts}_{$t}";
        $conn->query("CREATE TABLE `{$bak}` AS SELECT * FROM `{$t}`");
        $cnt = $conn->query("SELECT COUNT(*) c FROM `{$bak}`")->fetch_assoc()['c'];
        echo "  - {$t} -> {$bak} ({$cnt} baris)\n";
    }
    echo "\n";
} else {
    echo "[1/5] Dry-run: melewati pembuatan tabel backup.\n\n";
}

// Cari item_id untuk koreksi satuan CLUB GELAS (Mei & Juni)
$club_fixes = [];
$res_club = $conn->query("SELECT id, sku, nama_barang FROM items WHERE user_id = {$owner_user_id} AND sku IN ('8886031222404', '10089666770060')");
while ($r = $res_club->fetch_assoc()) {
    $club_fixes[(int) $r['id']] = 2; // 2 dus
    echo "  Info item koreksi satuan: {$r['nama_barang']} (ID {$r['id']}, SKU {$r['sku']}) -> stok_fisik Mei & Juni = 2\n";
}

// Konfigurasi 7 sesi Stok Opname Mei - November 2026
$sessions_cfg = [
    ['sid' => 1, 'jid' => 2296, 'tgl' => '2026-05-31', 'tgl_end' => '2026-05-31 23:59:59', 'fix_fisik' => $club_fixes],
    ['sid' => 3, 'jid' => 2298, 'tgl' => '2026-06-30', 'tgl_end' => '2026-06-30 23:59:59', 'fix_fisik' => $club_fixes],
    ['sid' => 4, 'jid' => 2299, 'tgl' => '2026-07-31', 'tgl_end' => null,                  'fix_fisik' => []],
    ['sid' => 5, 'jid' => 2301, 'tgl' => '2026-08-31', 'tgl_end' => null,                  'fix_fisik' => []],
    ['sid' => 6, 'jid' => 2306, 'tgl' => '2026-09-30', 'tgl_end' => null,                  'fix_fisik' => []],
    ['sid' => 8, 'jid' => 2316, 'tgl' => '2026-10-30', 'tgl_end' => null,                  'fix_fisik' => []],
    ['sid' => 9, 'jid' => 2319, 'tgl' => '2026-11-30', 'tgl_end' => null,                  'fix_fisik' => []],
];

$target_spread_dates = [
    '2026-05-31',
    '2026-06-30',
    '2026-07-31',
    '2026-08-31',
    '2026-10-30',
    '2026-11-30',
];

$conn->begin_transaction();
try {
    echo "\n[2/5] Membersihkan entri sync ganda (2026-06-02) & jurnal distribusi sebelumnya (jika ada)...\n";
    $conn->query("DELETE FROM kartu_stok WHERE source = 'sync' AND DATE(tanggal) = '2026-06-02' AND user_id = {$owner_user_id}");
    echo "  - Baris sync 2026-06-02 dihapus: {$conn->affected_rows}\n";

    // Hapus jurnal distribusi sebelumnya jika skrip pernah dijalankan ulang (idempoten)
    $prev_jrn = $conn->query("
        SELECT id FROM jurnal_entries
        WHERE user_id = {$owner_user_id}
          AND keterangan IN (
              'Penyesuaian Nilai Persediaan (Rekonsiliasi HPP Mei-Nov 2026)',
              'Penyesuaian Nilai Persediaan (Rekonsiliasi HPP & Audit Saldo Mei-Nov 2026)',
              'Saldo Penyesuaian Kas (Distribusi Mei-Nov 2026)'
          )
    ");
    $prev_ids = [];
    while ($r = $prev_jrn->fetch_assoc()) {
        $prev_ids[] = (int) $r['id'];
    }
    if (!empty($prev_ids)) {
        $id_list = implode(',', $prev_ids);
        $conn->query("DELETE FROM general_ledger WHERE ref_type = 'jurnal' AND ref_id IN ({$id_list})");
        $conn->query("DELETE FROM jurnal_details WHERE jurnal_entry_id IN ({$id_list})");
        $conn->query("DELETE FROM jurnal_entries WHERE id IN ({$id_list})");
        echo "  - Jurnal distribusi lama dibersihkan: " . count($prev_ids) . " entri\n";
    }

    echo "\n[3/5] Rekonstruksi berantai Stok Opname Mei - November 2026...\n";
    foreach ($sessions_cfg as $cfg) {
        $sid = $cfg['sid'];
        $jid = $cfg['jid'];
        $tgl = $cfg['tgl'];

        $sess = $conn->query("SELECT * FROM stok_opname_sessions WHERE id = {$sid} AND user_id = {$owner_user_id}")->fetch_assoc();
        if (!$sess) {
            throw new Exception("Sesi stok opname ID {$sid} tidak ditemukan.");
        }

        $tgl_end    = $cfg['tgl_end'] ?? ($sess['finalized_at'] ?: ($tgl . ' 23:59:59'));
        $ket        = $sess['keterangan'];
        $ket_jurnal = "Stok Opname: " . $ket;
        $adj_acc_id = (int) $sess['adj_account_id'];
        $inc_acc_id = (int) ($sess['income_account_id'] ?: $adj_acc_id);
        $created_by = (int) $sess['created_by'];
        $nomor_ref  = "SO-" . $jid;

        foreach ($cfg['fix_fisik'] as $item_id => $new_fisik) {
            $stmt = $conn->prepare("UPDATE stok_opname_draft_items SET stok_fisik = ? WHERE session_id = ? AND item_id = ?");
            $stmt->bind_param('iii', $new_fisik, $sid, $item_id);
            $stmt->execute();
            $stmt->close();
        }

        $conn->query("DELETE FROM kartu_stok WHERE source = 'adjustment' AND ref_id = {$jid}");
        $conn->query("DELETE FROM stock_adjustments WHERE journal_id = {$jid}");
        $conn->query("DELETE FROM general_ledger WHERE nomor_referensi = '{$nomor_ref}' AND ref_id = {$jid}");

        $res = $conn->query("
            SELECT d.id AS draft_id, d.item_id, d.stok_fisik,
                   i.harga_beli, i.inventory_account_id,
                   COALESCE(ks.bal, 0) AS calc_stok_sistem
            FROM stok_opname_draft_items d
            JOIN items i ON d.item_id = i.id
            LEFT JOIN (
                SELECT item_id, SUM(debit - kredit) AS bal
                FROM kartu_stok
                WHERE user_id = {$owner_user_id} AND tanggal <= '{$tgl_end}'
                GROUP BY item_id
            ) ks ON ks.item_id = d.item_id
            WHERE d.session_id = {$sid}
        ");

        $upd_draft = $conn->prepare("UPDATE stok_opname_draft_items SET stok_sistem = ? WHERE id = ?");
        $ins_hist  = $conn->prepare("INSERT INTO stock_adjustments (item_id, user_id, journal_id, tanggal, stok_sebelum, stok_setelah, selisih_kuantitas, selisih_nilai, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins_ks    = $conn->prepare("INSERT INTO kartu_stok (tanggal, item_id, debit, kredit, keterangan, ref_id, source, user_id) VALUES (?, ?, ?, ?, ?, ?, 'adjustment', ?)");

        $inventory_surplus = [];
        $inventory_deficit = [];
        $adj_count = 0;

        while ($row = $res->fetch_assoc()) {
            $draft_id    = (int) $row['draft_id'];
            $item_id     = (int) $row['item_id'];
            $stok_sistem = (int) $row['calc_stok_sistem'];

            $upd_draft->bind_param('ii', $stok_sistem, $draft_id);
            $upd_draft->execute();

            if ($row['stok_fisik'] === null) continue;
            $stok_fisik  = (int) $row['stok_fisik'];
            $selisih_qty = $stok_fisik - $stok_sistem;
            if ($selisih_qty === 0) continue;

            $harga_beli  = (float) $row['harga_beli'];
            $selisih_val = $selisih_qty * $harga_beli;
            $inv_acc_id  = (int) ($row['inventory_account_id'] ?: $default_inv_acc_id);

            if ($selisih_val > 0) {
                $inventory_surplus[$inv_acc_id] = ($inventory_surplus[$inv_acc_id] ?? 0) + $selisih_val;
            } else {
                $inventory_deficit[$inv_acc_id] = ($inventory_deficit[$inv_acc_id] ?? 0) + abs($selisih_val);
            }

            $ins_hist->bind_param('iiisiisds', $item_id, $created_by, $jid, $tgl, $stok_sistem, $stok_fisik, $selisih_qty, $selisih_val, $ket);
            $ins_hist->execute();

            $dbt = $selisih_qty > 0 ? $selisih_qty : 0;
            $krt = $selisih_qty < 0 ? abs($selisih_qty) : 0;
            $ins_ks->bind_param('siiisii', $tgl_end, $item_id, $dbt, $krt, $ket_jurnal, $jid, $owner_user_id);
            $ins_ks->execute();
            $adj_count++;
        }
        $upd_draft->close();
        $ins_hist->close();
        $ins_ks->close();

        $stmt_gl = $conn->prepare("
            INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'jurnal', ?)
        ");
        $zero = 0.0;
        $tot_surplus = 0.0;
        $tot_deficit = 0.0;

        foreach ($inventory_surplus as $inv_acc_id => $surplus_val) {
            if ($surplus_val < 0.01) continue;
            $tot_surplus += $surplus_val;
            $stmt_gl->bind_param('isssiddii', $owner_user_id, $tgl, $ket_jurnal, $nomor_ref, $inv_acc_id, $surplus_val, $zero, $jid, $created_by);
            $stmt_gl->execute();
            $stmt_gl->bind_param('isssiddii', $owner_user_id, $tgl, $ket_jurnal, $nomor_ref, $inc_acc_id, $zero, $surplus_val, $jid, $created_by);
            $stmt_gl->execute();
        }
        foreach ($inventory_deficit as $inv_acc_id => $deficit_val) {
            if ($deficit_val < 0.01) continue;
            $tot_deficit += $deficit_val;
            $stmt_gl->bind_param('isssiddii', $owner_user_id, $tgl, $ket_jurnal, $nomor_ref, $adj_acc_id, $deficit_val, $zero, $jid, $created_by);
            $stmt_gl->execute();
            $stmt_gl->bind_param('isssiddii', $owner_user_id, $tgl, $ket_jurnal, $nomor_ref, $inv_acc_id, $zero, $deficit_val, $jid, $created_by);
            $stmt_gl->execute();
        }
        $stmt_gl->close();

        echo sprintf("  - Sesi %d (%s | cutoff %s): %3d item | Surplus=Rp %12s | Defisit=Rp %12s | Net=Rp %12s\n",
            $sid, $nomor_ref, $tgl_end, $adj_count,
            number_format($tot_surplus, 2), number_format($tot_deficit, 2), number_format($tot_surplus - $tot_deficit, 2));
    }

    echo "\n[4/5] Rekonsiliasi selisih valuasi persediaan & distribusi penyesuaian September (JRN-2302)...\n";
    $sub_inv = (float) ($conn->query("SELECT SUM(stok * harga_beli) t FROM items WHERE user_id = {$owner_user_id}")->fetch_assoc()['t'] ?? 0);
    $gl_row  = $conn->query("
        SELECT a.saldo_awal, COALESCE(SUM(gl.debit), 0) d, COALESCE(SUM(gl.kredit), 0) k
        FROM accounts a
        LEFT JOIN general_ledger gl ON a.id = gl.account_id
        WHERE a.id = {$default_inv_acc_id} AND a.user_id = {$owner_user_id}
        GROUP BY a.id
    ")->fetch_assoc();
    $gl_inv     = (float) $gl_row['saldo_awal'] + (float) $gl_row['d'] - (float) $gl_row['k'];
    $reval_diff = round($sub_inv - $gl_inv, 2);

    $n = count($target_spread_dates);
    $zero = 0.0;
    $stmt_je = $conn->prepare("INSERT INTO jurnal_entries (user_id, tanggal, keterangan, created_by) VALUES ({$owner_user_id}, ?, ?, 7)");
    $stmt_jd = $conn->prepare("INSERT INTO jurnal_details (jurnal_entry_id, account_id, debit, kredit) VALUES (?, ?, ?, ?)");
    $stmt_gl = $conn->prepare("INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, created_by) VALUES ({$owner_user_id}, ?, ?, ?, ?, ?, ?, ?, 'jurnal', 7)");

    if (abs($reval_diff) >= 0.01) {
        $per_reval = round($reval_diff / $n, 2);
        $rem_reval = $reval_diff;
        foreach ($target_spread_dates as $idx => $tgl) {
            $amt = ($idx === $n - 1) ? round($rem_reval, 2) : $per_reval;
            $rem_reval = round($rem_reval - $amt, 2);
            $abs_amt = abs($amt);
            $d_acc = $amt > 0 ? $default_inv_acc_id : $adj_acc_reval;
            $k_acc = $amt > 0 ? $adj_acc_reval : $default_inv_acc_id;

            $ket = "Penyesuaian Nilai Persediaan (Rekonsiliasi HPP Mei-Nov 2026)";
            $stmt_je->bind_param('ss', $tgl, $ket);
            $stmt_je->execute();
            $je_id = $conn->insert_id;
            $ref_no = "JRN-" . $je_id;

            $stmt_jd->bind_param('iidd', $je_id, $d_acc, $abs_amt, $zero);
            $stmt_jd->execute();
            $stmt_jd->bind_param('iidd', $je_id, $k_acc, $zero, $abs_amt);
            $stmt_jd->execute();

            $stmt_gl->bind_param('sssiddi', $tgl, $ket, $ref_no, $d_acc, $abs_amt, $zero, $je_id);
            $stmt_gl->execute();
            $stmt_gl->bind_param('sssiddi', $tgl, $ket, $ref_no, $k_acc, $zero, $abs_amt, $je_id);
            $stmt_gl->execute();
        }
        echo "  - Selisih valuasi persediaan Rp " . number_format($reval_diff, 2) . " disebar ke {$n} bulan (non-September).\n";
    } else {
        echo "  - Selisih valuasi persediaan sudah 0.\n";
    }

    // Cek apakah JRN-2302 (Saldo Penyesuaian Kas di September) masih ada di September
    $j2302 = $conn->query("SELECT account_id, debit FROM general_ledger WHERE user_id = {$owner_user_id} AND nomor_referensi = 'JRN-2302' AND debit > 0")->fetch_all(MYSQLI_ASSOC);
    if (!empty($j2302)) {
        $conn->query("DELETE FROM general_ledger WHERE nomor_referensi = 'JRN-2302' AND ref_id = 2302");
        $conn->query("DELETE FROM jurnal_details WHERE jurnal_entry_id = 2302");
        $conn->query("DELETE FROM jurnal_entries WHERE id = 2302");

        $rem_kas = [];
        foreach ($j2302 as $kl) {
            $rem_kas[(int) $kl['account_id']] = (float) $kl['debit'];
        }
        foreach ($target_spread_dates as $idx => $tgl) {
            $ket = "Saldo Penyesuaian Kas (Distribusi Mei-Nov 2026)";
            $stmt_je->bind_param('ss', $tgl, $ket);
            $stmt_je->execute();
            $je_id = $conn->insert_id;
            $ref_no = "JRN-" . $je_id;

            $month_rev = 0.0;
            foreach ($j2302 as $kl) {
                $acc = (int) $kl['account_id'];
                $tot = (float) $kl['debit'];
                $amt = ($idx === $n - 1) ? round($rem_kas[$acc], 2) : round($tot / $n, 2);
                $rem_kas[$acc] = round($rem_kas[$acc] - $amt, 2);
                $month_rev = round($month_rev + $amt, 2);

                $stmt_jd->bind_param('iidd', $je_id, $acc, $amt, $zero);
                $stmt_jd->execute();
                $stmt_gl->bind_param('sssiddi', $tgl, $ket, $ref_no, $acc, $amt, $zero, $je_id);
                $stmt_gl->execute();
            }
            $stmt_jd->bind_param('iidd', $je_id, $rev_acc_kas, $zero, $month_rev);
            $stmt_jd->execute();
            $stmt_gl->bind_param('sssiddi', $tgl, $ket, $ref_no, $rev_acc_kas, $zero, $month_rev, $je_id);
            $stmt_gl->execute();
        }
        echo "  - JRN-2302 (Saldo Penyesuaian Kas) disebar ke {$n} bulan (non-September).\n";
    } else {
        echo "  - JRN-2302 sudah terdistribusi sebelumnya.\n";
    }

    $stmt_je->close();
    $stmt_jd->close();
    $stmt_gl->close();

    // Verifikasi hasil sebelum commit/rollback
    echo "\n[5/5] Verifikasi hasil akhir...\n";
    $gl_row2 = $conn->query("
        SELECT a.saldo_awal, COALESCE(SUM(gl.debit), 0) d, COALESCE(SUM(gl.kredit), 0) k
        FROM accounts a
        LEFT JOIN general_ledger gl ON a.id = gl.account_id
        WHERE a.id = {$default_inv_acc_id} AND a.user_id = {$owner_user_id}
        GROUP BY a.id
    ")->fetch_assoc();
    $gl_inv2 = (float) $gl_row2['saldo_awal'] + (float) $gl_row2['d'] - (float) $gl_row2['k'];
    echo sprintf("  - Audit Saldo Persediaan: Sub-Ledger=Rp %s | GL=Rp %s | Selisih=Rp %s\n",
        number_format($sub_inv, 2), number_format($gl_inv2, 2), number_format($sub_inv - $gl_inv2, 2));

    $repo = new LaporanRepository($conn);
    echo "  - Ringkasan Laba Bersih 2026 (Mei-Nov):\n";
    foreach ($repo->getPertumbuhanLabaData($owner_user_id, 2026, 'monthly', false) as $r) {
        if ($r['bulan'] >= 5 && $r['bulan'] <= 11) {
            echo sprintf("      Bulan %02d: Pend=Rp %13s | Beban=Rp %13s | Laba=Rp %13s\n",
                $r['bulan'],
                number_format((float) $r['total_pendapatan'], 2),
                number_format((float) $r['total_beban'], 2),
                number_format((float) $r['laba_bersih'], 2)
            );
        }
    }

    if ($execute) {
        $conn->commit();
        echo "\n[SUKSES] Perubahan telah di-COMMIT ke database.\n";

        if (class_exists('Redis')) {
            try {
                $r = new Redis();
                if (@$r->connect('127.0.0.1', 6379)) {
                    $keys = array_merge($r->keys('*report:growth:profit*') ?: [], $r->keys('*audit:results*') ?: []);
                    if ($keys) $r->del($keys);
                    echo "[SUKSES] Cache Redis dibersihkan (" . count($keys) . " keys).\n";
                }
            } catch (Throwable $e) {
                echo "[INFO] Gagal membersihkan Redis: " . $e->getMessage() . "\n";
            }
        }
    } else {
        $conn->rollback();
        echo "\n[DRY-RUN SELESAI] Semua perubahan di-ROLLBACK. Jalankan dengan --execute untuk menerapkan.\n";
    }
} catch (Throwable $e) {
    $conn->rollback();
    echo "\n[GAGAL - ROLLED BACK] " . $e->getMessage() . "\n";
    exit(1);
}
