<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';
require_once PROJECT_ROOT . '/includes/Repositories/LaporanRepository.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = Database::getInstance()->getConnection();
$user_id = 1;
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $post_action = $input['action'] ?? $action;
        switch ($post_action) {
            case 'save_config':
                save_shu_config($db, $user_id, $input);
                break;
            case 'post_shu_journal':
                post_shu_journal($db, $user_id, $input);
                break;
            case 'cancel_shu_journal':
                cancel_shu_journal($db, $user_id, $input);
                break;
            default:
                throw new Exception("Aksi POST tidak valid.");
        }
    } else {
        switch ($action) {
            case 'get_data':
                get_pembagian_shu_data($db, $user_id);
                break;
            case 'get_accounts':
                get_shu_accounts($db, $user_id);
                break;
            case 'get_history':
                get_shu_history($db, $user_id);
                break;
            case 'get_history_detail':
                get_shu_history_detail($db, $user_id);
                break;
            default:
                throw new Exception("Aksi tidak valid.");
        }
    }
} catch (Exception $e) {
    send_error_response($e->getMessage(), 400);
}

function get_pembagian_shu_data($db, $user_id)
{
    $tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');
    if ($tahun < 2000 || $tahun > 2100) {
        $tahun = (int)date('Y');
    }

    $repo = new LaporanRepository($db);
    $payload = $repo->getPembagianShuData($user_id, $tahun);
    send_json_response($payload);
}

