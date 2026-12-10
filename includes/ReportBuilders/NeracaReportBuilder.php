<?php
require_once __DIR__ . '/ReportBuilderInterface.php';

class NeracaReportBuilder implements ReportBuilderInterface
{
    private $pdf;
    private $conn;
    private $params;

    public function __construct(PDF $pdf, mysqli $conn, array $params)
    {
        $this->pdf = $pdf;
        $this->conn = $conn;
        $this->params = $params;
    }

    private function renderColumnHeadings(float $leftX, float $rightX, float $columnWidth): float
    {
        $y = $this->pdf->GetY();
        $this->pdf->SetFont('Helvetica', 'B', 10);
        $this->pdf->SetFillColor(226, 232, 240);
        $this->pdf->SetXY($leftX, $y);
        $this->pdf->Cell($columnWidth, 8, 'ASET', 1, 0, 'C', true);
        $this->pdf->SetXY($rightX, $y);
        $this->pdf->Cell($columnWidth, 8, 'LIABILITAS & EKUITAS', 1, 0, 'C', true);
        return $y + 8;
    }

    private function renderSideRow(float $x, float $y, float $columnWidth, array $row): void
    {
        $rowHeight = 6.5;
        $type = $row['type'];

        if ($type === 'section') {
            $this->pdf->SetFont('Helvetica', 'B', 9);
            $this->pdf->SetFillColor(241, 245, 249);
            $this->pdf->SetXY($x, $y);
            $this->pdf->Cell($columnWidth, $rowHeight, $row['label'], 'LR', 0, 'L', true);
            return;
        }

        $nameWidth = $columnWidth * 0.66;
        $amountWidth = $columnWidth - $nameWidth;
        $isTotal = $type === 'total';
        $isParent = $type === 'parent';
        $this->pdf->SetFont('Helvetica', ($isTotal || $isParent) ? 'B' : '', 8.5);
        $label = str_repeat('  ', min(3, (int)($row['depth'] ?? 0))) . ($row['label'] ?? '');
        $bottomBorder = !empty($row['bottom']) ? 'B' : '';
        $this->pdf->SetXY($x, $y);
        $this->pdf->Cell($nameWidth, $rowHeight, $label, ($isTotal ? 'LT' : 'L') . $bottomBorder, 0);
        $this->pdf->Cell(
            $amountWidth,
            $rowHeight,
            isset($row['amount']) ? format_currency_pdf($row['amount']) : '',
            ($isTotal ? 'RT' : 'R') . $bottomBorder,
            0,
            'R'
        );
    }

    private function buildAccountRows(array $accounts, string $emptyLabel): array
    {
        $accountsById = [];
        $parentIds = [];
        foreach ($accounts as $account) {
            $accountsById[$account['id']] = $account;
            $parentId = $account['parent_id'] ?? null;
            if ($parentId !== null) {
                $parentIds[$parentId] = true;
            }
        }

        $visibleAccountIds = [];
        foreach ($accounts as $account) {
            if ((int)round((float)$account['saldo_akhir']) === 0) {
                continue;
            }

            $visibleAccountIds[$account['id']] = true;
            $parentId = $account['parent_id'] ?? null;
            $ancestorCount = 0;
            while (
                $parentId !== null
                && isset($accountsById[$parentId])
                && $ancestorCount < count($accountsById)
            ) {
                $visibleAccountIds[$parentId] = true;
                $parentId = $accountsById[$parentId]['parent_id'] ?? null;
                $ancestorCount++;
            }
        }

        $rows = [];
        foreach ($accounts as $account) {
            if (!isset($visibleAccountIds[$account['id']])) {
                continue;
            }

            $depth = 0;
            $parentId = $account['parent_id'] ?? null;
            while ($parentId !== null && isset($accountsById[$parentId]) && $depth < 3) {
                $depth++;
                $parentId = $accountsById[$parentId]['parent_id'] ?? null;
            }

            $row = [
                'type' => isset($parentIds[$account['id']]) ? 'parent' : 'item',
                'label' => $account['nama_akun'],
                'depth' => $depth
            ];
            if ((int)round((float)$account['saldo_akhir']) !== 0) {
                $row['amount'] = $account['saldo_akhir'];
            }
            $rows[] = $row;
        }

        return $rows ?: [['type' => 'item', 'label' => $emptyLabel]];
    }

