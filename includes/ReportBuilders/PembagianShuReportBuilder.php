<?php
require_once __DIR__ . '/ReportBuilderInterface.php';
require_once PROJECT_ROOT . '/includes/Repositories/LaporanRepository.php';

class PembagianShuReportBuilder implements ReportBuilderInterface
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

        $repo = new LaporanRepository($this->conn);
        $data = $repo->getPembagianShuData($user_id, $tahun);

        $this->render($data);
    }

    private function render(array $data): void
    {
        $s = $data['summary'];
        $pengurus = $data['pengurus_list'];
        $members = $data['members'];
        $tahun = $s['tahun'];

        $this->pdf->SetTitle('Laporan Pembagian SHU Tahun ' . $tahun);
        $this->pdf->report_title = 'Laporan Pembagian SHU';
        $this->pdf->report_period = 'Tahun Buku: ' . $tahun;
        $this->pdf->AddPage('P');

        // 1. Ringkasan Alokasi Utama
        $this->pdf->SetFont('Helvetica', 'B', 9);
        $this->pdf->SetFillColor(245, 247, 250);
        $this->pdf->Cell(47, 7, 'Laba Bersih ' . $tahun, 1, 0, 'C', true);
        $this->pdf->Cell(48, 7, 'Anggota (' . $s['anggota_percent'] . '%)', 1, 0, 'C', true);
        $this->pdf->Cell(50, 7, 'Pengurus & Pengawas (' . $s['pengurus_percent'] . '%)', 1, 0, 'C', true);
        $this->pdf->Cell(45, 7, 'Cadangan (' . $s['cadangan_percent'] . '%)', 1, 1, 'C', true);

        $this->pdf->SetFont('Helvetica', '', 9);
        $this->pdf->Cell(47, 7, format_currency_pdf($s['laba_bersih']), 1, 0, 'C');
        $this->pdf->Cell(48, 7, format_currency_pdf($s['anggota_pool']), 1, 0, 'C');
        $this->pdf->Cell(50, 7, format_currency_pdf($s['pengurus_pool']), 1, 0, 'C');
        $this->pdf->Cell(45, 7, format_currency_pdf($s['cadangan_pool']), 1, 1, 'C');
        $this->pdf->Ln(6);

        // 2. Rincian Pengurus & Pengawas
        $this->pdf->SetFont('Helvetica', 'B', 10);
        $this->pdf->Cell(0, 6, 'A. Pembagian SHU Pengurus & Pengawas', 0, 1, 'L');
        $this->pdf->SetFont('Helvetica', 'B', 8);
        $this->pdf->SetFillColor(230, 230, 230);
        $this->pdf->Cell(8, 7, 'No', 1, 0, 'C', true);
        $this->pdf->Cell(56, 7, 'Jabatan', 1, 0, 'L', true);
        $this->pdf->Cell(38, 7, 'Nama', 1, 0, 'L', true);
        $this->pdf->Cell(18, 7, 'Kategori', 1, 0, 'C', true);
        $this->pdf->Cell(14, 7, 'Porsi', 1, 0, 'R', true);
        $this->pdf->Cell(28, 7, 'Nominal SHU', 1, 0, 'R', true);
        $this->pdf->Cell(28, 7, 'Tanda Tangan', 1, 1, 'C', true);

        $this->pdf->SetFont('Helvetica', '', 8);
        foreach ($pengurus as $i => $row) {
            $ttd_label = ($i + 1) . '.';
            $ttd_align = ($i % 2 === 0) ? 'L' : 'C';
            $this->pdf->Cell(8, 9, $i + 1, 1, 0, 'C');
            $this->pdf->Cell(56, 9, substr($row['jabatan'], 0, 32), 1, 0, 'L');
            $this->pdf->Cell(38, 9, substr($row['nama'], 0, 22), 1, 0, 'L');
            $this->pdf->Cell(18, 9, $row['kategori'], 1, 0, 'C');
            $this->pdf->Cell(14, 9, number_format((float)$row['persen'], 2, ',', '.') . '%', 1, 0, 'R');
            $this->pdf->Cell(28, 9, format_currency_pdf($row['nominal']), 1, 0, 'R');
            $this->pdf->Cell(28, 9, $ttd_label, 1, 1, $ttd_align);
        }
        $this->pdf->SetFont('Helvetica', 'B', 8);
        $this->pdf->SetFillColor(240, 240, 240);
        $this->pdf->Cell(120, 7, 'Total Terkonfigurasi Pengurus & Pengawas', 1, 0, 'R', true);
        $this->pdf->Cell(14, 7, number_format((float)$s['pengurus_configured_percent'], 2, ',', '.') . '%', 1, 0, 'R', true);
        $this->pdf->Cell(28, 7, format_currency_pdf($s['pengurus_configured_total']), 1, 0, 'R', true);
        $this->pdf->Cell(28, 7, '', 1, 1, 'C', true);

        // 3. Rincian SHU Belanja Anggota (mulai di halaman baru dengan header berulang)
        $this->pdf->AddPage('P');
        $this->pdf->SetFont('Helvetica', 'B', 10);
        $this->pdf->Cell(0, 6, 'B. Pembagian SHU Belanja Anggota (' . $s['anggota_percent'] . '%)', 0, 1, 'L');
        $this->renderAnggotaTableHeader();

        $this->pdf->SetFont('Helvetica', '', 8);
        if (empty($members)) {
            $this->pdf->Cell(190, 10, 'Tidak ada data belanja anggota pada tahun ini.', 1, 1, 'C');
        } else {
            $tot_b = 0;
            $tot_t = 0;
            $tot_s = 0;
            $pageLimitY = $this->pdf->GetPageHeight() - 22;

            foreach ($members as $idx => $m) {
                if ($this->pdf->GetY() + 9 > $pageLimitY) {
                    $this->pdf->AddPage('P');
                    $this->renderAnggotaTableHeader();
                    $this->pdf->SetFont('Helvetica', '', 8);
                }

                $b = (float)$m['total_belanja'];
                $t = (int)$m['total_transaksi'];
                $sh = (float)$m['shu'];
                $tot_b += $b;
                $tot_t += $t;
                $tot_s += $sh;

                $ttd_label = ($idx + 1) . '.';
                $ttd_align = ($idx % 2 === 0) ? 'L' : 'C';

                $this->pdf->Cell(8, 9, $idx + 1, 1, 0, 'C');
                $this->pdf->Cell(22, 9, $m['nomor_anggota'], 1, 0, 'C');
                $this->pdf->Cell(54, 9, substr($m['nama_lengkap'], 0, 30), 1, 0, 'L');
                $this->pdf->Cell(12, 9, number_format($t, 0, ',', '.'), 1, 0, 'C');
                $this->pdf->Cell(26, 9, format_currency_pdf($b), 1, 0, 'R');
                $this->pdf->Cell(14, 9, number_format((float)$m['porsi_persen'], 2, ',', '.') . '%', 1, 0, 'R');
                $this->pdf->Cell(26, 9, format_currency_pdf($sh), 1, 0, 'R');
                $this->pdf->Cell(28, 9, $ttd_label, 1, 1, $ttd_align);
            }
            if ($this->pdf->GetY() + 7 > $pageLimitY) {
                $this->pdf->AddPage('P');
                $this->renderAnggotaTableHeader();
            }
            $this->pdf->SetFont('Helvetica', 'B', 8);
            $this->pdf->SetFillColor(240, 240, 240);
            $this->pdf->Cell(84, 7, 'TOTAL', 1, 0, 'R', true);
            $this->pdf->Cell(12, 7, number_format($tot_t, 0, ',', '.'), 1, 0, 'C', true);
            $this->pdf->Cell(26, 7, format_currency_pdf($tot_b), 1, 0, 'R', true);
            $this->pdf->Cell(14, 7, '', 1, 0, 'R', true);
            $this->pdf->Cell(26, 7, format_currency_pdf($tot_s), 1, 0, 'R', true);
            $this->pdf->Cell(28, 7, '', 1, 1, 'C', true);
        }

        $this->pdf->signature_date = $tahun . '-12-31';
        $this->pdf->RenderSignatureBlock();
    }

    private function renderAnggotaTableHeader(): void
    {
        $this->pdf->SetFont('Helvetica', 'B', 8);
        $this->pdf->SetFillColor(230, 230, 230);
        $this->pdf->Cell(8, 7, 'No', 1, 0, 'C', true);
        $this->pdf->Cell(22, 7, 'No. Anggota', 1, 0, 'C', true);
        $this->pdf->Cell(54, 7, 'Nama Anggota', 1, 0, 'L', true);
        $this->pdf->Cell(12, 7, 'Trx', 1, 0, 'C', true);
        $this->pdf->Cell(26, 7, 'Total Belanja', 1, 0, 'R', true);
        $this->pdf->Cell(14, 7, 'Porsi', 1, 0, 'R', true);
        $this->pdf->Cell(26, 7, 'SHU Anggota', 1, 0, 'R', true);
        $this->pdf->Cell(28, 7, 'Tanda Tangan', 1, 1, 'C', true);
    }
}