function get_shu_accounts($db, $user_id)
{
    $stmt = $db->prepare("
        SELECT id, kode_akun, nama_akun, tipe_akun
        FROM accounts
        WHERE user_id = ? AND LENGTH(kode_akun) > 1
        ORDER BY kode_akun ASC
    ");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $accounts = stmt_fetch_all($stmt);
    $stmt->close();

    send_json_response($accounts);
}

function save_shu_config($db, $user_id, array $input)
{
    $anggota_pct = isset($input['anggota_percent']) ? (float)$input['anggota_percent'] : 40.0;
    $pengurus_pct = isset($input['pengurus_percent']) ? (float)$input['pengurus_percent'] : 20.0;
    $cadangan_pct = isset($input['cadangan_percent']) ? (float)$input['cadangan_percent'] : 40.0;

    foreach ([$anggota_pct, $pengurus_pct, $cadangan_pct] as $p) {
        if ($p < 0 || $p > 100) {
            throw new Exception("Persentase alokasi utama harus antara 0% dan 100%.");
        }
    }

    $roles_raw = $input['pengurus_roles'] ?? [];
    if (!is_array($roles_raw)) {
        throw new Exception("Format daftar pengurus & pengawas tidak valid.");
    }

    $clean_roles = [];
    foreach ($roles_raw as $r) {
        $jabatan = trim($r['jabatan'] ?? '');
        $nama = trim($r['nama'] ?? '');
        $kategori = ($r['kategori'] ?? 'Pengurus') === 'Pengawas' ? 'Pengawas' : 'Pengurus';
        $persen = isset($r['persen']) ? (float)$r['persen'] : 0.0;

        if ($jabatan === '' && $nama === '') continue;
        if ($persen < 0 || $persen > 100) {
            throw new Exception("Persentase jabatan '{$jabatan}' tidak valid.");
        }
        $clean_roles[] = [
            'jabatan' => $jabatan,
            'nama' => $nama,
            'kategori' => $kategori,
            'persen' => round($persen, 4),
        ];
    }

    $config = [
        'anggota_percent' => round($anggota_pct, 4),
        'pengurus_percent' => round($pengurus_pct, 4),
        'cadangan_percent' => round($cadangan_pct, 4),
        'pengurus_roles' => $clean_roles,
    ];

    $json = json_encode($config, JSON_UNESCAPED_UNICODE);
    $key = 'shu_config';
    $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param('ss', $key, $json);
    $stmt->execute();
    $stmt->close();

    send_json_response(['config' => $config, 'message' => 'Konfigurasi SHU berhasil disimpan.']);
}

function post_shu_journal($db, $user_id, array $input)
{
    $tahun = isset($input['tahun']) ? (int)$input['tahun'] : (int)date('Y');
    if ($tahun < 2000 || $tahun > 2100) throw new Exception("Tahun tidak valid.");

    $tanggal = trim($input['tanggal'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) throw new Exception("Format tanggal tidak valid.");

    $debit_acc_id = (int)($input['debit_account_id'] ?? 0);
    $credit_anggota_id = (int)($input['credit_anggota_id'] ?? 0);
    $credit_pengurus_id = (int)($input['credit_pengurus_id'] ?? 0);
    $credit_cadangan_id = (int)($input['credit_cadangan_id'] ?? 0);
    $pengurus_basis = ($input['pengurus_basis'] ?? 'pool') === 'configured' ? 'configured' : 'pool';

    if (!$debit_acc_id || !$credit_anggota_id || !$credit_pengurus_id || !$credit_cadangan_id) {
        throw new Exception("Seluruh akun Debit dan Kredit wajib dipilih.");
    }

    $repo = new LaporanRepository($db);
    $existing = $repo->getPostedShuJournal($user_id, $tahun);
    if ($existing) {
        throw new Exception("SHU Tahun {$tahun} sudah terposting ({$existing['nomor_referensi']}). Hapus jurnal tersebut terlebih dahulu jika ingin memposting ulang.");
    }

    $data = $repo->getPembagianShuData($user_id, $tahun);
    $s = $data['summary'];

    $anggota_amt = round((float)$s['anggota_pool'], 2);
    $pengurus_amt = $pengurus_basis === 'configured'
        ? round((float)$s['pengurus_configured_total'], 2)
        : round((float)$s['pengurus_pool'], 2);
    $cadangan_amt = round((float)$s['cadangan_pool'], 2);
    $total_debit = round($anggota_amt + $pengurus_amt + $cadangan_amt, 2);

    if ($total_debit <= 0) {
        throw new Exception("Total alokasi SHU tahun {$tahun} bernilai Rp 0 (laba bersih <= 0), tidak dapat diposting.");
    }

    $keterangan = trim($input['keterangan'] ?? '');
    if ($keterangan === '') {
        $keterangan = "Pembagian SHU Tahun {$tahun} (Anggota {$s['anggota_percent']}%, Pengurus/Pengawas, Cadangan {$s['cadangan_percent']}%) [SHU-{$tahun}]";
    } elseif (stripos($keterangan, "[SHU-{$tahun}]") === false) {
        $keterangan .= " [SHU-{$tahun}]";
    }

    // Agregasikan kredit per akun agar tidak ada baris ganda untuk akun yang sama
    $credit_lines = [];
    foreach ([
        [$credit_anggota_id, $anggota_amt],
        [$credit_pengurus_id, $pengurus_amt],
        [$credit_cadangan_id, $cadangan_amt],
    ] as [$acc_id, $amt]) {
        if ($amt <= 0) continue;
        if ($acc_id === $debit_acc_id) {
            throw new Exception("Akun Kredit tidak boleh sama dengan Akun Debit.");
        }
        $credit_lines[$acc_id] = round(($credit_lines[$acc_id] ?? 0) + $amt, 2);
    }

    $created_by = (int)($_SESSION['user_id'] ?? $user_id);
    $zero = 0.0;

    $db->begin_transaction();
    try {
        $stmt_je = $db->prepare("INSERT INTO jurnal_entries (user_id, tanggal, keterangan, created_by) VALUES (?, ?, ?, ?)");
        $stmt_je->bind_param('issi', $user_id, $tanggal, $keterangan, $created_by);
        $stmt_je->execute();
        $je_id = $db->insert_id;
        $stmt_je->close();

        $ref_no = "JRN-" . $je_id;

        $stmt_jd = $db->prepare("INSERT INTO jurnal_details (jurnal_entry_id, account_id, debit, kredit) VALUES (?, ?, ?, ?)");
        $stmt_gl = $db->prepare("
            INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'jurnal', ?)
        ");

        // Baris Debit Total SHU
        $stmt_jd->bind_param('iidd', $je_id, $debit_acc_id, $total_debit, $zero);
        $stmt_jd->execute();
        $stmt_gl->bind_param('isssiddii', $user_id, $tanggal, $keterangan, $ref_no, $debit_acc_id, $total_debit, $zero, $je_id, $created_by);
        $stmt_gl->execute();

        // Baris Kredit masing-masing bagian
        foreach ($credit_lines as $acc_id => $amt) {
            $stmt_jd->bind_param('iidd', $je_id, $acc_id, $zero, $amt);
            $stmt_jd->execute();
            $stmt_gl->bind_param('isssiddii', $user_id, $tanggal, $keterangan, $ref_no, $acc_id, $zero, $amt, $je_id, $created_by);
            $stmt_gl->execute();
        }

        $stmt_jd->close();
        $stmt_gl->close();

        // Simpan snapshot ke shu_history
        ensure_shu_history_table($db);
        $snapshot_json = json_encode([
            'summary' => $s,
            'pengurus_list' => $data['pengurus_list'] ?? [],
            'members' => $data['members'] ?? [],
        ], JSON_UNESCAPED_UNICODE);

        $stmt_hist = $db->prepare("
            INSERT INTO shu_history (
                user_id, tahun, tanggal, nomor_referensi, jurnal_entry_id,
                laba_bersih, anggota_percent, anggota_total,
                pengurus_percent, pengurus_total, cadangan_percent, cadangan_total,
                total_shu, keterangan, snapshot_json, status, posted_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?)
        ");
        $pengurus_eff_pct = $pengurus_basis === 'configured'
            ? (float)$s['pengurus_configured_percent']
            : (float)$s['pengurus_percent'];
        $stmt_hist->bind_param(
            'iissidddddddsssi',
            $user_id, $tahun, $tanggal, $ref_no, $je_id,
            $s['laba_bersih'], $s['anggota_percent'], $anggota_amt,
            $pengurus_eff_pct, $pengurus_amt, $s['cadangan_percent'], $cadangan_amt,
            $total_debit, $keterangan, $snapshot_json, $created_by
        );
        $stmt_hist->execute();
        $stmt_hist->close();

        $db->commit();
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }

    $redis = RedisManager::getInstance();
    if ($redis->isAvailable()) {
        try {
            $client = $redis->getClient();
            foreach (['*report:growth:profit*', '*audit:results*'] as $pattern) {
                $keys = $client->keys($pattern);
                if (!empty($keys)) $client->del($keys);
            }
        } catch (Throwable $e) {
            // Ignore Redis errors
        }
    }

    send_json_response([
        'journal_id' => $je_id,
        'nomor_referensi' => $ref_no,
        'nominal' => $total_debit,
        'tanggal' => $tanggal,
    ]);
}

function cancel_shu_journal($db, $user_id, array $input)
{
    $tahun = isset($input['tahun']) ? (int)$input['tahun'] : (int)date('Y');
    if ($tahun < 2000 || $tahun > 2100) throw new Exception("Tahun tidak valid.");

    $repo = new LaporanRepository($db);
    $existing = $repo->getPostedShuJournal($user_id, $tahun);
    if (!$existing) {
        throw new Exception("Belum ada jurnal pembagian SHU yang terposting untuk tahun {$tahun}.");
    }

    $ref_no = $existing['nomor_referensi'];
    $stmt_find = $db->prepare("
        SELECT ref_id
        FROM general_ledger
        WHERE user_id = ? AND ref_type = 'jurnal' AND nomor_referensi = ?
        LIMIT 1
    ");
    $stmt_find->bind_param('is', $user_id, $ref_no);
    $stmt_find->execute();
    $found = stmt_fetch_assoc($stmt_find);
    $stmt_find->close();

    if (!$found || empty($found['ref_id'])) {
        throw new Exception("Referensi jurnal {$ref_no} tidak ditemukan.");
    }
    $je_id = (int)$found['ref_id'];

    $db->begin_transaction();
    try {
        $stmt_gl = $db->prepare("DELETE FROM general_ledger WHERE user_id = ? AND ref_type = 'jurnal' AND ref_id = ? AND nomor_referensi = ?");
        $stmt_gl->bind_param('iis', $user_id, $je_id, $ref_no);
        $stmt_gl->execute();
        $stmt_gl->close();

        $stmt_jd = $db->prepare("DELETE FROM jurnal_details WHERE jurnal_entry_id = ?");
        $stmt_jd->bind_param('i', $je_id);
        $stmt_jd->execute();
        $stmt_jd->close();

        $stmt_je = $db->prepare("DELETE FROM jurnal_entries WHERE id = ? AND user_id = ?");
        $stmt_je->bind_param('ii', $je_id, $user_id);
        $stmt_je->execute();
        $stmt_je->close();

        // Tandai riwayat sebagai dibatalkan
        ensure_shu_history_table($db);
        $cancelled_by = (int)($_SESSION['user_id'] ?? $user_id);
        $stmt_hist_cancel = $db->prepare("
            UPDATE shu_history
            SET status = 'cancelled', cancelled_by = ?, cancelled_at = NOW()
            WHERE user_id = ? AND nomor_referensi = ? AND status = 'posted'
        ");
        $stmt_hist_cancel->bind_param('iis', $cancelled_by, $user_id, $ref_no);
        $stmt_hist_cancel->execute();
        $stmt_hist_cancel->close();

        $db->commit();
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }

    $redis = RedisManager::getInstance();
    if ($redis->isAvailable()) {
        try {
            $client = $redis->getClient();
            foreach (['*report:growth:profit*', '*audit:results*'] as $pattern) {
                $keys = $client->keys($pattern);
                if (!empty($keys)) $client->del($keys);
            }
        } catch (Throwable $e) {
            // Ignore Redis errors
        }
    }

    send_json_response([
        'nomor_referensi' => $ref_no,
        'tahun' => $tahun,
        'message' => "Posting SHU {$ref_no} berhasil dibatalkan.",
    ]);
}

function ensure_shu_history_table($db)
{
    $db->query("
        CREATE TABLE IF NOT EXISTS `shu_history` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL DEFAULT 1,
            `tahun` INT NOT NULL,
            `tanggal` DATE NOT NULL,
            `nomor_referensi` VARCHAR(50) NOT NULL,
            `jurnal_entry_id` INT DEFAULT NULL,
            `laba_bersih` DECIMAL(18,2) NOT NULL DEFAULT 0,
            `anggota_percent` DECIMAL(6,2) NOT NULL DEFAULT 0,
            `anggota_total` DECIMAL(18,2) NOT NULL DEFAULT 0,
            `pengurus_percent` DECIMAL(6,2) NOT NULL DEFAULT 0,
            `pengurus_total` DECIMAL(18,2) NOT NULL DEFAULT 0,
            `cadangan_percent` DECIMAL(6,2) NOT NULL DEFAULT 0,
            `cadangan_total` DECIMAL(18,2) NOT NULL DEFAULT 0,
            `total_shu` DECIMAL(18,2) NOT NULL DEFAULT 0,
            `keterangan` TEXT,
            `snapshot_json` LONGTEXT,
            `status` ENUM('posted', 'cancelled') NOT NULL DEFAULT 'posted',
            `posted_by` INT DEFAULT NULL,
            `posted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `cancelled_by` INT DEFAULT NULL,
            `cancelled_at` DATETIME DEFAULT NULL,
            INDEX `idx_shu_hist_user_tahun` (`user_id`, `tahun`),
            INDEX `idx_shu_hist_ref` (`nomor_referensi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function backfill_existing_shu_journals($db, $user_id)
{
    $stmt_gl = $db->prepare("
        SELECT gl.nomor_referensi, gl.ref_id, gl.tanggal, gl.keterangan, SUM(gl.debit) AS total_shu, gl.created_by
        FROM general_ledger gl
        WHERE gl.user_id = ?
          AND gl.ref_type = 'jurnal'
          AND (gl.keterangan LIKE '%Pembagian SHU Tahun %' OR gl.keterangan LIKE '%[SHU-%')
          AND NOT EXISTS (
              SELECT 1 FROM shu_history sh WHERE sh.user_id = gl.user_id AND sh.nomor_referensi = gl.nomor_referensi
          )
        GROUP BY gl.nomor_referensi, gl.ref_id, gl.tanggal, gl.keterangan, gl.created_by
    ");
    $stmt_gl->bind_param('i', $user_id);
    $stmt_gl->execute();
    $rows = stmt_fetch_all($stmt_gl);
    $stmt_gl->close();

    if (empty($rows)) return;

    $repo = new LaporanRepository($db);
    $stmt_ins = $db->prepare("
        INSERT INTO shu_history (
            user_id, tahun, tanggal, nomor_referensi, jurnal_entry_id,
            laba_bersih, anggota_percent, anggota_total,
            pengurus_percent, pengurus_total, cadangan_percent, cadangan_total,
            total_shu, keterangan, snapshot_json, status, posted_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?)
    ");

    foreach ($rows as $r) {
        $tahun = (int)date('Y', strtotime($r['tanggal']));
        if (preg_match('/\[SHU-(\d{4})\]/', $r['keterangan'], $m) || preg_match('/Tahun\s+(\d{4})/i', $r['keterangan'], $m)) {
            $tahun = (int)$m[1];
        }
        $data = $repo->getPembagianShuData($user_id, $tahun);
        $s = $data['summary'];
        $snapshot_json = json_encode([
            'summary' => $s,
            'pengurus_list' => $data['pengurus_list'] ?? [],
            'members' => $data['members'] ?? [],
        ], JSON_UNESCAPED_UNICODE);

        $je_id = (int)$r['ref_id'];
        $created_by = (int)($r['created_by'] ?: $user_id);
        $total_shu = (float)$r['total_shu'];

        $stmt_ins->bind_param(
            'iissidddddddsssi',
            $user_id, $tahun, $r['tanggal'], $r['nomor_referensi'], $je_id,
            $s['laba_bersih'], $s['anggota_percent'], $s['anggota_pool'],
            $s['pengurus_percent'], $s['pengurus_pool'], $s['cadangan_percent'], $s['cadangan_pool'],
            $total_shu, $r['keterangan'], $snapshot_json, $created_by
        );
        $stmt_ins->execute();
    }
    $stmt_ins->close();
}

function get_shu_history($db, $user_id)
{
    ensure_shu_history_table($db);
    backfill_existing_shu_journals($db, $user_id);

    $stmt = $db->prepare("
        SELECT id, tahun, tanggal, nomor_referensi, laba_bersih,
               anggota_percent, anggota_total, pengurus_percent, pengurus_total,
               cadangan_percent, cadangan_total, total_shu, keterangan,
               status, posted_at, cancelled_at
        FROM shu_history
        WHERE user_id = ?
        ORDER BY posted_at DESC, id DESC
    ");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $rows = stmt_fetch_all($stmt);
    $stmt->close();

    send_json_response($rows);
}

function get_shu_history_detail($db, $user_id)
{
    ensure_shu_history_table($db);
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if (!$id) throw new Exception("ID riwayat tidak valid.");

    $stmt = $db->prepare("
        SELECT id, tahun, tanggal, nomor_referensi, laba_bersih,
               anggota_percent, anggota_total, pengurus_percent, pengurus_total,
               cadangan_percent, cadangan_total, total_shu, keterangan,
               snapshot_json, status, posted_at, cancelled_at
        FROM shu_history
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('ii', $id, $user_id);
    $stmt->execute();
    $row = stmt_fetch_assoc($stmt);
    $stmt->close();

    if (!$row) throw new Exception("Riwayat tidak ditemukan.");

    $row['snapshot'] = json_decode($row['snapshot_json'] ?? '{}', true) ?: [];
    unset($row['snapshot_json']);
    send_json_response($row);
}
