<?php
header('Content-Type: application/json');

// Muat komponen inti aplikasi
require_once __DIR__ . '/../includes/bootstrap.php';

$db = Database::getInstance()->getConnection();
$user_id = 1; // Default global owner

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_all':
        get_all_penjualan($db);
        break;
    case 'store':
        store_penjualan($db);
        break;
    case 'get_detail':
        get_penjualan_detail($db);
        break;
    case 'search_produk':
        search_produk($db);
        break;
    case 'search_member':
        search_member($db);
        break;
    case 'void':
        void_penjualan($db);
        break;
    case 'update':
        update_penjualan($db);
        break;
    case 'member_purchase_history':
        member_purchase_history($db);
        break;
    case 'get_voucher_balance':
        get_voucher_balance($db);
        break;
    default:
        send_error_response('Aksi tidak valid.', 405);
        break;
}

function get_voucher_balance_data($db, $user_id = 1)
{
    $acc_id = get_setting('voucher_liability_account_id', null, $db);
    if (!$acc_id) {
        return ['configured' => false, 'account_id' => null, 'kode_akun' => null, 'nama_akun' => null, 'balance' => 0.0];
    }

    $acc_id = (int)$acc_id;
    $stmt = $db->prepare("SELECT id, kode_akun, nama_akun, saldo_awal FROM accounts WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->bind_param('ii', $acc_id, $user_id);
    $stmt->execute();
    $acc = stmt_fetch_assoc($stmt);
    $stmt->close();

    if (!$acc) {
        return ['configured' => false, 'account_id' => null, 'kode_akun' => null, 'nama_akun' => null, 'balance' => 0.0];
    }

    $stmt_gl = $db->prepare("SELECT COALESCE(SUM(kredit - debit), 0) AS net_gl FROM general_ledger WHERE account_id = ? AND user_id = ?");
    $stmt_gl->bind_param('ii', $acc_id, $user_id);
    $stmt_gl->execute();
    $gl_row = stmt_fetch_assoc($stmt_gl);
    $stmt_gl->close();

    $balance = (float)$acc['saldo_awal'] + (float)($gl_row['net_gl'] ?? 0);

    return [
        'configured' => true,
        'account_id' => (int)$acc['id'],
        'kode_akun' => $acc['kode_akun'],
        'nama_akun' => $acc['nama_akun'],
        'balance' => $balance,
    ];
}

function get_voucher_balance($db)
{
    try {
        $data = get_voucher_balance_data($db, 1);
        echo json_encode(['status' => 'success', 'data' => $data]);
    } catch (Exception $e) {
        send_error_response('Gagal mengambil saldo voucher: ' . $e->getMessage(), 500);
    }
}

function get_all_penjualan($db)
{
    try {
        $user_id = 1; // ID Pemilik Data (Toko)
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 10;
        $searchTerm = $_GET['search'] ?? '';
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';
        $paymentMethod = $_GET['payment_method'] ?? '';
        $status = $_GET['status'] ?? '';
        $offset = ($page - 1) * $limit;

        $sql = "SELECT p.id, p.nomor_referensi, p.tanggal_penjualan, p.customer_name, p.total, p.status, p.payment_method, u.username 
                FROM penjualan p
                LEFT JOIN users u ON p.created_by = u.id";
        $countSql = "SELECT COUNT(p.id) as total FROM penjualan p LEFT JOIN users u ON p.created_by = u.id";
        $sumSql = "SELECT SUM(p.total) as total_value FROM penjualan p LEFT JOIN users u ON p.created_by = u.id";

        $whereClauses = [];
        $params = [];
        $types = "";

        if (!empty($searchTerm)) {
            $search = "%{$searchTerm}%";
            $whereClauses[] = "(p.nomor_referensi LIKE ? OR p.customer_name LIKE ? OR u.username LIKE ? 
                               OR EXISTS (
                                   SELECT 1 FROM penjualan_details pd 
                                   WHERE pd.penjualan_id = p.id AND (
                                       pd.deskripsi_item LIKE ? 
                                       OR EXISTS (SELECT 1 FROM items i WHERE i.id = pd.item_id AND pd.item_type = 'normal' AND (i.sku LIKE ? OR i.barcode LIKE ?))
                                       OR EXISTS (SELECT 1 FROM consignment_items ci WHERE ci.id = pd.item_id AND pd.item_type = 'consignment' AND (ci.sku LIKE ? OR ci.barcode LIKE ?))
                                   )
                               ))";
            for ($i = 0; $i < 8; $i++) {
                $params[] = $search;
            }
            $types .= "ssssssss";
        }

        if (!empty($startDate)) {
            $whereClauses[] = "p.tanggal_penjualan >= ?";
            $params[] = $startDate . " 00:00:00";
            $types .= "s";
        }

        if (!empty($endDate)) {
            $whereClauses[] = "p.tanggal_penjualan <= ?";
            $params[] = $endDate . " 23:59:59";
            $types .= "s";
        }

        if (!empty($paymentMethod)) {
            if ($paymentMethod === 'potong_saldo') {
                $whereClauses[] = "p.bayar_wb > 0";
            } elseif ($paymentMethod === 'voucher') {
                $whereClauses[] = "(p.bayar_voucher > 0 OR p.payment_method = 'voucher')";
            } else {
                $whereClauses[] = "p.payment_method = ?";
                $params[] = $paymentMethod;
                $types .= "s";
            }
        }

        if (!empty($status)) {
            $whereClauses[] = "p.status = ?";
            $params[] = $status;
            $types .= "s";
        }

        if (!empty($whereClauses)) {
            $where = " WHERE " . implode(" AND ", $whereClauses);
            $sql .= $where;
            $countSql .= $where;
            $sumSql .= $where;
        }

        $sql .= " ORDER BY p.tanggal_penjualan DESC, p.id DESC LIMIT ? OFFSET ?";

        // ── Logika Caching Redis ───────────────────────────────────────
        $cache_key = "sales:list:{$user_id}:" . md5($sql . implode('', $params) . "_{$limit}_{$offset}");
        check_redis_cache($cache_key);

        $stmt = $db->prepare($sql);
        $countStmt = $db->prepare($countSql);
        $sumStmt = $db->prepare($sumSql);

        if (!empty($params)) {
            $countStmt->bind_param($types, ...$params);
            $sumStmt->bind_param($types, ...$params);
        }

        $mainParams = array_merge($params, [$limit, $offset]);
        $mainTypes = $types . "ii";
        $stmt->bind_param($mainTypes, ...$mainParams);

        $stmt->execute();
        $data = stmt_fetch_all($stmt);
        $stmt->close();

        $countStmt->execute();
        $countResult = stmt_fetch_assoc($countStmt);
        $total = $countResult['total'];
        $countStmt->close();

        $sumStmt->execute();
        $sumResult = stmt_fetch_assoc($sumStmt);
        $totalValue = (float)($sumResult['total_value'] ?? 0);
        $sumStmt->close();

        send_json_response([
            'data' => $data,
            'total_value' => $totalValue,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => ceil($total / $limit),
                'total_records' => $total,
                'limit' => $limit
            ]
        ], $cache_key, 300);

    } catch (Exception $e) {
        send_error_response('Gagal mengambil data: ' . $e->getMessage(), 500);
    }
}

