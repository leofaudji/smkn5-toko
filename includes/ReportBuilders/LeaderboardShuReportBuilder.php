<?php
require_once __DIR__ . '/ReportBuilderInterface.php';
require_once PROJECT_ROOT . '/includes/Repositories/LaporanRepository.php';

class LeaderboardShuReportBuilder implements ReportBuilderInterface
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
        $user_id = (int)$this->params['user_id'];
        $tahun = isset($this->params['tahun']) ? (int)$this->params['tahun'] : (int)date('Y');
        if ($tahun < 2000 || $tahun > 2100) $tahun = (int)date('Y');

        $shu_percent = isset($this->params['shu_percent']) ? (float)$this->params['shu_percent'] : 40.0;
        if ($shu_percent < 0) $shu_percent = 0.0;
        if ($shu_percent > 100) $shu_percent = 100.0;

        $period_raw = $this->params['days'] ?? 'year';

        $repo = new LaporanRepository($this->conn);
        $data = $repo->getLeaderboardShuData($user_id, $tahun, $shu_percent, $period_raw);

        $this->render($data);
    }

    private function render(array $data): void
    {
        $summary = $data['summary'];
        $members = $data['members'];
        $tahun = $summary['tahun'];
        $shu_pct = $summary['shu_percent'];

        $this->pdf->SetTitle('Laporan Pembagian SHU Belanja Anggota');
        $this->pdf->report_title = 'Laporan Pembagian SHU Belanja Anggota';
        $this->pdf->report_period = 'Tahun Belanja: ' . $tahun . ' (Alokasi SHU: ' . $shu_pct . '% dari Laba Bersih)';
        $this->pdf->AddPage('P');

        // Summary box
        $this->pdf->SetFont('Helvetica', 'B', 9);
        $this->pdf->SetFillColor(245, 247, 250);
        $this->pdf->Cell(63, 7, 'Laba Bersih ' . $tahun, 1, 0, 'C', true);
        $this->pdf->Cell(63, 7, 'Alokasi SHU (' . $shu_pct . '%)', 1, 0, 'C', true);
        $this->pdf->Cell(64, 7, 'Total Belanja Anggota ' . $tahun, 1, 1, 'C', true);

        $this->pdf->SetFont('Helvetica', '', 9);
        $this->pdf->Cell(63, 7, format_currency_pdf($summary['laba_bersih']), 1, 0, 'C');
        $this->pdf->Cell(63, 7, format_currency_pdf($summary['shu_pool']), 1, 0, 'C');
        $this->pdf->Cell(64, 7, format_currency_pdf($summary['total_belanja_tahun']), 1, 1, 'C');
        $this->pdf->Ln(4);

        // Table Header
        $this->pdf->SetFont('Helvetica', 'B', 8);
        $this->pdf->SetFillColor(230, 230, 230);
        $this->pdf->Cell(10, 8, 'No', 1, 0, 'C', true);
        $this->pdf->Cell(24, 8, 'No. Anggota', 1, 0, 'C', true);
        $this->pdf->Cell(66, 8, 'Nama Anggota', 1, 0, 'L', true);
        $this->pdf->Cell(14, 8, 'Trx', 1, 0, 'C', true);
        $this->pdf->Cell(32, 8, 'Total Belanja', 1, 0, 'R', true);
        $this->pdf->Cell(14, 8, 'Porsi', 1, 0, 'R', true);
        $this->pdf->Cell(30, 8, 'SHU (' . $shu_pct . '%)', 1, 1, 'R', true);

        $this->pdf->SetFont('Helvetica', '', 8);
        if (empty($members)) {
            $this->pdf->Cell(190, 10, 'Tidak ada data belanja anggota untuk periode ini.', 1, 1, 'C');
            return;
        }

        $total_belanja_sum = 0;
        $total_trx_sum = 0;
        $total_shu_sum = 0;

        foreach ($members as $idx => $row) {
            $belanja = (float)$row['total_belanja'];
            $trx = (int)$row['total_transaksi'];
            $shu = (float)$row['shu'];
            $total_belanja_sum += $belanja;
            $total_trx_sum += $trx;
            $total_shu_sum += $shu;

            $this->pdf->Cell(10, 6.5, $idx + 1, 1, 0, 'C');
            $this->pdf->Cell(24, 6.5, $row['nomor_anggota'], 1, 0, 'C');
            $this->pdf->Cell(66, 6.5, substr($row['nama_lengkap'], 0, 36), 1, 0, 'L');
            $this->pdf->Cell(14, 6.5, number_format($trx, 0, ',', '.'), 1, 0, 'C');
            $this->pdf->Cell(32, 6.5, format_currency_pdf($belanja), 1, 0, 'R');
            $this->pdf->Cell(14, 6.5, number_format((float)$row['porsi_persen'], 2, ',', '.') . '%', 1, 0, 'R');
            $this->pdf->Cell(30, 6.5, format_currency_pdf($shu), 1, 1, 'R');
        }

        // Footer Total
        $this->pdf->SetFont('Helvetica', 'B', 8);
        $this->pdf->SetFillColor(240, 240, 240);
        $this->pdf->Cell(100, 7, 'TOTAL', 1, 0, 'R', true);
        $this->pdf->Cell(14, 7, number_format($total_trx_sum, 0, ',', '.'), 1, 0, 'C', true);
        $this->pdf->Cell(32, 7, format_currency_pdf($total_belanja_sum), 1, 0, 'R', true);
        $this->pdf->Cell(14, 7, '', 1, 0, 'R', true);
        $this->pdf->Cell(30, 7, format_currency_pdf($total_shu_sum), 1, 1, 'R', true);

        $this->pdf->signature_date = $tahun . '-12-31';
        $this->pdf->RenderSignatureBlock();
    }
}
