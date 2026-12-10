<?php
require_once __DIR__ . '/ReportBuilderInterface.php';
require_once PROJECT_ROOT . '/includes/Repositories/LaporanRepository.php';

class ArusKasReportBuilder implements ReportBuilderInterface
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

    public function build(): void
    {
        $user_id = $this->params['user_id'];
        $start_date = $this->params['start'] ?? date('Y-m-01');
        $end_date = $this->params['end'] ?? date('Y-m-t');
        $include_closing = filter_var($this->params['include_closing'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $this->pdf->SetTitle('Laporan Arus Kas');
        $this->pdf->report_title = 'Laporan Arus Kas';
        $this->pdf->report_period = 'Periode: ' . date('d M Y', strtotime($start_date)) . ' - ' . date('d M Y', strtotime($end_date));
        $this->pdf->AddPage('P');

        // Gunakan Repository untuk mengambil data mentah
        $repo = new LaporanRepository($this->conn);
        $data = $repo->getArusKasData($user_id, $start_date, $end_date, $include_closing);

        // Proses data mentah menjadi format yang siap dirender
        $processed_data = $this->processData($data);

        $this->render($processed_data);
    }

    private function processData(array $raw_data): array
    {
        $arus_kas_operasi = ['total' => 0, 'details' => []];
        $arus_kas_investasi = ['total' => 0, 'details' => []];
        $arus_kas_pendanaan = ['total' => 0, 'details' => []];

        $add_detail = function(&$details, $key, $amount) {
            if (!isset($details[$key])) $details[$key] = 0;
            $details[$key] += $amount;
        };

        $laba_bersih = (float)$raw_data['laba_bersih'];
        if (abs($laba_bersih) > 0.001) {
            $arus_kas_operasi['total'] += $laba_bersih;
            $add_detail($arus_kas_operasi['details'], 'Laba Bersih', $laba_bersih);
        }

        foreach ($raw_data['transactions'] as $row) {
            $jumlah = (float)$row['net_flow'];
            $akun_lawan = $row['nama_akun'];
            $category = $row['cash_flow_category'] ?? 'Operasi';

            if ($category === 'Investasi') {
                $arus_kas_investasi['total'] += $jumlah;
                $add_detail($arus_kas_investasi['details'], $akun_lawan, $jumlah);
            } elseif ($category === 'Pendanaan') {
                $arus_kas_pendanaan['total'] += $jumlah;
                $add_detail($arus_kas_pendanaan['details'], $akun_lawan, $jumlah);
            } else { // Operasi
                $arus_kas_operasi['total'] += $jumlah;
                $add_detail($arus_kas_operasi['details'], $akun_lawan, $jumlah);
            }
        }

        $saldo_kas_awal = (float)$raw_data['saldo_kas_awal'];
        $saldo_kas_akhir = (float)$raw_data['saldo_kas_akhir'];
        $kenaikan_penurunan_kas = $saldo_kas_akhir - $saldo_kas_awal;

        return [
            'arus_kas_operasi' => $arus_kas_operasi,
            'arus_kas_investasi' => $arus_kas_investasi,
            'arus_kas_pendanaan' => $arus_kas_pendanaan,
            'kenaikan_penurunan_kas' => $kenaikan_penurunan_kas,
            'saldo_kas_awal' => $saldo_kas_awal,
            'saldo_kas_akhir_terhitung' => $saldo_kas_akhir
        ];
    }

    private function render(array $data): void
    {
        $rows = [];
        $sections = [
            ['title' => 'AKTIVITAS OPERASI', 'label' => 'OPERASI', 'data' => $data['arus_kas_operasi']],
            ['title' => 'AKTIVITAS INVESTASI', 'label' => 'INVESTASI', 'data' => $data['arus_kas_investasi']],
            ['title' => 'AKTIVITAS PENDANAAN', 'label' => 'PENDANAAN', 'data' => $data['arus_kas_pendanaan']]
        ];
        foreach ($sections as $section) {
            $rows[] = ['type' => 'section', 'label' => $section['title']];
            if (!$section['data']['details']) {
                $rows[] = ['type' => 'empty', 'label' => 'Tidak ada aktivitas.'];
            } else {
                foreach ($section['data']['details'] as $label => $amount) {
                    $rows[] = ['type' => 'item', 'label' => $label, 'amount' => (float)$amount];
                }
            }
            $rows[] = [
                'type' => 'total',
                'label' => 'TOTAL ARUS KAS ' . $section['label'],
                'amount' => (float)$section['data']['total']
            ];
        }
        $rows[] = [
            'type' => 'total',
            'label' => 'KENAIKAN (PENURUNAN) BERSIH KAS',
            'amount' => $data['kenaikan_penurunan_kas']
        ];
        $rows[] = [
            'type' => 'item',
            'label' => 'SALDO KAS PADA AWAL PERIODE',
            'amount' => $data['saldo_kas_awal']
        ];
        $rows[] = [
            'type' => 'closing',
            'label' => 'SALDO KAS PADA AKHIR PERIODE',
            'amount' => $data['saldo_kas_akhir_terhitung']
        ];

        $usableWidth = $this->pdf->GetUsablePageWidth();
        $columnWidths = [$usableWidth * 0.68, $usableWidth * 0.32];
        $headings = ['KETERANGAN', 'JUMLAH (RP)'];
        $this->applyTableStyle();
        $x = $this->pdf->GetX();
        $this->renderTableHeader($x, $columnWidths, $headings);
        $y = $this->pdf->GetY();
        $rowHeight = 6;
        $rowIndex = 0;
        while ($rowIndex < count($rows)) {
            $pageCapacity = (int)floor(($this->pdf->GetPageHeight() - 22 - $y) / $rowHeight);
            $remainingRows = count($rows) - $rowIndex;
            $signatureCapacity = (int)floor(($this->pdf->GetPageHeight() - 69 - $y - 3) / $rowHeight);
            $rowsOnPage = min($pageCapacity, $remainingRows);
            if ($remainingRows <= $pageCapacity && $remainingRows > $signatureCapacity && $signatureCapacity > 0) {
                $rowsOnPage = $remainingRows - $signatureCapacity;
            }
            $rowsLeftAfterPage = $remainingRows - $rowsOnPage;
            if ($rowsLeftAfterPage > 0 && $rowsLeftAfterPage < 3) {
                $rowsOnPage -= 3 - $rowsLeftAfterPage;
            }

            for ($offset = 0; $offset < $rowsOnPage; $offset++) {
                $this->renderTableRow($x, $y, $columnWidths, $rows[$rowIndex + $offset]);
                $y += $rowHeight;
            }
            $rowIndex += $rowsOnPage;

            if ($rowIndex < count($rows)) {
                $this->pdf->SetCellMargin(1);
                $this->pdf->AddPage('P');
                $this->applyTableStyle();
                $this->renderTableHeader($x, $columnWidths, $headings);
                $y = $this->pdf->GetY();
            }
        }

        $this->pdf->SetXY($x, $y + 3);
        $this->resetTableStyle();
        $this->pdf->signature_date = $this->params['end'] ?? date('Y-m-d');
        $this->pdf->RenderSignatureBlock();
    }

    private function applyTableStyle(): void
    {
        $this->pdf->SetDrawColor(148, 163, 184);
        $this->pdf->SetLineWidth(0.15);
        $this->pdf->SetCellMargin(2);
    }

    private function resetTableStyle(): void
    {
        $this->pdf->SetDrawColor(0, 0, 0);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->SetCellMargin(1);
    }

    private function renderTableHeader(float $x, array $columnWidths, array $headings): void
    {
        $y = $this->pdf->GetY();
        $this->pdf->SetFont('Helvetica', 'B', 9);
        $this->pdf->SetFillColor(226, 232, 240);
        foreach ($headings as $index => $heading) {
            $this->pdf->SetXY($x, $y);
            $this->pdf->Cell($columnWidths[$index], 8, $heading, 1, 0, $index === 0 ? 'L' : 'C', true);
            $x += $columnWidths[$index];
        }
        $this->pdf->SetXY($this->pdf->GetX(), $y + 8);
    }

    private function renderTableRow(float $x, float $y, array $columnWidths, array $row): void
    {
        $rowHeight = 6;
        $type = $row['type'];
        if ($type === 'section' || $type === 'empty') {
            $this->pdf->SetFont('Helvetica', $type === 'section' ? 'B' : 'I', $type === 'section' ? 9 : 8.5);
            $this->pdf->SetFillColor(241, 245, 249);
            $this->pdf->SetXY($x, $y);
            $this->pdf->Cell(
                array_sum($columnWidths),
                $rowHeight,
                $row['label'],
                'LR',
                0,
                'L',
                $type === 'section'
            );
            return;
        }

        $isEmphasis = $type === 'total' || $type === 'closing';
        $this->pdf->SetFont('Helvetica', $isEmphasis ? 'B' : '', 8.5);
        if ($type === 'closing') {
            $this->pdf->SetFillColor(220, 252, 231);
        }

        $values = [$row['label'], format_currency_pdf($row['amount'])];
        foreach ($values as $index => $value) {
            $border = $isEmphasis ? 'T' : 'LR';
            if ($isEmphasis && $index === 0) $border = 'LT';
            if ($isEmphasis && $index === count($values) - 1) $border .= 'R';
            if ($type === 'closing') $border .= 'B';
            $this->pdf->SetXY($x, $y);
            $this->pdf->Cell(
                $columnWidths[$index],
                $rowHeight,
                $value,
                $border,
                0,
                $index === 0 ? 'L' : 'R',
                $type === 'closing'
            );
            $x += $columnWidths[$index];
        }
    }
}