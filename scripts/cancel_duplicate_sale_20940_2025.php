<?php
/**
 * Koreksi penjualan duplikat/tidak sah ID 20940 pada data 2025.
 *
 * Skrip ini membuat restatement bertanggal transaksi asli. Bukan void aplikasi
 * biasa yang membalik ke tanggal eksekusi saat ini.
 *
 * Penggunaan:
 *   php scripts/cancel_duplicate_sale_20940_2025.php
 *   php scripts/cancel_duplicate_sale_20940_2025.php --execute --backup=/path/backup.sql --confirm=VOID-20940
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

$root = dirname(__DIR__);
require_once $root . '/includes/Config.php';
Config::load($root . '/.env');
require_once $root . '/includes/Database.php';

$args = $argv ?? [];
$execute = in_array('--execute', $args, true);
$confirmed = in_array('--confirm=VOID-20940', $args, true);
$backupArg = null;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--backup=')) {
        $backupArg = substr($arg, strlen('--backup='));
    }
}

$saleId = 20940;
$reversalDate = '2025-05-01';
$reversalDatetime = '2025-05-01 10:10:00';

echo $execute ? "[EXECUTE MODE]\n" : "[DRY-RUN MODE - TIDAK ADA PERUBAHAN]\n";

if ($execute && (!$confirmed || !$backupArg)) {
    fwrite(STDERR, "ERROR: eksekusi memerlukan --execute --confirm=VOID-20940 --backup=/path/backup.sql\n");
    exit(1);
}

if ($execute && (!is_file($backupArg) || filesize($backupArg) < 1024)) {
    fwrite(STDERR, "ERROR: file backup tidak ditemukan atau terlalu kecil: {$backupArg}\n");
    exit(1);
}

$db = Database::getInstance()->getConnection();

function findAccountByCode(mysqli $db, string $code): ?int
{
    $stmt = $db->prepare("SELECT id FROM accounts WHERE kode_akun = ? LIMIT 1");
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();
    return $found ? (int)$id : null;
}

function fetchOne(mysqli $db, string $sql): ?array
{
    $res = $db->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    return $row ?: null;
}

function fetchAll(mysqli $db, string $sql): array
{
    $res = $db->query($sql);
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

$sale = fetchOne($db, "SELECT * FROM penjualan WHERE id = " . (int)$saleId);
if (!$sale) {
    fwrite(STDERR, "ERROR: penjualan {$saleId} tidak ditemukan.\n");
    exit(1);
}
if (($sale['status'] ?? '') === 'void') {
    echo "Penjualan {$saleId} sudah void. Skrip tidak perlu dijalankan ulang.\n";
    exit(0);
}
if (($sale['status'] ?? '') !== 'completed') {
    fwrite(STDERR, "ERROR: penjualan {$saleId} statusnya bukan completed.\n");
    exit(1);
}
if (($sale['nomor_referensi'] ?? '') !== 'INV/20250501/0001' ||
    (string)($sale['tanggal_penjualan'] ?? '') !== '2025-05-01 10:10:00' ||
    (float)($sale['total'] ?? 0) !== 8000.0 ||
    (string)($sale['keterangan'] ?? '') !== '[QRIS]' ||
    (string)($sale['payment_method'] ?? '') !== 'qris') {
    fwrite(STDERR, "ERROR: header penjualan {$saleId} tidak sesuai snapshot koreksi yang diharapkan.\n");
    exit(1);
}

$details = fetchAll($db, "SELECT * FROM penjualan_details WHERE penjualan_id = " . (int)$saleId);
if (count($details) !== 1) {
    fwrite(STDERR, "ERROR: penjualan {$saleId} diharapkan memiliki tepat 1 detail, ditemukan " . count($details) . ".\n");
    exit(1);
}
$detail = $details[0];
$itemId = (int)$detail['item_id'];
$quantity = (int)$detail['quantity'];
if ($itemId !== 1234 || $quantity !== 2 ||
    (float)$detail['cost_price'] !== 3030.0 ||
    (float)$detail['price'] !== 4000.0 ||
    (float)$detail['subtotal'] !== 8000.0 ||
    ($detail['deskripsi_item'] ?? '') !== 'MILKU 200ML') {
    fwrite(STDERR, "ERROR: detail penjualan {$saleId} tidak sesuai snapshot koreksi yang diharapkan.\n");
    exit(1);
}

$item = fetchOne($db, "SELECT id, nama_barang, stok FROM items WHERE id = " . $itemId);
if (!$item) {
    fwrite(STDERR, "ERROR: item {$itemId} tidak ditemukan.\n");
    exit(1);
}

$accountCodes = [
    'cash' => '1-1130',
    'inventory' => '1-1200',
    'revenue' => '4-1100',
    'cogs' => '6-1300',
];
$accounts = [];
foreach ($accountCodes as $key => $code) {
    $accounts[$key] = findAccountByCode($db, $code);
    if (!$accounts[$key]) {
        fwrite(STDERR, "ERROR: akun {$code} tidak ditemukan.\n");
        exit(1);
    }
}

$originalGl = fetchAll(
    $db,
    "SELECT id, account_id, debit, kredit, keterangan, nomor_referensi
     FROM general_ledger
     WHERE ref_type = 'penjualan' AND ref_id = " . (int)$saleId . "
     ORDER BY id"
);

$expected = [
    $accounts['cash'] => ['D' => 8000.00, 'K' => 0.00],
    $accounts['revenue'] => ['D' => 0.00, 'K' => 8000.00],
    $accounts['cogs'] => ['D' => 6060.00, 'K' => 0.00],
    $accounts['inventory'] => ['D' => 0.00, 'K' => 6060.00],
];

if (count($originalGl) !== 4) {
    fwrite(STDERR, "ERROR: GL asli penjualan {$saleId} diharapkan 4 baris, ditemukan " . count($originalGl) . ".\n");
    exit(1);
}

$glByAccount = [];
$glExtra = false;
foreach ($originalGl as $gl) {
    $accountId = (int)$gl['account_id'];
    if (!isset($expected[$accountId])) {
        $glExtra = true;
        continue;
    }
    $glByAccount[$accountId] = $gl;
}
foreach ($expected as $accountId => $amount) {
    if (!isset($glByAccount[$accountId])) {
        $glExtra = true;
        break;
    }
    if (abs((float)$glByAccount[$accountId]['debit'] - $amount['D']) > 0.001 ||
        abs((float)$glByAccount[$accountId]['kredit'] - $amount['K']) > 0.001) {
        $glExtra = true;
        break;
    }
}

if ($glExtra) {
    fwrite(STDERR, "ERROR: akun/nilai GL asli penjualan {$saleId} tidak sesuai paket koreksi yang diharapkan.\n");
    exit(1);
}

$reversalGlCount = (int)fetchOne(
    $db,
    "SELECT COUNT(*) AS cnt FROM general_ledger
     WHERE ref_type = 'penjualan' AND ref_id = " . (int)$saleId . "
       AND keterangan LIKE 'PEMBATALAN:%'"
)['cnt'];
$reversalStockCount = (int)fetchOne(
    $db,
    "SELECT COUNT(*) AS cnt FROM kartu_stok
     WHERE ref_id = " . (int)$saleId . " AND source = 'void_penjualan'"
)['cnt'];

if ($reversalGlCount !== 0 || $reversalStockCount !== 0) {
    fwrite(STDERR, "ERROR: reversal GL/stok untuk penjualan {$saleId} sudah ada.\n");
    exit(1);
}

$saleStock = fetchAll(
    $db,
    "SELECT id FROM kartu_stok
     WHERE ref_id = " . (int)$saleId . " AND item_id = " . $itemId . " AND source = 'penjualan'"
);
if (count($saleStock) < 1) {
    fwrite(STDERR, "ERROR: mutasi stok penjualan asli untuk {$saleId} tidak ditemukan.\n");
    exit(1);
}

echo "Penjualan: {$saleId} / {$sale['nomor_referensi']}\n";
echo "Tanggal: {$sale['tanggal_penjualan']}\n";
echo "Item: {$itemId} {$item['nama_barang']} x {$quantity}\n";
echo "Nilai: debit/kredit Rp8.000, HPP Rp6.060\n";
echo "Reversal GL: belum ada; reversal stok: belum ada\n";

if (!$execute) {
    echo "\nDry-run selesai. Tidak ada data yang diubah.\n";
    echo "Untuk eksekusi produksi:\n";
    echo "php scripts/cancel_duplicate_sale_20940_2025.php --execute --confirm=VOID-20940 --backup=/path/backup.sql\n";
    exit(0);
}

$db->begin_transaction();
try {
    $db->query("UPDATE penjualan
                SET status = 'void', total = 0, bayar = 0, bayar_wb = 0,
                    bayar_voucher = 0, kembali = 0, updated_by = " . (int)$sale['created_by'] . "
                WHERE id = " . (int)$saleId . " AND status = 'completed'");

    $db->query("UPDATE items SET stok = stok + " . $quantity . " WHERE id = " . $itemId . " AND user_id = 1");

    $stmtStock = $db->prepare(
        "INSERT INTO kartu_stok (user_id, item_id, tanggal, debit, kredit, keterangan, ref_id, source)
         VALUES (?, ?, ?, ?, 0, ?, ?, 'void_penjualan')"
    );
    $userId = 1;
    $keteranganStock = "Batal Penjualan #{$sale['nomor_referensi']}";
    $zero = 0;
    $stmtStock->bind_param('iisisi', $userId, $itemId, $reversalDatetime, $quantity, $keteranganStock, $saleId);
    $stmtStock->execute();
    $stmtStock->close();

    $stmtGl = $db->prepare(
        "INSERT INTO general_ledger
         (user_id, unit, tanggal, keterangan, qty, consignment_item_id, created_by, updated_by,
          nomor_referensi, account_id, debit, kredit, ref_id, ref_type, is_reconciled)
         VALUES (1, 'toko', ?, ?, NULL, NULL, ?, NULL, ?, ?, ?, ?, ?, 'penjualan', 0)"
    );
    $createdBy = (int)$sale['created_by'];
    $reversalRows = [
        [$accounts['cash'], 'PEMBATALAN: [QRIS]', 0.00, 8000.00],
        [$accounts['revenue'], 'PEMBATALAN: [QRIS]', 8000.00, 0.00],
        [$accounts['cogs'], 'PEMBATALAN: HPP Penjualan #INV/20250501/0001', 0.00, 6060.00],
        [$accounts['inventory'], 'PEMBATALAN: HPP Penjualan #INV/20250501/0001', 6060.00, 0.00],
    ];
    foreach ($reversalRows as [$accountId, $keterangan, $debit, $kredit]) {
        $nomorReferensi = $sale['nomor_referensi'];
        $stmtGl->bind_param(
            'ssisiddi',
            $reversalDate,
            $keterangan,
            $createdBy,
            $nomorReferensi,
            $accountId,
            $debit,
            $kredit,
            $saleId
        );
        $stmtGl->execute();
    }
    $stmtGl->close();

    $db->commit();
    echo "\nCOMMIT BERHASIL. Verifikasi penjualan {$saleId}, stok, dan GL setelah eksekusi.\n";
} catch (Throwable $e) {
    $db->rollback();
    fwrite(STDERR, "ROLLBACK ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