function store_penjualan($db)
{
    $data = json_decode(file_get_contents('php://input'), true);

    if (empty($data['tanggal']) || empty($data['items']) || !is_array($data['items'])) {
        send_error_response('Data tidak lengkap.', 400);
    }

    // Extract variables early (Pindahkan definisi variabel ke atas agar bisa divalidasi)
    $tanggal = $data['tanggal'];

    // Pastikan tanggal selalu memiliki waktu transaksi yang akurat (tidak boleh 00:00:00)
    $timestamp = strtotime($tanggal);
    if ($timestamp !== false) {
        // Cek jika panjang string hanya tanggal (10 char) atau jamnya tepat 00:00:00
        if (strlen(trim($tanggal)) <= 10 || date('H:i:s', $timestamp) === '00:00:00') {
            $tanggal = date('Y-m-d', $timestamp) . ' ' . date('H:i:s');
        }
    }

    $customer_name = $data['customer_name'] ?? 'Umum';
    $subtotal = $data['subtotal'];
    $discount = $data['discount'];
    $total = $data['total'];
    $bayar = (float) ($data['bayar'] ?? 0);
    $bayar_wb = (float) ($data['bayar_wb'] ?? 0);
    $bayar_voucher = (float) ($data['bayar_voucher'] ?? 0);
    $anggota_id = !empty($data['anggota_id']) ? (int) $data['anggota_id'] : null;
    $kembali = $data['kembali'];
    $keterangan = isset($data['catatan']) ? trim($data['catatan']) : '';
    $user_id = 1; // ID Pemilik Data (Toko)
    $logged_in_user_id = (int) $_SESSION['user_id']; // ID User yang login (Actor)
    $payment_method = $data['payment_method'] ?? 'cash';
    $payment_account_id = $data['payment_account_id'] ?? null;
    $is_hutang = ($payment_method === 'hutang');

    // Backward compatibility: jika metode bayar voucher tanpa nominal terpisah
    if ($payment_method === 'voucher' && $bayar_voucher <= 0 && $bayar > 0) {
        $bayar_voucher = min($bayar, max(0, (float)$total - $bayar_wb));
        $bayar = max(0, $bayar - $bayar_voucher);
    }

    $db->begin_transaction();

    try {
        // Validasi Saldo WB jika digunakan
        if ($bayar_wb > 0) {
            if (!$anggota_id)
                throw new Exception("Anggota harus dipilih untuk menggunakan Saldo WB.");
            $stmt_cek = $db->prepare("SELECT saldo_wajib_belanja FROM anggota WHERE id = ?");
            $stmt_cek->bind_param('i', $anggota_id);
            $stmt_cek->execute();
            $stmt_cek_res = stmt_fetch_assoc($stmt_cek);
            $saldo_wb = $stmt_cek_res ? $stmt_cek_res['saldo_wajib_belanja'] : 0;
            if ($saldo_wb < $bayar_wb)
                throw new Exception("Saldo Wajib Belanja tidak mencukupi.");
            $stmt_cek->close();
        }

        // Validasi Voucher jika digunakan
        if ($bayar_voucher > 0 || $payment_method === 'voucher') {
            if (!$anggota_id) {
                throw new Exception("Anggota harus dipilih untuk pembayaran menggunakan Voucher.");
            }
            $voucherInfo = get_voucher_balance_data($db, $user_id);
            if (!$voucherInfo['configured']) {
                throw new Exception("Akun Penampungan / Voucher belum diatur di Pengaturan Akuntansi.");
            }
            if ($bayar_voucher > 0 && round($bayar_voucher, 2) > round($voucherInfo['balance'], 2)) {
                throw new Exception("Saldo penampungan voucher tidak mencukupi. Sisa saldo: Rp " . number_format(max(0, $voucherInfo['balance']), 0, ',', '.'));
            }
        }

        // Validasi Hutang atau Kurang Bayar
        $is_kurang_bayar = round($bayar + $bayar_wb + $bayar_voucher, 2) < round($total, 2);
        if ($is_kurang_bayar) {
            $is_hutang = true;
            $payment_method = 'hutang';
        }

        if ($is_hutang && empty($anggota_id)) {
            throw new Exception("Untuk pembayaran Hutang atau kurang bayar, Anggota wajib dipilih.");
        }

        // 1. Generate Nomor Faktur (lebih robust untuk mencegah duplikat)
        $tanggal_transaksi = $tanggal;
        $date_for_prefix = date('Ymd', strtotime($tanggal_transaksi));
        $prefix = "INV/{$date_for_prefix}/";

        // Cari nomor referensi terakhir untuk hari transaksi untuk menentukan urutan berikutnya
        $stmt_last_ref = $db->prepare("SELECT nomor_referensi FROM penjualan WHERE nomor_referensi LIKE ? ORDER BY nomor_referensi DESC LIMIT 1");
        $like_prefix = $prefix . '%';
        $stmt_last_ref->bind_param('s', $like_prefix);
        $stmt_last_ref->execute();
        $last_ref_result = stmt_fetch_assoc($stmt_last_ref);
        $stmt_last_ref->close();

        $sequence = 1;
        if ($last_ref_result) {
            $last_sequence = (int) substr($last_ref_result['nomor_referensi'], -4);
            $sequence = $last_sequence + 1;
        }
        $nomor_referensi = $prefix . str_pad($sequence, 4, '0', STR_PAD_LEFT);

        // 2. Insert ke tabel 'penjualan'
        // Tambahkan info metode pembayaran ke keterangan jika bukan tunai
        // (Opsional: jika tabel penjualan punya kolom payment_method, simpan di sana)
        if ($payment_method !== 'cash' && $payment_method !== 'hutang') {
            $keterangan = trim("[" . strtoupper($payment_method) . "] " . $keterangan);
        }

        if (empty($keterangan)) {
            $keterangan = "Penjualan " . $nomor_referensi;
        }

        $stmt = $db->prepare(
            "INSERT INTO penjualan (user_id, customer_id, nomor_referensi, tanggal_penjualan, customer_name, subtotal, discount, total, bayar, bayar_wb, bayar_voucher, kembali, keterangan, created_by, payment_method) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('iisssdddddddsis', $user_id, $anggota_id, $nomor_referensi, $tanggal, $customer_name, $subtotal, $discount, $total, $bayar, $bayar_wb, $bayar_voucher, $kembali, $keterangan, $logged_in_user_id, $payment_method);
        $stmt->execute();
        $penjualanId = $stmt->insert_id;
        $stmt->close();

        // 3. Insert ke tabel 'penjualan_detail' dan update stok
        $detailStmt = $db->prepare(
            "INSERT INTO penjualan_details (penjualan_id, item_id, deskripsi_item, price, quantity, discount, subtotal, item_type, cost_price) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)" 
        );
        $updateStokStmt = $db->prepare("UPDATE items SET stok = stok - ? WHERE id = ? AND user_id = ?");
        $kartuStokStmt = $db->prepare("INSERT INTO kartu_stok (tanggal, item_id, debit, kredit, keterangan, ref_id, source, user_id) VALUES (?, ?, 0, ?, ?, ?, 'penjualan', ?)");

        // Akun-akun konsinyasi (ambil sekali saja)
        $consignment_settings = [
            'kas_acc_id' => get_setting('consignment_cash_account', null, $db),
            'revenue_acc_id' => get_setting('consignment_revenue_account', null, $db),
            'cogs_acc_id' => get_setting('consignment_cogs_account', null, $db),
            'payable_acc_id' => get_setting('consignment_payable_account', null, $db),
            'inventory_acc_id' => get_setting('consignment_inventory_account', null, $db)
        ];

        // Define default account IDs for normal items
        $default_revenue_acc_id = get_setting('default_sales_revenue_account_id', null, $db);
        $default_cogs_acc_id = get_setting('default_cogs_account_id', null, $db);
        $default_inventory_acc_id = get_setting('default_inventory_account_id', null, $db);

        $revenue_totals = [];
        $normal_cogs_totals = [];
        $normal_inventory_totals = [];
        $consignment_journal_entries = []; // Untuk entri HPP/Inventory konsinyasi individual

        foreach ($data['items'] as $item) {
            $item_type = $item['item_type'] ?? 'normal';

            if ($item_type === 'normal') {
                // 1. Logika Barang Normal
                $stokCheckStmt = $db->prepare("SELECT stok, harga_beli, revenue_account_id, inventory_account_id, cogs_account_id FROM items WHERE id = ? FOR UPDATE");
                $stokCheckStmt->bind_param('i', $item['id']);
                $stokCheckStmt->execute();
                $item_db = stmt_fetch_assoc($stokCheckStmt);
                $stokCheckStmt->close();

                if (!$item_db)
                    throw new Exception("Barang '{$item['nama']}' tidak ditemukan.");
                if ($item_db['stok'] < $item['qty'])
                    throw new Exception("Stok untuk '{$item['nama']}' tidak mencukupi.");

                // Update Stok & Kartu Stok
                $updateStokStmt->bind_param('iii', $item['qty'], $item['id'], $user_id);
                $updateStokStmt->execute();
                $ksKeterangan = "Penjualan #{$nomor_referensi}";
                $kartuStokStmt->bind_param('siisii', $tanggal, $item['id'], $item['qty'], $ksKeterangan, $penjualanId, $user_id);
                $kartuStokStmt->execute();

                // Group Accounting Totals
                $rev_acc = $item_db['revenue_account_id'] ?? $default_revenue_acc_id;
                $inv_acc = $item_db['inventory_account_id'] ?? $default_inventory_acc_id;
                $cogs_acc = $item_db['cogs_account_id'] ?? $default_cogs_acc_id;

                if (!$rev_acc || !$inv_acc || !$cogs_acc)
                    throw new Exception("Akun default akuntansi belum lengkap.");

                if (!isset($revenue_totals[$rev_acc]))
                    $revenue_totals[$rev_acc] = 0;
                $revenue_totals[$rev_acc] += ($item['harga'] * $item['qty']);

                $hpp_val = $item['qty'] * (float) $item_db['harga_beli'];
                if (!isset($normal_cogs_totals[$cogs_acc]))
                    $normal_cogs_totals[$cogs_acc] = 0;
                $normal_cogs_totals[$cogs_acc] += $hpp_val;

                if (!isset($normal_inventory_totals[$inv_acc]))
                    $normal_inventory_totals[$inv_acc] = 0;
                $normal_inventory_totals[$inv_acc] += $hpp_val;

                $current_cost = (float)$item_db['harga_beli'];

            } else {
                // 2. Logika Barang Konsinyasi (Hitung stok aktual: awal + restock - terjual di GL)
                $stmt_cons = $db->prepare("
                    SELECT ci.*, s.nama_pemasok,
                        (
                            ci.stok_awal 
                            + COALESCE((SELECT SUM(qty) FROM consignment_restocks WHERE consignment_item_id = ci.id), 0)
                            - COALESCE((SELECT SUM(IF(debit > 0, -qty, qty)) FROM general_ledger WHERE consignment_item_id = ci.id AND ref_type IN ('jurnal', 'penjualan') AND account_id = ?), 0)
                        ) as stok_saat_ini
                    FROM consignment_items ci 
                    JOIN suppliers s ON ci.supplier_id = s.id 
                    WHERE ci.id = ?
                ");
                $stmt_cons->bind_param('ii', $consignment_settings['payable_acc_id'], $item['id']);
                $stmt_cons->execute();
                $item_cons = stmt_fetch_assoc($stmt_cons);
                $stmt_cons->close();

                if (!$item_cons)
                    throw new Exception("Barang konsinyasi '{$item['nama']}' tidak ditemukan.");

                if ($item_cons['stok_saat_ini'] < $item['qty'])
                    throw new Exception("Stok konsinyasi untuk '{$item['nama']}' tidak mencukupi (Tersedia: {$item_cons['stok_saat_ini']}).");

                foreach ($consignment_settings as $key => $val) {
                    if (empty($val))
                        throw new Exception("Pengaturan akun konsinyasi ($key) belum diatur.");
                }

                // NEW LOGIC: Separate Commission from Purchase Price
                $total_harga_beli = $item['qty'] * (float) $item_cons['harga_beli'];
                $komisi = ($item['harga'] * $item['qty']) - $total_harga_beli; // Gunakan Gross agar balance dengan Debit Diskon

                // Group Commission Revenue
                $cons_rev_acc = $consignment_settings['revenue_acc_id'];
                if (!isset($revenue_totals[$cons_rev_acc]))
                    $revenue_totals[$cons_rev_acc] = 0;
                $revenue_totals[$cons_rev_acc] += $komisi;

                // Individual Entries for Payable (Utang Titipan)
                $consignment_journal_entries[] = [
                    'consignment_item_id' => $item['id'],
                    'qty' => $item['qty'],
                    'payable_acc_id' => $consignment_settings['payable_acc_id'],
                    'amount' => $total_harga_beli,
                    'desc' => "Penjualan Konsinyasi: {$item['qty']} x {$item['nama']} ({$item_cons['nama_pemasok']})"
                ];
                $current_cost = (float)$item_cons['harga_beli'];
            }

            $detailStmt->bind_param('iisdiddsd', $penjualanId, $item['id'], $item['nama'], $item['harga'], $item['qty'], $item['discount'], $item['subtotal'], $item_type, $current_cost);
            $detailStmt->execute();
        }
        $detailStmt->close();
        $updateStokStmt->close();
        $kartuStokStmt->close();

        // Integrasi Keuangan
        $stmt_gl = $db->prepare("INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, consignment_item_id, qty, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'penjualan', ?, ?, ?)");
        $zero = 0.00;
        $null_val = null;

        // A. Handle WB Payment
        if ($bayar_wb > 0) {
            $stmt_upd_wb = $db->prepare("UPDATE anggota SET saldo_wajib_belanja = saldo_wajib_belanja - ? WHERE id = ?");
            $stmt_upd_wb->bind_param('di', $bayar_wb, $anggota_id);
            $stmt_upd_wb->execute();
            $stmt_upd_wb->close();

            $ket_wb = "Pembayaran Belanja #$nomor_referensi";
            $stmt_log_wb = $db->prepare("INSERT INTO transaksi_wajib_belanja (user_id, anggota_id, tanggal, jenis, jumlah, metode_pembayaran, keterangan, nomor_referensi, created_by) VALUES (?, ?, ?, 'belanja', ?, 'potong_saldo', ?, ?, ?)");
            $stmt_log_wb->bind_param('iisdssi', $user_id, $anggota_id, $tanggal, $bayar_wb, $ket_wb, $nomor_referensi, $logged_in_user_id);
            $stmt_log_wb->execute();
            $stmt_log_wb->close();

            $akun_utang_wb = get_setting('wajib_belanja_liability_account_id', null, $db);
            if ($akun_utang_wb) {
                $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $ket_wb, $nomor_referensi, $akun_utang_wb, $bayar_wb, $zero, $penjualanId, $null_val, $null_val, $logged_in_user_id);
                $stmt_gl->execute();
            }
        }

        // A2. Debit Akun Penampungan / Voucher (Jika ada bayar_voucher)
        if ($bayar_voucher > 0) {
            $voucherInfo = get_voucher_balance_data($db, $user_id);
            if (!$voucherInfo['configured']) {
                throw new Exception("Akun Penampungan / Voucher belum diatur di Pengaturan Akuntansi.");
            }
            if (round($bayar_voucher, 2) > round($voucherInfo['balance'], 2)) {
                throw new Exception("Saldo penampungan voucher tidak mencukupi. Sisa saldo: Rp " . number_format(max(0, $voucherInfo['balance']), 0, ',', '.'));
            }
            $ket_voucher = "Pembayaran Voucher #$nomor_referensi ($customer_name)";
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $ket_voucher, $nomor_referensi, $voucherInfo['account_id'], $bayar_voucher, $zero, $penjualanId, $null_val, $null_val, $logged_in_user_id);
            $stmt_gl->execute();
        }

        // B. Debit Kas / Piutang
        if ($is_hutang) {
            $cash_portion = max(0, $bayar);
            $piutang_portion = max(0, $total - $bayar - $bayar_wb - $bayar_voucher);
        } else {
            $cash_portion = max(0, $total - $bayar_wb - $bayar_voucher);
            $piutang_portion = 0;
        }

        $debit_acc_id = ($payment_method === 'cash' || $is_hutang || $payment_method === 'voucher')
            ? get_setting('default_sales_cash_account_id', null, $db)
            : ($payment_account_id ?: get_setting('default_sales_cash_account_id', null, $db));

        if ($cash_portion > 0) {
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $keterangan, $nomor_referensi, $debit_acc_id, $cash_portion, $zero, $penjualanId, $null_val, $null_val, $logged_in_user_id);
            $stmt_gl->execute();
        }
        if ($piutang_portion > 0) {
            $piutang_acc_id = get_setting('sales_receivable_account_id', null, $db);
            $ket_piutang = "Piutang Anggota: " . $customer_name;
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $ket_piutang, $nomor_referensi, $piutang_acc_id, $piutang_portion, $zero, $penjualanId, $null_val, $null_val, $logged_in_user_id);
            $stmt_gl->execute();
        }

        // B2. Debit Potongan Penjualan (Jika ada diskon global)
        if ($discount > 0) {
            $discount_acc_id = get_setting('sales_discount_account_id', null, $db);
            if ($discount_acc_id) {
                $ket_discount = "Potongan Penjualan #" . $nomor_referensi;
                $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $ket_discount, $nomor_referensi, $discount_acc_id, $discount, $zero, $penjualanId, $null_val, $null_val, $logged_in_user_id);
                $stmt_gl->execute();
            }
        }

        // C. Credit Revenue (Aggregated)
        foreach ($revenue_totals as $acc_id => $amount) {
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $keterangan, $nomor_referensi, $acc_id, $zero, $amount, $penjualanId, $null_val, $null_val, $logged_in_user_id);
            $stmt_gl->execute();
        }

        // D. Jurnal Stok - Normal (Aggregated)
        $hpp_ket = "HPP Penjualan #{$nomor_referensi}";
        foreach ($normal_cogs_totals as $acc_id => $amount) {
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $hpp_ket, $nomor_referensi, $acc_id, $amount, $zero, $penjualanId, $null_val, $null_val, $logged_in_user_id);
            $stmt_gl->execute();
        }
        foreach ($normal_inventory_totals as $acc_id => $amount) {
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $hpp_ket, $nomor_referensi, $acc_id, $zero, $amount, $penjualanId, $null_val, $null_val, $logged_in_user_id);
            $stmt_gl->execute();
        }

        // E. Jurnal Stok - Konsinyasi (Individual per Item)
        foreach ($consignment_journal_entries as $ent) {
            // (Cr) Utang Konsinyasi (Utang Titipan)
            $stmt_gl->bind_param('isssiddiiii', $user_id, $tanggal, $ent['desc'], $nomor_referensi, $ent['payable_acc_id'], $zero, $ent['amount'], $penjualanId, $ent['consignment_item_id'], $ent['qty'], $logged_in_user_id);
            $stmt_gl->execute();
        }

        $stmt_gl->close();
        $db->commit();
        
        RedisManager::getInstance()->flushReports();
        RedisManager::getInstance()->flushSearchCache();
        
        send_json_response(['message' => 'Transaksi penjualan berhasil disimpan.', 'id' => $penjualanId]);
    } catch (Exception $e) {
        if (isset($db) && method_exists($db, 'in_transaction') && $db->in_transaction()) $db->rollback();
        send_error_response($e->getMessage(), 500);
    }
}

