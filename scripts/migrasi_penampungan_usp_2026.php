<?php
/**
 * Skrip Migrasi Produksi: Reklasifikasi Bantuan Dana USP & Sembako RAT (2026)
 * ke Akun Penampungan (2-2300 - Titipan / Penampungan Dana USP).
 *
 * Penggunaan (CLI saja):
 *   php scripts/migrasi_penampungan_usp_2026.php --dry-run   (simulasi tanpa mengubah DB)
 *   php scripts/migrasi_penampungan_usp_2026.php             (eksekusi permanen)
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

$dryRun = in_array('--dry-run', $argv ?? [], true);

$root = dirname(__DIR__);
require_once $root . '/includes/Config.php';
Config::load($root . '/.env');
require_once $root . '/includes/Database.php';

$db = Database::getInstance()->getConnection();

function findAccountId(mysqli $db, string $kode): ?int
{
    $stmt = $db->prepare("SELECT id FROM accounts WHERE kode_akun = ? LIMIT 1");
    $stmt->bind_param('s', $kode);
    $stmt->execute();
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $result = $found ? (int)$id : null;
    $stmt->close();
    return $result;
}

echo $dryRun ? "[DRY-RUN MODE - TIDAK ADA PERUBAHAN KE DB]\n" : "[PRODUCTION EXECUTION MODE]\n";

$liabilitasParentId = findAccountId($db, '2');
$pendapatanUspId    = findAccountId($db, '4-1600');
$bebanGajiId        = findAccountId($db, '6-1100');
$hutangVoucherId    = findAccountId($db, '2-2200');

if (!$liabilitasParentId || !$pendapatanUspId || !$bebanGajiId || !$hutangVoucherId) {
    fwrite(STDERR, "ERROR: Akun dasar (2 / 4-1600 / 6-1100 / 2-2200) tidak ditemukan di COA.\n");
    exit(1);
}

$db->begin_transaction();

try {
    // 0. Pastikan kolom bayar_voucher tersedia di tabel penjualan
    $colChk = $db->query("SHOW COLUMNS FROM penjualan LIKE 'bayar_voucher'");
    if ($colChk->num_rows === 0) {
        echo "0. Menambahkan kolom bayar_voucher ke tabel penjualan...\n";
        if (!$dryRun) {
            $db->query("ALTER TABLE penjualan ADD COLUMN bayar_voucher DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER bayar_wb");
            echo "   -> Kolom bayar_voucher ditambahkan.\n";
        }
    } else {
        echo "0. Kolom bayar_voucher sudah ada di tabel penjualan.\n";
    }

    // 1. Pastikan akun 2-2300 tersedia
    $penampunganId = findAccountId($db, '2-2300');
    if ($penampunganId) {
        echo "1. Akun 2-2300 sudah ada (id=$penampunganId).\n";
    } else {
        echo "1. Membuat akun 2-2300 - Titipan / Penampungan Dana USP...\n";
        if (!$dryRun) {
            $stmt = $db->prepare(
                "INSERT INTO accounts (user_id, parent_id, kode_akun, nama_akun, tipe_akun, saldo_normal, cash_flow_category, is_kas, saldo_awal, created_by, updated_by)
                 VALUES (1, ?, '2-2300', 'Titipan / Penampungan Dana USP', 'Liabilitas', 'Kredit', 'Operasi', 0, 0.00, 1, 1)"
            );
            $stmt->bind_param('i', $liabilitasParentId);
            $stmt->execute();
            $penampunganId = (int)$db->insert_id;
            $stmt->close();
            echo "   -> Berhasil dibuat (id=$penampunganId).\n";
        }
    }

    // 1b. Pastikan setting voucher_liability_account_id mengarah ke 2-2200 (Hutang Voucher)
    if (!$dryRun) {
        $stmtSet = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('voucher_liability_account_id', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $vStr = (string)$hutangVoucherId;
        $stmtSet->bind_param('s', $vStr);
        $stmtSet->execute();
        $stmtSet->close();
        echo "   -> Setting voucher_liability_account_id diset ke $hutangVoucherId (2-2200 Hutang Voucher).\n";
    }

    // 2. Cari semua transaksi/jurnal pada 4-1600 (atau 2-2300 khusus sembako/RAT) di tahun 2026
    $sourceAccs = array_filter([$pendapatanUspId, $penampunganId]);
    $inSrc = implode(',', $sourceAccs);
    $rowsToMoveResult = $db->query(
        "SELECT DISTINCT ref_type, ref_id, nomor_referensi, tanggal, account_id, kredit, debit, keterangan
         FROM general_ledger
         WHERE account_id IN ($inSrc) AND tanggal BETWEEN '2026-01-01' AND '2026-12-31'
         ORDER BY tanggal, ref_id"
    );
    $rowsToMove = [];
    while ($row = $rowsToMoveResult->fetch_assoc()) {
        $rowsToMove[] = $row;
    }

    $moveToVoucher = [];
    $moveToUsp     = [];
    foreach ($rowsToMove as $r) {
        $isVoucherRat = (bool)preg_match('/sembako|voucher|\brat\b/i', $r['keterangan'] ?? '');
        if ($isVoucherRat) {
            if ((int)$r['account_id'] !== $hutangVoucherId) {
                $moveToVoucher[] = $r;
            }
        } elseif ((int)$r['account_id'] === $pendapatanUspId) {
            $moveToUsp[] = $r;
        }
    }

    echo "2a. Ditemukan " . count($moveToUsp) . " entri bantuan gaji 4-1600 -> 2-2300.\n";
    echo "2b. Ditemukan " . count($moveToVoucher) . " entri sembako/voucher RAT -> 2-2200 (Hutang Voucher).\n";

    $applyReclass = function (array $rows, int $targetAccId) use ($db) {
        $tIds = [];
        $jIds = [];
        foreach ($rows as $r) {
            if ($r['ref_type'] === 'transaksi') {
                $tIds[] = (int)$r['ref_id'];
            } elseif ($r['ref_type'] === 'jurnal') {
                $jIds[] = (int)$r['ref_id'];
            }
        }
        if (!empty($tIds)) {
            $inT = implode(',', array_unique($tIds));
            $db->query("UPDATE transaksi SET account_id = $targetAccId, updated_by = 1 WHERE id IN ($inT)");
            $db->query("UPDATE general_ledger SET account_id = $targetAccId, updated_by = 1 WHERE ref_type = 'transaksi' AND ref_id IN ($inT) AND kredit > 0");
        }
        if (!empty($jIds)) {
            $inJ = implode(',', array_unique($jIds));
            $db->query("UPDATE jurnal_details SET account_id = $targetAccId WHERE jurnal_entry_id IN ($inJ) AND kredit > 0");
            $db->query("UPDATE general_ledger SET account_id = $targetAccId, updated_by = 1 WHERE ref_type = 'jurnal' AND ref_id IN ($inJ) AND kredit > 0");
        }
    };

    if (!$dryRun) {
        if (!empty($moveToUsp)) {
            $applyReclass($moveToUsp, $penampunganId);
            echo "   -> Reklasifikasi bantuan gaji ke 2-2300 selesai.\n";
        }
        if (!empty($moveToVoucher)) {
            $applyReclass($moveToVoucher, $hutangVoucherId);
            echo "   -> Reklasifikasi sembako/voucher RAT ke 2-2200 selesai.\n";
        }
    }

    // 3. Reklasifikasi beban gaji (6-1100 -> Debit 2-2300) sebesar Rp 11.000.000 (idempoten)
    $chkReclass = $db->query("SELECT COUNT(*) AS cnt FROM jurnal_entries WHERE tanggal BETWEEN '2026-01-01' AND '2026-12-31' AND keterangan LIKE 'Reklasifikasi Gaji Didanai USP%' AND status = 'aktif'");
    $existingReclass = (int)$chkReclass->fetch_assoc()['cnt'];

    $reclassPlan = [
        ['2026-01-05', 1000000, 'Reklasifikasi Gaji Didanai USP Jan 2026'],
        ['2026-02-03', 1000000, 'Reklasifikasi Gaji Didanai USP Feb 2026'],
        ['2026-03-02', 1000000, 'Reklasifikasi Gaji Didanai USP Mar 2026'],
        ['2026-05-04',  400000, 'Reklasifikasi Gaji Didanai USP Mei 2026 (Bagian 1)'],
        ['2026-06-02',  600000, 'Reklasifikasi Gaji Didanai USP Mei-Jun 2026 (Bagian 2)'],
        ['2026-07-01', 1930000, 'Reklasifikasi Gaji Didanai USP Jul 2026 (Bagian 1)'],
        ['2026-08-04',   70000, 'Reklasifikasi Gaji Didanai USP Jul 2026 (Bagian 2)'],
        ['2026-08-04', 1000000, 'Reklasifikasi Gaji Didanai USP Ags 2026'],
        ['2026-10-01', 2000000, 'Reklasifikasi Gaji Didanai USP Sep-Okt 2026'],
        ['2026-11-02', 1000000, 'Reklasifikasi Gaji Didanai USP Nov 2026'],
        ['2026-12-01', 1000000, 'Reklasifikasi Gaji Didanai USP Des 2026'],
    ];

    if ($existingReclass > 0) {
        echo "3. Jurnal reklasifikasi gaji USP sudah ada ($existingReclass entri), dilewati agar tidak ganda.\n";
    } else {
        echo "3. Membuat " . count($reclassPlan) . " jurnal reklasifikasi gaji USP (Total Rp 11.000.000)...\n";
        if (!$dryRun) {
            $stmtJe = $db->prepare("INSERT INTO jurnal_entries (user_id, tanggal, keterangan, created_by, updated_by, status) VALUES (1, ?, ?, 1, 1, 'aktif')");
            $stmtJd = $db->prepare("INSERT INTO jurnal_details (jurnal_entry_id, account_id, debit, kredit) VALUES (?, ?, ?, ?)");
            $stmtGl = $db->prepare("INSERT INTO general_ledger (user_id, unit, tanggal, keterangan, created_by, updated_by, nomor_referensi, account_id, debit, kredit, ref_id, ref_type) VALUES (1, 'toko', ?, ?, 1, 1, ?, ?, ?, ?, ?, 'jurnal')");

            $zero = 0.00;
            foreach ($reclassPlan as [$tgl, $amt, $ket]) {
                $stmtJe->bind_param('ss', $tgl, $ket);
                $stmtJe->execute();
                $jeId = (int)$db->insert_id;
                $ref  = 'JRN-' . $jeId;
                $famt = (float)$amt;

                // Debit 2-2300
                $stmtJd->bind_param('iidd', $jeId, $penampunganId, $famt, $zero);
                $stmtJd->execute();
                $stmtGl->bind_param('sssiddi', $tgl, $ket, $ref, $penampunganId, $famt, $zero, $jeId);
                $stmtGl->execute();

                // Kredit 6-1100
                $stmtJd->bind_param('iidd', $jeId, $bebanGajiId, $zero, $famt);
                $stmtJd->execute();
                $stmtGl->bind_param('sssiddi', $tgl, $ket, $ref, $bebanGajiId, $zero, $famt, $jeId);
                $stmtGl->execute();
            }

            $stmtJe->close();
            $stmtJd->close();
            $stmtGl->close();
            echo "   -> Selesai membuat 11 jurnal reklasifikasi.\n";
        }
    }

    if ($dryRun) {
        $db->rollback();
        echo "\n[DRY-RUN SELESAI - TIDAK ADA DATA YANG DIUBAH]\n";
    } else {
        $db->commit();
        echo "\n[COMMIT BERHASIL]\n";

        // 4. Ringkasan verifikasi akhir
        $checkIds = implode(',', array_filter([$pendapatanUspId, $bebanGajiId, $penampunganId, $hutangVoucherId]));
        $res = $db->query(
            "SELECT a.kode_akun, a.nama_akun, COALESCE(SUM(gl.debit),0) d, COALESCE(SUM(gl.kredit),0) k
             FROM accounts a
             LEFT JOIN general_ledger gl ON gl.account_id = a.id AND gl.tanggal BETWEEN '2026-01-01' AND '2026-12-31'
             WHERE a.id IN ($checkIds)
             GROUP BY a.id ORDER BY a.kode_akun"
        );
        echo "\n=== RINGKASAN SALDO 2026 ===\n";
        while ($row = $res->fetch_assoc()) {
            echo sprintf("%s %s | D: %s | K: %s\n",
                $row['kode_akun'], $row['nama_akun'],
                number_format((float)$row['d'], 0, ',', '.'),
                number_format((float)$row['k'], 0, ',', '.')
            );
        }
    }
} catch (Throwable $e) {
    $db->rollback();
    fwrite(STDERR, "ROLLBACK ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
