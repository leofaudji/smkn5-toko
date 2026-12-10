<?php
require_once __DIR__ . '/ReportBuilderInterface.php';
require_once PROJECT_ROOT . '/includes/Repositories/LaporanRepository.php';

class LabaRugiReportBuilder implements ReportBuilderInterface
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
        $start = $this->params['start'] ?? date('Y-m-01');
        $end = $this->params['end'] ?? date('Y-m-t');
        $user_id = $this->params['user_id'];
        $is_comparison = isset($this->params['compare']) && $this->params['compare'] === 'true';
        $start2 = $this->params['start2'] ?? null;
        $end2 = $this->params['end2'] ?? null;

        $this->pdf->SetTitle('Laporan Laba Rugi');
        $this->pdf->report_title = 'Laporan Laba Rugi';
        $period_text = 'Periode: ' . date('d M Y', strtotime($start)) . ' s/d ' . date('d M Y', strtotime($end));
        if ($is_comparison) {
            $period_text .= ' | Pembanding: ' . date('d M Y', strtotime($start2)) . ' s/d ' . date('d M Y', strtotime($end2));
        }
        $this->pdf->report_period = $period_text;

        $this->pdf->AddPage('P');

        // fetchData sekarang akan menangani pengambilan data utama dan pembanding
        $repo = new LaporanRepository($this->conn);
        $current_data = $repo->getLabaRugiData($user_id, $start, $end);
        $previous_data = null;
        if ($is_comparison && $start2 && $end2) {
            $previous_data = $repo->getLabaRugiData($user_id, $start2, $end2);
        }
        $data = ['current' => $current_data, 'previous' => $previous_data];

        $this->render($data);
    }

    private function render(array $data): void
    {
        $current = $data['current'];
        $previous = $data['previous'];
        $is_comparison = !!$previous;
        $calculate_change = function ($currentValue, $previousValue) {
            if ($previousValue == 0) return $currentValue > 0 ? 'Baru' : '-';
            $change = (($currentValue - $previousValue) / abs($previousValue)) * 100;
            return ($change >= 0 ? '+' : '') . number_format($change, 1) . '%';
        };
        $find_total = function ($periodData, $id) {
            foreach (array_merge($periodData['pendapatan'], $periodData['beban']) as $account) {
                if ($account['id'] == $id) return (float)$account['total'];
            }
            return 0.0;
        };

        $accountsByType = [];
        foreach (array_merge(
            $current['pendapatan'],
            $current['beban'],
            $previous ? $previous['pendapatan'] : [],
            $previous ? $previous['beban'] : []
        ) as $account) {
            $accountsByType[$account['tipe_akun']][$account['id']] = $account;
        }

        $rows = [];
        foreach (['Pendapatan', 'Beban'] as $type) {
            $rows[] = ['type' => 'section', 'label' => strtoupper($type)];
            $accounts = $accountsByType[$type] ?? [];
            if (!$accounts) {
                $rows[] = ['type' => 'empty', 'label' => 'Tidak ada data.'];
            } else {
                $visibleAccountCount = 0;
                foreach ($accounts as $account) {
                    $currentValue = $find_total($current, $account['id']);
                    $previousValue = $is_comparison ? $find_total($previous, $account['id']) : 0;
                    if ((int)round($currentValue) === 0 && (!$is_comparison || (int)round($previousValue) === 0)) {
                        continue;
                    }

                    $row = [
                        'type' => 'item',
                        'label' => $account['nama_akun'],
                        'current' => $currentValue
                    ];
                    if ($is_comparison) {
                        $row['previous'] = $previousValue;
                        $row['change'] = $calculate_change($currentValue, $previousValue);
                    }
                    $rows[] = $row;
                    $visibleAccountCount++;
                }
                if ($visibleAccountCount === 0) {
                    $rows[] = ['type' => 'empty', 'label' => 'Tidak ada saldo.'];
                }
            }

            $summaryKey = $type === 'Pendapatan' ? 'total_pendapatan' : 'total_beban';
            $summaryRow = [
                'type' => 'total',
                'label' => 'TOTAL ' . strtoupper($type),
                'current' => (float)$current['summary'][$summaryKey]
            ];
            if ($is_comparison) {
                $summaryRow['previous'] = (float)$previous['summary'][$summaryKey];
                $summaryRow['change'] = $calculate_change($summaryRow['current'], $summaryRow['previous']);
            }
            $rows[] = $summaryRow;
        }

        $netProfitRow = [
            'type' => 'net',
            'label' => 'LABA (RUGI) BERSIH',
            'current' => (float)$current['summary']['laba_bersih']
        ];
        if ($is_comparison) {
            $netProfitRow['previous'] = (float)$previous['summary']['laba_bersih'];
            $netProfitRow['change'] = $calculate_change($netProfitRow['current'], $netProfitRow['previous']);
        }
        $rows[] = $netProfitRow;

        $usableWidth = $this->pdf->GetUsablePageWidth();
        $descriptionWidth = $usableWidth * ($is_comparison ? 0.44 : 0.68);
        $currentWidth = $usableWidth * ($is_comparison ? 0.22 : 0.32);
        $previousWidth = $is_comparison ? $usableWidth * 0.22 : 0;
        $changeWidth = $is_comparison ? $usableWidth * 0.12 : 0;
        $columnWidths = [$descriptionWidth, $currentWidth];
        $headings = ['KETERANGAN', $is_comparison ? 'PERIODE SAAT INI' : 'JUMLAH (RP)'];
        if ($is_comparison) {
            $columnWidths[] = $previousWidth;
            $columnWidths[] = $changeWidth;
            $headings[] = 'PEMBANDING';
            $headings[] = 'PERUBAHAN';
        }

        $this->pdf->SetDrawColor(148, 163, 184);
        $this->pdf->SetLineWidth(0.15);
        $this->pdf->SetCellMargin(2);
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
                $this->renderTableRow($x, $y, $columnWidths, $rows[$rowIndex + $offset], $is_comparison);
                $y += $rowHeight;
            }
            $rowIndex += $rowsOnPage;

            if ($rowIndex < count($rows)) {
                $this->pdf->SetCellMargin(1);
                $this->pdf->AddPage('P');
                $this->pdf->SetDrawColor(148, 163, 184);
                $this->pdf->SetLineWidth(0.15);
                $this->pdf->SetCellMargin(2);
                $this->renderTableHeader($x, $columnWidths, $headings);
                $y = $this->pdf->GetY();
            }
        }

        $this->pdf->SetXY($x, $y + 3);
        $this->pdf->SetDrawColor(0, 0, 0);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->SetCellMargin(1);
        $this->pdf->signature_date = $this->params['end'] ?? date('Y-m-d');
        $this->pdf->RenderSignatureBlock();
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

    private function renderTableRow(float $x, float $y, array $columnWidths, array $row, bool $isComparison): void
    {
        $rowHeight = 6;
        $type = $row['type'];
        if ($type === 'section' || $type === 'empty') {
            $this->pdf->SetFont('Helvetica', $type === 'section' ? 'B' : 'I', $type === 'section' ? 9 : 8.5);
            $this->pdf->SetFillColor(241, 245, 249);
            $this->pdf->SetXY($x, $y);
            $this->pdf->Cell(array_sum($columnWidths), $rowHeight, $row['label'], 'LR', 0, 'L', $type === 'section');
            return;
        }

        $isEmphasis = $type === 'total' || $type === 'net';
        $this->pdf->SetFont('Helvetica', $isEmphasis ? 'B' : '', $type === 'net' ? 9 : 8.5);
        if ($type === 'net') {
            $this->pdf->SetFillColor($row['current'] >= 0 ? 220 : 254, $row['current'] >= 0 ? 252 : 226, $row['current'] >= 0 ? 231 : 226);
        }

        $values = [$row['label']];
        if (isset($row['current'])) $values[] = format_currency_pdf($row['current']);
        if ($isComparison) {
            $values[] = format_currency_pdf($row['previous'] ?? 0);
            $values[] = $row['change'] ?? '-';
        }

        $columnX = $x;
        foreach ($values as $index => $value) {
            $border = $isEmphasis ? 'T' : 'LR';
            if ($isEmphasis && $index === 0) $border = 'LT';
            if ($isEmphasis && $index === count($values) - 1) $border .= 'R';
            if ($type === 'net') $border .= 'B';
            $this->pdf->SetXY($columnX, $y);
            $this->pdf->Cell(
                $columnWidths[$index],
                $rowHeight,
                $value,
                $border,
                0,
                $index === 0 ? 'L' : 'R',
                $type === 'net'
            );
            $columnX += $columnWidths[$index];
        }
    }
}