function void_penjualan($db)
{
    $data = json_decode(file_get_contents('php://input'), true);
    $id = $data['id'] ?? 0;
    $user_id = 1; // ID Pemilik Data (Toko)
    $logged_in_user_id = (int) $_SESSION['user_id'];

    if (!$id) {
        send_error_response('ID transaksi tidak valid.', 400);
    }

    $db->begin_transaction();

    try {
        // 1. Ambil data transaksi yang akan dibatalkan
        $stmt = $db->prepare("SELECT * FROM penjualan WHERE id = ? AND user_id = ? FOR UPDATE");
        $stmt->bind_param('ii', $id, $user_id);
        $stmt->execute();
        $penjualan = stmt_fetch_assoc($stmt);
        $stmt->close();

        if (!$penjualan)
            throw new Exception("Transaksi tidak ditemukan.");
        if ($penjualan['status'] === 'void')
            throw new Exception("Transaksi sudah pernah dibatalkan.");

        // Cek periode lock
        check_period_lock($penjualan['tanggal_penjualan'], $db);

        // 2. Ambil detail item penjualan
        $stmt_details = $db->prepare("SELECT * FROM penjualan_details WHERE penjualan_id = ?");
        $stmt_details->bind_param('i', $id);
        $stmt_details->execute();
        $details = stmt_fetch_all($stmt_details);
        $stmt_details->close();

        // 3. Kembalikan stok barang (Hanya untuk tipe NORMAL)
        $stmt_update_stok = $db->prepare("UPDATE items SET stok = stok + ? WHERE id = ? AND user_id = ?");
        $stmt_ks_void = $db->prepare("INSERT INTO kartu_stok (tanggal, item_id, debit, kredit, keterangan, ref_id, source, user_id) VALUES (NOW(), ?, ?, 0, ?, ?, 'void_penjualan', ?)");

        foreach ($details as $item) {
            $item_type = $item['item_type'] ?? 'normal';
            if ($item_type === 'normal') {
                 // Pastikan item masih ada di database sebelum update stok dan kartu stok
                 $check_item = $db->prepare("SELECT id FROM items WHERE id = ?");
                 $check_item->bind_param('i', $item['item_id']);
                 $check_item->execute();
                 $item_exists = stmt_fetch_assoc($check_item);
                 $check_item->close();

                 if ($item_exists) {
                     $stmt_update_stok->bind_param('iii', $item['quantity'], $item['item_id'], $user_id);
                     $stmt_update_stok->execute();

                     // Catat ke Kartu Stok (Barang Masuk Kembali / Reversal)
                     $ksKeterangan = "Batal Penjualan #{$penjualan['nomor_referensi']}";
                     $stmt_ks_void->bind_param('iisii', $item['item_id'], $item['quantity'], $ksKeterangan, $id, $user_id);
                     $stmt_ks_void->execute();
                 }
            }
        }
        $stmt_update_stok->close();
        $stmt_ks_void->close();

        // 4. Buat Jurnal Pembalik (Reversal Entry) di General Ledger
        // Ambil data dari jurnal asli untuk dibalik
        $stmt_original_gl = $db->prepare("SELECT * FROM general_ledger WHERE ref_id = ? AND ref_type = 'penjualan'");
        $stmt_original_gl->bind_param('i', $id);
        $stmt_original_gl->execute();
        $original_entries = stmt_fetch_all($stmt_original_gl);
        $stmt_original_gl->close();

        if (empty($original_entries)) {
            throw new Exception("Jurnal akuntansi asli untuk transaksi ini tidak ditemukan.");
        }

        $stmt_gl_reverse = $db->prepare("INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, consignment_item_id, qty, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'penjualan', ?, ?, ?)");

        $reversal_date = date('Y-m-d H:i:s'); // Tanggal pembatalan adalah saat ini (dengan jam)
        $reversal_keterangan = "PEMBATALAN: " . $penjualan['keterangan'];
        if (empty(trim($reversal_keterangan))) {
            $reversal_keterangan = "Pembatalan transaksi " . $penjualan['nomor_referensi'];
        }

        foreach ($original_entries as $entry) {
            // Balik posisi debit dan kredit
            $new_debit = $entry['kredit'];
            $new_kredit = $entry['debit'];

            // Untuk keterangan HPP, tambahkan prefix pembatalan juga
            $entry_keterangan = (strpos($entry['keterangan'], 'HPP') !== false)
                ? "PEMBATALAN: " . $entry['keterangan']
                : $reversal_keterangan;

            $stmt_gl_reverse->bind_param('isssiddiiii', $user_id, $reversal_date, $entry_keterangan, $penjualan['nomor_referensi'], $entry['account_id'], $new_debit, $new_kredit, $id, $entry['consignment_item_id'], $entry['qty'], $logged_in_user_id);
            $stmt_gl_reverse->execute();
        }
        $stmt_gl_reverse->close();

        // 4.5. Kembalikan Saldo Wajib Belanja (Jika ada)
        // Cari apakah transaksi ini menggunakan pembayaran WB
        $stmt_wb = $db->prepare("SELECT * FROM transaksi_wajib_belanja WHERE nomor_referensi = ? AND jenis = 'belanja'");
        $stmt_wb->bind_param('s', $penjualan['nomor_referensi']);
        $stmt_wb->execute();
        $wb_records = stmt_fetch_all($stmt_wb);
        $stmt_wb->close();

        if (!empty($wb_records)) {
            $stmt_restore_wb = $db->prepare("UPDATE anggota SET saldo_wajib_belanja = saldo_wajib_belanja + ? WHERE id = ?");
            $stmt_del_wb = $db->prepare("DELETE FROM transaksi_wajib_belanja WHERE id = ?");

            foreach ($wb_records as $wb) {
                $stmt_restore_wb->bind_param('di', $wb['jumlah'], $wb['anggota_id']);
                $stmt_restore_wb->execute();

                $stmt_del_wb->bind_param('i', $wb['id']);
                $stmt_del_wb->execute();
            }
            $stmt_restore_wb->close();
            $stmt_del_wb->close();
        }

        // 5. Update status transaksi menjadi 'void'
        $stmt_void = $db->prepare("UPDATE penjualan SET status = 'void', total = 0, bayar = 0, bayar_wb = 0, bayar_voucher = 0, kembali = 0 WHERE id = ?");
        $stmt_void->bind_param('i', $id);
        $stmt_void->execute();
        $stmt_void->close();

        log_activity($_SESSION['username'], 'Batal Penjualan', "Membatalkan transaksi penjualan #{$penjualan['nomor_referensi']}");

        $db->commit();
        
        RedisManager::getInstance()->flushReports();
        RedisManager::getInstance()->flushSearchCache();
        
        send_json_response(['message' => 'Transaksi berhasil dibatalkan.']);

    } catch (Exception $e) {
        if (isset($db) && method_exists($db, 'in_transaction') && $db->in_transaction()) $db->rollback();
        send_error_response($e->getMessage(), 500);
    }
}