    private function render(array $data): void
    {
        $asetData = array_values(array_filter($data, fn($d) => $d['tipe_akun'] === 'Aset'));
        $liabilitasData = array_values(array_filter($data, fn($d) => $d['tipe_akun'] === 'Liabilitas'));
        $ekuitasData = array_values(array_filter($data, fn($d) => $d['tipe_akun'] === 'Ekuitas'));

        $totalAset = array_sum(array_column($asetData, 'saldo_akhir'));
        $totalLiabilitas = array_sum(array_column($liabilitasData, 'saldo_akhir'));
        $totalEkuitas = array_sum(array_column($ekuitasData, 'saldo_akhir'));
        $totalLiabilitasEkuitas = $totalLiabilitas + $totalEkuitas;

        $leftRows = $this->buildAccountRows($asetData, 'Tidak ada saldo aset.');

        $rightRows = [['type' => 'section', 'label' => 'LIABILITAS']];
        $rightRows = array_merge($rightRows, $this->buildAccountRows($liabilitasData, 'Tidak ada saldo liabilitas.'));
        $rightRows[] = ['type' => 'total', 'label' => 'TOTAL LIABILITAS', 'amount' => $totalLiabilitas];
        $rightRows[] = ['type' => 'section', 'label' => 'EKUITAS'];
        $rightRows = array_merge($rightRows, $this->buildAccountRows($ekuitasData, 'Tidak ada saldo ekuitas.'));
        $rightRows[] = ['type' => 'total', 'label' => 'TOTAL EKUITAS', 'amount' => $totalEkuitas];
        $rowsBeforeGrandTotals = max(count($leftRows), count($rightRows));
        $leftRows = array_pad($leftRows, $rowsBeforeGrandTotals, ['type' => 'blank']);
        $rightRows = array_pad($rightRows, $rowsBeforeGrandTotals, ['type' => 'blank']);
        $leftRows[] = ['type' => 'total', 'label' => 'TOTAL ASET', 'amount' => $totalAset, 'bottom' => true];
        $rightRows[] = ['type' => 'total', 'label' => 'TOTAL LIABILITAS DAN EKUITAS', 'amount' => $totalLiabilitasEkuitas, 'bottom' => true];

        $leftX = $this->pdf->GetX();
        $columnWidth = $this->pdf->GetUsablePageWidth() / 2;
        $rightX = $leftX + $columnWidth;
        $rowCount = $rowsBeforeGrandTotals + 1;
        $rowHeight = 6.5;
        $rowIndex = 0;
        $this->pdf->SetDrawColor(148, 163, 184);
        $this->pdf->SetLineWidth(0.15);
        $this->pdf->SetCellMargin(2);
        $lastY = $this->renderColumnHeadings($leftX, $rightX, $columnWidth);

        while ($rowIndex < $rowCount) {
            $pageCapacity = (int)floor(($this->pdf->GetPageHeight() - 22 - $lastY) / $rowHeight);
            $remainingRows = $rowCount - $rowIndex;
            $signatureCapacity = (int)floor(($this->pdf->GetPageHeight() - 69 - $lastY - 3) / $rowHeight);
            $rowsOnPage = min($pageCapacity, $remainingRows);
            if ($remainingRows <= $pageCapacity && $remainingRows > $signatureCapacity && $signatureCapacity > 0) {
                $rowsOnPage = $remainingRows - $signatureCapacity;
            }
            $rowsLeftAfterPage = $rowCount - $rowIndex - $rowsOnPage;
            if ($rowsLeftAfterPage > 0 && $rowsLeftAfterPage < 3) {
                $rowsOnPage -= 3 - $rowsLeftAfterPage;
            }

            for ($offset = 0; $offset < $rowsOnPage; $offset++) {
                $currentIndex = $rowIndex + $offset;
                $this->renderSideRow($leftX, $lastY, $columnWidth, $leftRows[$currentIndex] ?? ['type' => 'blank']);
                $this->renderSideRow($rightX, $lastY, $columnWidth, $rightRows[$currentIndex] ?? ['type' => 'blank']);
                $lastY += $rowHeight;
            }
            $rowIndex += $rowsOnPage;

            if ($rowIndex < $rowCount) {
                $this->pdf->SetCellMargin(1);
                $this->pdf->AddPage('P');
                $this->pdf->SetDrawColor(148, 163, 184);
                $this->pdf->SetLineWidth(0.15);
                $this->pdf->SetCellMargin(2);
                $lastY = $this->renderColumnHeadings($leftX, $rightX, $columnWidth);
            }
        }

        $this->pdf->SetXY($leftX, $lastY + 3);
        $this->pdf->SetDrawColor(0, 0, 0);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->SetCellMargin(1);
    }

    // Tambahkan pemanggilan di akhir build, karena render dipanggil di dalam build
    public function build(): void
    {
        $tanggal = $this->params['tanggal'] ?? date('Y-m-d');
        if (empty($tanggal)) $tanggal = date('Y-m-d');
        
        // Normalisasi format tanggal ke Y-m-d untuk memastikan query SQL (tanggal < ?) bekerja dengan benar
        $tanggal = date('Y-m-d', strtotime($tanggal));
        
        $user_id = $this->params['user_id']; 
        $include_closing = filter_var($this->params['include_closing'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $this->pdf->SetTitle('Laporan Neraca');
        $this->pdf->report_title = 'Laporan Posisi Keuangan (Neraca)';
        $this->pdf->report_period = 'Per Tanggal: ' . date('d-m-Y', strtotime($tanggal));
        $this->pdf->AddPage('P');

        // Gunakan Repository untuk konsistensi data
        $repo = new LaporanRepository($this->conn);
        
        // Panggil metode terpusat untuk mendapatkan data neraca lengkap
        $neraca_accounts = $repo->getNeracaDataWithProfitLoss($user_id, $tanggal, $include_closing);
        
        $data = $neraca_accounts;

        $this->render($data);
        $this->pdf->signature_date = $tanggal;
        $this->pdf->RenderSignatureBlock();
    }
}