function get_penjualan_detail($db)
{
    try {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if (!$id) {
            send_error_response('ID tidak valid.', 400);
        }

        // Gunakan LEFT JOIN agar transaksi tetap bisa dimuat meskipun user pembuatnya sudah dihapus
        $stmt = $db->prepare("SELECT p.*, u.username as created_by_username 
                             FROM penjualan p 
                             LEFT JOIN users u ON p.created_by = u.id 
                             WHERE p.id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $penjualan = stmt_fetch_assoc($stmt);
        $stmt->close();

        if ($penjualan) {
            // Query detail barang dengan penanganan tipe item yang lebih fleksibel
            $stmt = $db->prepare(
                "SELECT 
                    pd.*, 
                    COALESCE(i.nama_barang, ci.nama_barang, pd.deskripsi_item) as nama_barang,
                    COALESCE(i.harga_jual, ci.harga_jual, pd.price) as harga_jual,
                    COALESCE(i.harga_beli, ci.harga_beli, 0) as harga_beli
                 FROM penjualan_details pd
                 LEFT JOIN items i ON pd.item_id = i.id AND (pd.item_type = 'normal' OR pd.item_type IS NULL)
                 LEFT JOIN consignment_items ci ON pd.item_id = ci.id AND pd.item_type = 'consignment'
                 WHERE pd.penjualan_id = ?"
            );
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $penjualan['items'] = stmt_fetch_all($stmt);
            $stmt->close();

            // Bungkus dalam key 'data' agar sesuai dengan ekspektasi result.data di JavaScript
            send_json_response(['success' => true, 'data' => $penjualan]);
        } else {
            send_error_response('Transaksi tidak ditemukan.', 404);
        }
    } catch (Exception $e) {
        send_error_response($e->getMessage(), 500);
    }
}

function search_produk($db)
{
    try {
        $user_id = 1; // ID Pemilik Data (Toko)
        $term = trim($_GET['term'] ?? '');
        if (strlen($term) < 1) {
            send_json_response([], null, 0, false, true);
        }

        $cache_key = "search:items:" . md5($term);
        check_redis_cache($cache_key, true);

        $search = "%{$term}%";
        // Ambil akun konsinyasi (Hutang Titipan) untuk tracking stok terjual
        $consignment_acc_id = get_setting('consignment_payable_account', null, $db);

        // ... query tetap sama ...
        $sql_normal = "
            SELECT 
                id, 
                sku COLLATE utf8mb4_general_ci as sku, 
                barcode COLLATE utf8mb4_general_ci as barcode, 
                nama_barang COLLATE utf8mb4_general_ci as nama_barang, 
                harga_jual, harga_beli, stok, 'normal' as item_type 
            FROM items 
            WHERE user_id = ? AND (nama_barang LIKE ? OR sku LIKE ? OR barcode LIKE ?) AND stok > 0";

        $sql_consignment = "
            SELECT 
                ci.id, 
                ci.sku COLLATE utf8mb4_general_ci as sku, 
                ci.barcode COLLATE utf8mb4_general_ci as barcode, 
                ci.nama_barang COLLATE utf8mb4_general_ci as nama_barang, 
                ci.harga_jual, ci.harga_beli,
                (
                    ci.stok_awal 
                    + COALESCE(restock.qty_masuk, 0) 
                    - COALESCE(sales.qty_terjual, 0)
                ) as stok,
                'consignment' as item_type
            FROM consignment_items ci
            LEFT JOIN (
                SELECT consignment_item_id, SUM(qty) as qty_masuk 
                FROM consignment_restocks 
                GROUP BY consignment_item_id
            ) restock ON ci.id = restock.consignment_item_id
            LEFT JOIN (
                SELECT consignment_item_id, SUM(IF(debit > 0, -qty, qty)) as qty_terjual 
                FROM general_ledger 
                WHERE ref_type IN ('jurnal', 'penjualan') 
                AND account_id = ?
                GROUP BY consignment_item_id
            ) sales ON ci.id = sales.consignment_item_id
            WHERE ci.user_id = ? AND (ci.nama_barang LIKE ? OR ci.sku LIKE ? OR ci.barcode LIKE ?)
            HAVING stok > 0";

        $query = "SELECT * FROM (
            ($sql_normal) 
            UNION 
            ($sql_consignment)
        ) AS combined_results LIMIT 15";

        $stmt = $db->prepare($query);
        $stmt->bind_param('isssiisss', $user_id, $search, $search, $search, $consignment_acc_id, $user_id, $search, $search, $search);
        $stmt->execute();
        $result = stmt_fetch_all($stmt);
        $stmt->close();

        send_json_response($result, $cache_key, 60, false, true);

    } catch (Exception $e) {
        send_error_response($e->getMessage(), 500);
    }
}

function member_purchase_history($db)
{
    try {
        $user_id = 1;
        $anggota_id = (int) ($_GET['anggota_id'] ?? 0);
        if (!$anggota_id) {
            send_json_response([]);
        }

        $query = "
            SELECT 
                pd.item_id as id, 
                pd.deskripsi_item as nama_barang, 
                pd.price as harga_jual, 
                pd.item_type,
                COALESCE(i.harga_beli, ci.harga_beli, 0) as harga_beli,
                COUNT(*) as frequency
            FROM penjualan_details pd
            JOIN penjualan p ON pd.penjualan_id = p.id
            LEFT JOIN items i ON pd.item_id = i.id AND pd.item_type = 'normal'
            LEFT JOIN consignment_items ci ON pd.item_id = ci.id AND pd.item_type = 'consignment'
            WHERE p.customer_id = ? AND p.status != 'void'
            GROUP BY pd.item_id, pd.item_type, pd.deskripsi_item, pd.price, i.harga_beli, ci.harga_beli
            ORDER BY frequency DESC
            LIMIT 6";

        $stmt = $db->prepare($query);
        $stmt->bind_param('i', $anggota_id);
        $stmt->execute();
        $result = stmt_fetch_all($stmt);
        $stmt->close();

        send_json_response($result);
    } catch (Exception $e) {
        send_error_response($e->getMessage(), 500);
    }
}

function search_member($db)
{
    $user_id = 1; // ID Pemilik Data (Toko)
    $term = $_GET['term'] ?? '';
    $search = "%{$term}%";
    $stmt = $db->prepare("SELECT id, nomor_anggota, nama_lengkap, saldo_wajib_belanja FROM anggota WHERE user_id = ? AND status='aktif' AND (nama_lengkap LIKE ? OR nomor_anggota LIKE ?) LIMIT 10");
    $stmt->bind_param('iss', $user_id, $search, $search);
    $stmt->execute();
    $result = stmt_fetch_all($stmt);
    $stmt->close();
    send_json_response($result);
}

function update_penjualan($db)
{
    $data = json_decode(file_get_contents('php://input'), true);
    $id = (int) ($data['id'] ?? 0);

    if (!$id) {
        send_error_response('ID transaksi tidak valid.', 400);
    }

    $user_id = 1; // ID Pemilik Data (Toko)
    $logged_in_user_id = (int) $_SESSION['user_id'];

    $db->begin_transaction();

    try {
        // 1. Ambil data lama
        $stmt_old = $db->prepare("SELECT * FROM penjualan WHERE id = ? AND user_id = ? FOR UPDATE");
        $stmt_old->bind_param('ii', $id, $user_id);
        $stmt_old->execute();
        $old_penjualan = stmt_fetch_assoc($stmt_old);
        $stmt_old->close();

        if (!$old_penjualan)
            throw new Exception("Transaksi tidak ditemukan.");
        if ($old_penjualan['status'] === 'void')
            throw new Exception("Transaksi yang sudah dibatalkan tidak bisa di-edit.");

        // Cek periode lock
        if (function_exists('check_period_lock')) {
            check_period_lock($old_penjualan['tanggal_penjualan'], $db);
        }

        // 2. KEMBALIKAN STOK LAMA (Hanya Barang Normal)
        $stmt_old_details = $db->prepare("SELECT * FROM penjualan_details WHERE penjualan_id = ?");
        $stmt_old_details->bind_param('i', $id);
        $stmt_old_details->execute();
        $old_details = stmt_fetch_all($stmt_old_details);
        $stmt_old_details->close();

        $stmt_restore_stok = $db->prepare("UPDATE items SET stok = stok + ? WHERE id = ? AND user_id = ?");
        foreach ($old_details as $item) {
            if (($item['item_type'] ?? 'normal') === 'normal') {
                $stmt_restore_stok->bind_param('iii', $item['quantity'], $item['item_id'], $user_id);
                $stmt_restore_stok->execute();
            }
        }
        $stmt_restore_stok->close();

        // 3. HAPUS JURNAL LAMA (General Ledger)
        $stmt_del_gl = $db->prepare("DELETE FROM general_ledger WHERE ref_id = ? AND ref_type = 'penjualan'");
        $stmt_del_gl->bind_param('i', $id);
        $stmt_del_gl->execute();
        $stmt_del_gl->close();

        // 4. HAPUS KARTU STOK LAMA
        $stmt_del_ks = $db->prepare("DELETE FROM kartu_stok WHERE ref_id = ? AND source = 'penjualan'");
        $stmt_del_ks->bind_param('i', $id);
        $stmt_del_ks->execute();
        $stmt_del_ks->close();

        // 4.5. RESTORE WAJIB BELANJA BALANCE (If applicable)
        if ($old_penjualan['bayar_wb'] > 0 && !empty($old_penjualan['customer_id'])) {
            $stmt_restore_wb = $db->prepare("UPDATE anggota SET saldo_wajib_belanja = saldo_wajib_belanja + ? WHERE id = ?");
            $stmt_restore_wb->bind_param('di', $old_penjualan['bayar_wb'], $old_penjualan['customer_id']);
            $stmt_restore_wb->execute();
            $stmt_restore_wb->close();

            // Hapus log transaksi WB lama
            $stmt_del_wb_log = $db->prepare("DELETE FROM transaksi_wajib_belanja WHERE nomor_referensi = ? AND jenis = 'belanja'");
            $stmt_del_wb_log->bind_param('s', $old_penjualan['nomor_referensi']);
            $stmt_del_wb_log->execute();
            $stmt_del_wb_log->close();
        }

        // 5. UPDATE HEADER PENJUALAN
        $tanggal = $data['tanggal'];

        // Pastikan format tanggal ke DB (tambah jam jika hanya tgl atau jam kosong)
        $upd_timestamp = strtotime($tanggal);
        if ($upd_timestamp !== false) {
            // Terapkan logika yang sama untuk update agar jam tetap real-time
            if (strlen(trim($tanggal)) <= 10 || date('H:i:s', $upd_timestamp) === '00:00:00') {
                $tanggal = date('Y-m-d', $upd_timestamp) . ' ' . date('H:i:s');
            }
        }

        $customer_name = $data['customer_name'] ?? 'Umum';
        $subtotal = $data['subtotal'];
        $discount = $data['discount'];
        $total = $data['total'];
        $bayar = (float) ($data['bayar'] ?? 0);
        $bayar_wb = (float) ($data['bayar_wb'] ?? 0);
        $bayar_voucher = (float) ($data['bayar_voucher'] ?? 0);
        $kembali = $data['kembali'];
        $keterangan = isset($data['catatan']) ? trim($data['catatan']) : '';
        if (empty($keterangan))
            $keterangan = "Update Penjualan #{$old_penjualan['nomor_referensi']}";

        $payment_method = $data['payment_method'] ?? 'cash';
        $payment_account_id = !empty($data['payment_account_id']) ? (int) $data['payment_account_id'] : null;
        $anggota_id = !empty($data['anggota_id']) ? (int) $data['anggota_id'] : null;
        $is_hutang = ($payment_method === 'hutang');

        if ($payment_method === 'voucher' && $bayar_voucher <= 0 && $bayar > 0) {
            $bayar_voucher = min($bayar, max(0, (float)$total - $bayar_wb));
            $bayar = max(0, $bayar - $bayar_voucher);
        }

        if ($bayar_voucher > 0 || $payment_method === 'voucher') {
            if (!$anggota_id) {
                throw new Exception("Anggota harus dipilih untuk pembayaran menggunakan Voucher.");
            }
            $voucherInfo = get_voucher_balance_data($db, $user_id);
            if (!$voucherInfo['configured']) {
                throw new Exception("Akun Penampungan / Voucher belum diatur di Pengaturan Akuntansi.");
            }
            if ($bayar_voucher > 0 && round($bayar_voucher, 2) > round($voucherInfo['balance'], 2)) {
                throw new Exception("Saldo penampungan voucher tidak mencukupi. Sisa saldo: Rp " . number_format(max(0, $voucherInfo['balance']), 0, ',', '.'));
            }
        }

        // Validasi Hutang atau Kurang Bayar (Auto-detect)
        $is_kurang_bayar = round($bayar + $bayar_wb + $bayar_voucher, 2) < round($total, 2);
        if ($is_kurang_bayar) {
            $is_hutang = true;
            $payment_method = 'hutang';
        }

        if ($is_hutang && empty($anggota_id)) {
            throw new Exception("Untuk pembayaran Hutang atau kurang bayar, Anggota wajib dipilih.");
        }

        $stmt_upd = $db->prepare(
            "UPDATE penjualan SET 
                tanggal_penjualan = ?, customer_id = ?, customer_name = ?, 
                subtotal = ?, discount = ?, total = ?, bayar = ?, bayar_wb = ?, bayar_voucher = ?, kembali = ?, 
                keterangan = ?, payment_method = ?
             WHERE id = ? AND user_id = ?"
        );
        $stmt_upd->bind_param('sisdddddddssii', $tanggal, $anggota_id, $customer_name, $subtotal, $discount, $total, $bayar, $bayar_wb, $bayar_voucher, $kembali, $keterangan, $payment_method, $id, $user_id);
        $stmt_upd->execute();
        $stmt_upd->close();

        // 5.5. DEDUCT NEW WAJIB BELANJA BALANCE
        if ($bayar_wb > 0) {
            if (!$anggota_id)
                throw new Exception("Anggota harus dipilih untuk menggunakan Saldo WB.");
            
            $stmt_upd_wb = $db->prepare("UPDATE anggota SET saldo_wajib_belanja = saldo_wajib_belanja - ? WHERE id = ?");
            $stmt_upd_wb->bind_param('di', $bayar_wb, $anggota_id);
            $stmt_upd_wb->execute();
            $stmt_upd_wb->close();

            $ket_wb = "Pembayaran Belanja #{$old_penjualan['nomor_referensi']} (Update)";
            $stmt_log_wb = $db->prepare("INSERT INTO transaksi_wajib_belanja (user_id, anggota_id, tanggal, jenis, jumlah, metode_pembayaran, keterangan, nomor_referensi, created_by) VALUES (?, ?, ?, 'belanja', ?, 'potong_saldo', ?, ?, ?)");
            $stmt_log_wb->bind_param('iisdssi', $user_id, $anggota_id, $tanggal, $bayar_wb, $ket_wb, $old_penjualan['nomor_referensi'], $logged_in_user_id);
            $stmt_log_wb->execute();
            $stmt_log_wb->close();
        }

        // 6. HAPUS DETAIL LAMA DAN INSERT DETAIL BARU
        $stmt_del_details = $db->prepare("DELETE FROM penjualan_details WHERE penjualan_id = ?");
        $stmt_del_details->bind_param('i', $id);
        $stmt_del_details->execute();
        $stmt_del_details->close();

        // [INSERT DETAIL BARU & UPDATE STOK]
        $detailStmt = $db->prepare(
            "INSERT INTO penjualan_details (penjualan_id, item_id, deskripsi_item, price, quantity, discount, subtotal, item_type, cost_price) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $updateStokStmt = $db->prepare("UPDATE items SET stok = stok - ? WHERE id = ? AND user_id = ?");
        $kartuStokStmt = $db->prepare("INSERT INTO kartu_stok (tanggal, item_id, debit, kredit, keterangan, ref_id, source, user_id) VALUES (?, ?, 0, ?, ?, ?, 'penjualan', ?)");

        // Akun-akun default
        $consignment_settings = [
            'kas_acc_id' => get_setting('consignment_cash_account', null, $db),
            'revenue_acc_id' => get_setting('consignment_revenue_account', null, $db),
            'cogs_acc_id' => get_setting('consignment_cogs_account', null, $db),
            'payable_acc_id' => get_setting('consignment_payable_account', null, $db),
            'inventory_acc_id' => get_setting('consignment_inventory_account', null, $db)
        ];
        $default_revenue_acc_id = get_setting('default_sales_revenue_account_id', null, $db);
        $default_cogs_acc_id = get_setting('default_cogs_account_id', null, $db);
        $default_inventory_acc_id = get_setting('default_inventory_account_id', null, $db);

        $revenue_totals = [];
        $normal_cogs_totals = [];
        $normal_inventory_totals = [];
        $zero = 0;

        foreach ($data['items'] as $item) {
            $item_type = $item['item_type'] ?? 'normal';
            if ($item_type === 'normal') {
                $stokCheck = $db->prepare("SELECT harga_jual, revenue_account_id, inventory_account_id, cogs_account_id, harga_beli FROM items WHERE id = ?");
                $stokCheck->bind_param('i', $item['id']);
                $stokCheck->execute();
                $item_db = stmt_fetch_assoc($stokCheck);
                $stokCheck->close();

                 // Update Stok & Kartu Stok (hanya jika barang masih ada di database)
                 if ($item_db) {
                     $updateStokStmt->bind_param('iii', $item['qty'], $item['id'], $user_id);
                     $updateStokStmt->execute();
                     $ksKet = "Update Penjualan #{$old_penjualan['nomor_referensi']}";
                     $kartuStokStmt->bind_param('siisii', $tanggal, $item['id'], $item['qty'], $ksKet, $id, $user_id);
                     $kartuStokStmt->execute();
                 }

                 // Accounting logic (fallback ke default akun jika barang sudah dihapus)
                 $rev_acc = $item_db ? ($item_db['revenue_account_id'] ?? $default_revenue_acc_id) : $default_revenue_acc_id;
                 $inv_acc = $item_db ? ($item_db['inventory_account_id'] ?? $default_inventory_acc_id) : $default_inventory_acc_id;
                 $cogs_acc = $item_db ? ($item_db['cogs_account_id'] ?? $default_cogs_acc_id) : $default_cogs_acc_id;

                 if (!isset($revenue_totals[$rev_acc]))
                     $revenue_totals[$rev_acc] = 0;
                 $revenue_totals[$rev_acc] += ($item['harga'] * $item['qty']);

                 $hpp_val = $item['qty'] * (float) ($item_db ? $item_db['harga_beli'] : ($item['harga_beli'] ?? 0));
                if (!isset($normal_cogs_totals[$cogs_acc]))
                    $normal_cogs_totals[$cogs_acc] = 0;
                $normal_cogs_totals[$cogs_acc] += $hpp_val;

                if (!isset($normal_inventory_totals[$inv_acc]))
                    $normal_inventory_totals[$inv_acc] = 0;
                $normal_inventory_totals[$inv_acc] += $hpp_val;
                $current_cost = (float)$item_db['harga_beli'];
            } else {
                // Konsinyasi logic
                $stmt_cons = $db->prepare("
                    SELECT ci.*, 
                        (
                            ci.stok_awal 
                            + COALESCE((SELECT SUM(qty) FROM consignment_restocks WHERE consignment_item_id = ci.id), 0)
                            - COALESCE((SELECT SUM(IF(debit > 0, -qty, qty)) FROM general_ledger WHERE consignment_item_id = ci.id AND ref_type IN ('jurnal', 'penjualan') AND account_id = ?), 0)
                        ) as stok_saat_ini
                    FROM consignment_items ci 
                    WHERE ci.id = ?
                ");
                $stmt_cons->bind_param('ii', $consignment_settings['payable_acc_id'], $item['id']);
                $stmt_cons->execute();
                $item_cons = stmt_fetch_assoc($stmt_cons);
                $stmt_cons->close();

                if (!$item_cons)
                    throw new Exception("Barang konsinyasi '{$item['nama']}' tidak ditemukan.");

                if ($item_cons['stok_saat_ini'] < $item['qty'])
                    throw new Exception("Stok konsinyasi untuk '{$item['nama']}' tidak mencukupi (Tersedia: {$item_cons['stok_saat_ini']}).");

                $total_beli = $item['qty'] * (float) $item_cons['harga_beli'];
                $komisi = ($item['harga'] * $item['qty']) - $total_beli; // Gross commission for balance

                $cons_rev_acc = $consignment_settings['revenue_acc_id'];
                if (!isset($revenue_totals[$cons_rev_acc]))
                    $revenue_totals[$cons_rev_acc] = 0;
                $revenue_totals[$cons_rev_acc] += $komisi;

                // Entry Hutang Konsinyasi (Utang Titipan)
                $gl_payable_stmt = $db->prepare("INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, consignment_item_id, qty, created_by) VALUES (?, ?, ?, ?, ?, 0, ?, ?, 'penjualan', ?, ?, ?)");
                $glKetP = "Utang barang konsinyasi: {$item['nama']} (#{$old_penjualan['nomor_referensi']})";
                $gl_payable_stmt->bind_param('isssiddiii', $user_id, $tanggal, $glKetP, $old_penjualan['nomor_referensi'], $consignment_settings['payable_acc_id'], $total_beli, $id, $item['id'], $item['qty'], $logged_in_user_id);
                $gl_payable_stmt->execute();
                $gl_payable_stmt->close();
                $current_cost = (float)$item_cons['harga_beli'];
            }

            $detailStmt->bind_param('iisdiddsd', $id, $item['id'], $item['nama'], $item['harga'], $item['qty'], $item['discount'], $item['subtotal'], $item_type, $current_cost);
            $detailStmt->execute();
        }
        $detailStmt->close();
        $updateStokStmt->close();
        $kartuStokStmt->close();

        // 7. JURNAL BALANCING (Debit Side)
        $gl_stmt = $db->prepare("INSERT INTO general_ledger (user_id, tanggal, keterangan, nomor_referensi, account_id, debit, kredit, ref_id, ref_type, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'penjualan', ?)");
        $zero = 0.00;
        $null_val = null;

        // 7.1. Handle WB Liability Debit (Jika ada bayar_wb)
        if ($bayar_wb > 0) {
            $akun_utang_wb = get_setting('wajib_belanja_liability_account_id', null, $db);
            if ($akun_utang_wb) {
                $ket_wb_gl = "Pembayaran Belanja via WB #{$old_penjualan['nomor_referensi']}";
                $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $ket_wb_gl, $old_penjualan['nomor_referensi'], $akun_utang_wb, $bayar_wb, $zero, $id, $logged_in_user_id);
                $gl_stmt->execute();
            }
        }

        // 7.1b. Handle Voucher Liability Debit (Jika ada bayar_voucher)
        if ($bayar_voucher > 0) {
            $voucherInfo = get_voucher_balance_data($db, $user_id);
            if (!$voucherInfo['configured']) {
                throw new Exception("Akun Penampungan / Voucher belum diatur di Pengaturan Akuntansi.");
            }
            if (round($bayar_voucher, 2) > round($voucherInfo['balance'], 2)) {
                throw new Exception("Saldo penampungan voucher tidak mencukupi. Sisa saldo: Rp " . number_format(max(0, $voucherInfo['balance']), 0, ',', '.'));
            }
            $ket_voucher_gl = "Pembayaran Voucher #{$old_penjualan['nomor_referensi']} ($customer_name)";
            $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $ket_voucher_gl, $old_penjualan['nomor_referensi'], $voucherInfo['account_id'], $bayar_voucher, $zero, $id, $logged_in_user_id);
            $gl_stmt->execute();
        }

        // 7.2. Debit Kas / Piutang
        if ($is_hutang) {
            $cash_portion = max(0, $bayar);
            $piutang_portion = max(0, $total - $bayar - $bayar_wb - $bayar_voucher);
        } else {
            $cash_portion = max(0, $total - $bayar_wb - $bayar_voucher);
            $piutang_portion = 0;
        }

        $debit_acc_id = ($payment_method === 'cash' || $is_hutang || $payment_method === 'voucher')
            ? get_setting('default_sales_cash_account_id', null, $db)
            : ($payment_account_id ?: get_setting('default_sales_cash_account_id', null, $db));

        if ($cash_portion > 0) {
            if (!$debit_acc_id) throw new Exception("Akun Kas belum diatur.");
            $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $keterangan, $old_penjualan['nomor_referensi'], $debit_acc_id, $cash_portion, $zero, $id, $logged_in_user_id);
            $gl_stmt->execute();
        }

        if ($piutang_portion > 0) {
            $piutang_acc_id = get_setting('sales_receivable_account_id', null, $db);
            if (!$piutang_acc_id) throw new Exception("Akun Piutang belum diatur.");
            $ket_piutang = "Piutang Anggota: " . $customer_name;
            $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $ket_piutang, $old_penjualan['nomor_referensi'], $piutang_acc_id, $piutang_portion, $zero, $id, $logged_in_user_id);
            $gl_stmt->execute();
        }

        // 7b. DEBIT DISKON (Potongan Penjualan)
        if ($discount > 0) {
            $discount_acc_id = get_setting('sales_discount_account_id', null, $db);
            if ($discount_acc_id) {
                $ket_discount = "Potongan Penjualan #" . $old_penjualan['nomor_referensi'];
                $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $ket_discount, $old_penjualan['nomor_referensi'], $discount_acc_id, $discount, $zero, $id, $logged_in_user_id);
                $gl_stmt->execute();
            }
        }

        // KREDIT PENDAPATAN
        foreach ($revenue_totals as $acc_id => $amount) {
            $glKetR = "Pendapatan Penjualan #{$old_penjualan['nomor_referensi']}";
            $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $glKetR, $old_penjualan['nomor_referensi'], $acc_id, $zero, $amount, $id, $logged_in_user_id);
            $gl_stmt->execute();
        }

        // JURNAL HPP BARANG NORMAL
        foreach ($normal_cogs_totals as $acc_id => $amount) {
            if ($amount <= 0)
                continue;
            $glKetH = "Beban Pokok Penjualan #{$old_penjualan['nomor_referensi']}";
            $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $glKetH, $old_penjualan['nomor_referensi'], $acc_id, $amount, $zero, $id, $logged_in_user_id);
            $gl_stmt->execute();
        }
        foreach ($normal_inventory_totals as $acc_id => $amount) {
            if ($amount <= 0)
                continue;
            $glKetI = "Pengurangan Persediaan #{$old_penjualan['nomor_referensi']}";
            $gl_stmt->bind_param('isssiddii', $user_id, $tanggal, $glKetI, $old_penjualan['nomor_referensi'], $acc_id, $zero, $amount, $id, $logged_in_user_id);
            $gl_stmt->execute();
        }

        $gl_stmt->close();
        log_activity($_SESSION['username'], 'Update Penjualan', "Memperbarui transaksi penjualan #{$old_penjualan['nomor_referensi']}");
        $db->commit();
        RedisManager::getInstance()->flushReports();
        RedisManager::getInstance()->flushSearchCache();

        send_json_response(['message' => 'Transaksi berhasil diperbarui.']);

    } catch (Exception $e) {
        if (isset($db) && method_exists($db, 'in_transaction') && $db->in_transaction()) $db->rollback();
        send_error_response($e->getMessage(), 500);
    }
}