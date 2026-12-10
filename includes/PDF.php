<?php
require_once PROJECT_ROOT . '/includes/fpdf.php';

if (!function_exists('format_currency_pdf')) {
    function format_currency_pdf($number) {
        if (!is_numeric($number)) {
            return 'Rp 0';
        }
        $is_negative = $number < 0;
        $formatted_number = 'Rp ' . number_format(abs($number), 0, ',', '.');
        return $is_negative ? '(' . $formatted_number . ')' : $formatted_number;
    }
}

class PDF extends FPDF
{
    public $report_title = '';
    public $report_period = '';
    public $signature_date = null;

    // Page header
    function Header()
    {
        global $housing_name; // Pastikan variabel ini di-pass dari laporan_cetak_handler.php

        $startX = $this->GetX();
        $startY = $this->GetY();
        $logoWidth = 36;
        $logoHeight = 0;

        // Ambil teks header dari pengaturan
        $header1 = trim((string)get_setting('pdf_header_line1', 'UNIT USAHA TOKO'));
        $header2_raw = trim((string)get_setting('pdf_header_line2', ''));
        $shop_name = trim((string)get_setting('shop_name', strtoupper($housing_name ?? 'NAMA PERUSAHAAN')));
        $header2 = ($header2_raw === '' || strtoupper($header2_raw) === 'KOPERASI') && $shop_name !== ''
            ? $shop_name
            : $header2_raw;
        $header3 = trim((string)get_setting('pdf_header_line3', get_setting('shop_address', '')));

        // Tinggi blok teks: 5.5 + 6 + 5 = 16.5mm
        $textBlockHeight = 16.5;
        $y_after_logo = $startY;
        $textX = $startX;

        // --- 1. Logo di kiri ---
        $logo_path = get_setting('app_logo');
        if ($logo_path) {
            $full_logo_path = PROJECT_ROOT . '/' . $logo_path;
            if (file_exists($full_logo_path)) {
                list($imgWidth, $imgHeight) = getimagesize($full_logo_path);
                $aspectRatio = $imgHeight / $imgWidth;
                $logoHeight = $logoWidth * $aspectRatio;
                $logoY = max(2, $startY + (($textBlockHeight - $logoHeight) / 2));
                $this->Image($full_logo_path, $startX, $logoY, $logoWidth, $logoHeight);
                $y_after_logo = $logoY + $logoHeight;
                $textX = $startX + $logoWidth + 4;
            }
        }

        // --- 2. Kotak Info Dokumen di pojok kanan atas ---
        $boxW = 38;
        $boxX = $this->w - $this->rMargin - $boxW;
        $this->SetFillColor(248, 250, 252);
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.2);
        $this->Rect($boxX, $startY, $boxW, 15, 'DF');

        $this->SetFont('Helvetica', 'B', 7);
        $this->SetTextColor(71, 85, 105);
        $this->SetXY($boxX + 2, $startY + 1.2);
        $this->Cell($boxW - 4, 4, 'DOKUMEN LAPORAN', 0, 1, 'L');
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(100, 116, 139);
        $this->SetX($boxX + 2);
        $this->Cell($boxW - 4, 4.2, 'Cetak: ' . date('d/m/Y H:i'), 0, 1, 'L');
        $this->SetX($boxX + 2);
        $this->Cell($boxW - 4, 4.2, 'Halaman: ' . $this->PageNo() . ' / {nb}', 0, 1, 'L');

        // --- 3. Teks kop surat rata kiri tepat di samping logo ---
        $textW = max(50, $boxX - $textX - 3);
        $this->SetXY($textX, $startY);
        $this->SetFont('Helvetica', 'B', 11.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell($textW, 5.5, $header1, 0, 1, 'L');
        $this->SetX($textX);
        $this->SetFont('Helvetica', 'B', 9.5);
        $this->SetTextColor(30, 41, 59);
        $this->Cell($textW, 5.5, $header2, 0, 1, 'L');
        $this->SetX($textX);
        $this->SetFont('Helvetica', '', 8.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell($textW, 5, $header3, 0, 1, 'L');

        $y_after_text = max($this->GetY(), $startY + 15);
        $bottom_y = max($y_after_text, $y_after_logo) + 2;

        // Garis ganda khas kop surat resmi (tebal + tipis)
        $this->SetDrawColor(30, 41, 59);
        $this->SetLineWidth(0.6);
        $this->Line($this->lMargin, $bottom_y, $this->w - $this->rMargin, $bottom_y);
        $this->SetLineWidth(0.2);
        $this->Line($this->lMargin, $bottom_y + 1.1, $this->w - $this->rMargin, $bottom_y + 1.1);
        $this->SetY($bottom_y + 3.5);

        // Report Title and Period (tanpa banner kotak)
        $usableW = $this->w - $this->lMargin - $this->rMargin;
        $this->SetFont('Helvetica', 'B', 11.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell($usableW, 6, strtoupper($this->report_title), 0, 1, 'C');
        $this->SetFont('Helvetica', '', 9.5);
        $this->SetTextColor(71, 85, 105);
        $this->Cell($usableW, 5, $this->report_period, 0, 1, 'C');

        // Reset warna & ketebalan garis agar tabel berikutnya tetap standar
        $this->SetDrawColor(0, 0, 0);
        $this->SetTextColor(0, 0, 0);
        $this->SetLineWidth(0.2);
        $this->Ln(4);
    }

    // Page footer
    function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('Helvetica', 'I', 8);
        $this->Cell(0, 10, 'Halaman ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
    }
    
    function _endpage()
    {
        parent::_endpage();
        $this->PageInfo[$this->page]['size'] = array($this->wPt, $this->hPt);
        $this->PageInfo[$this->page]['rotation'] = $this->CurRotation;
    }

    function GetPageWidth()
    {
        return $this->w;
    }

    function GetUsablePageWidth()
    {
        return $this->w - $this->lMargin - $this->rMargin;
    }

    function GetPageHeight()
    {
        return $this->h;
    }

    function SetCellMargin(float $margin): void
    {
        $this->cMargin = $margin;
    }

    function GetOrientation()
    {
        return $this->CurOrientation;
    }
    
    function RenderSignatureBlock()
    {
        // Cek apakah ruang tersisa cukup untuk blok tanda tangan (~45mm).
        // Jika tidak, tambahkan halaman baru secara otomatis.
        $needed_space = 48;
        if ($this->GetY() > ($this->PageBreakTrigger - $needed_space)) {
            $this->AddPage($this->CurOrientation, $this->CurPageSize, $this->CurRotation);
            $this->Ln(4);
        } else {
            $this->Ln(6);
        }
        $this->SignatureBlock();
    }

    function SignatureBlock()
    {
        // Ambil data dari settings
        $ketua_name = get_setting('signature_ketua_name', '.........................');
        $bendahara_name = get_setting('signature_bendahara_name', '.........................');
        $ketua_title = 'Mengetahui,';
        $bendahara_title = 'Dibuat oleh,';
        $city = get_setting('app_city', 'Kota Anda');
        
        // Ambil path gambar stempel dan tanda tangan dari pengaturan
        $stamp_path = get_setting('stamp_image');
        $signature_path = get_setting('signature_image');
        $full_stamp_path = $stamp_path ? PROJECT_ROOT . '/' . $stamp_path : null;
        $full_signature_path = $signature_path ? PROJECT_ROOT . '/' . $signature_path : null;

        // Gunakan tanggal spesifik jika diatur, jika tidak gunakan tanggal hari ini
        $reportDate = $this->signature_date ? strtotime($this->signature_date) : time();
        
        // Array untuk nama bulan dalam bahasa Indonesia
        $indonesian_months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $day = date('d', $reportDate);
        $month_num = (int)date('n', $reportDate);
        $year = date('Y', $reportDate);

        $indonesian_month_name = $indonesian_months[$month_num];

        $formattedDate = $day . ' ' . $indonesian_month_name . ' ' . $year;

        // Lebar kolom dinamis menyesuaikan lebar halaman aktual (baik Portrait maupun Landscape)
        $usable_width = $this->w - $this->lMargin - $this->rMargin;
        $col_width = $usable_width / 2;

        $this->SetFont('Helvetica', '', 10);

        // Tanggal di kolom kanan, rata tengah
        $this->Cell($col_width, 5, '', 0, 0);
        $this->Cell($col_width, 5, $city . ', ' . $formattedDate, 0, 1, 'C');
        $this->Ln(3);

        // Kolom Tanda Tangan
        $this->Cell($col_width, 5, $ketua_title, 0, 0, 'C');
        $this->Cell($col_width, 5, $bendahara_title, 0, 1, 'C');

        // Simpan posisi Y saat ini sebelum menambahkan gambar
        $y_pos_before_images = $this->GetY();

        // Render Stempel di kolom kiri (Ketua)
        if ($full_stamp_path && file_exists($full_stamp_path)) {
            $stamp_x = $this->lMargin + ($col_width - 35) / 2;
            $this->Image($full_stamp_path, $stamp_x, $y_pos_before_images + 1, 35, 0, 'PNG');
        }

        // Render Tanda Tangan di kolom kanan (Bendahara)
        if ($full_signature_path && file_exists($full_signature_path)) {
            $sig_x = $this->lMargin + $col_width + ($col_width - 40) / 2;
            $this->Image($full_signature_path, $sig_x, $y_pos_before_images + 1, 40, 0, 'PNG');
        }

        // Kembalikan posisi Y ke bawah gambar untuk mencetak nama
        $this->SetY($y_pos_before_images + 18);

        $this->SetFont('Helvetica', 'B', 10);
        $this->Cell($col_width, 5, $ketua_name, 0, 0, 'C');
        $this->Cell($col_width, 5, $bendahara_name, 0, 1, 'C');
    }

    function Row($w, $data, $align = 'L', $height = 6, $border = 1, $fill = false)
    {
        // Compute the number of lines a MultiCell of width w will take
        $nb = 0;
        foreach ($data as $i => $v) {
            $nb = max($nb, $this->NbLines($w[$i], $v));
        }
        $h = $height * $nb;
        
        // Issue a page break first if needed
        $this->CheckPageBreak($h);
        
        // Draw the cells of the row
        foreach ($data as $i => $v) {
            $width = $w[$i];
            $a = isset($align[$i]) ? $align[$i] : (is_string($align) ? $align : 'L');
            
            // Save the current position
            $x = $this->GetX();
            $y = $this->GetY();
            
            // Draw the border
            if ($border) {
                $this->Rect($x, $y, $width, $h);
            }
            
            // Print the text
            $this->MultiCell($width, $height, $v, 0, $a, $fill);
            
            // Put the position to the right of the cell
            $this->SetXY($x + $width, $y);
        }
        
        // Go to the next line
        $this->Ln($h);
    }

    function CheckPageBreak($h)
    {
        // If the height h would cause an overflow, add a new page immediately
        if ($this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
    }

    function NbLines($w, $txt)
    {
        // Computes the number of lines a MultiCell of width w will take
        if (!isset($this->CurrentFont)) {
            return 1;
        }
        $cw = &$this->CurrentFont['cw'];
        if ($w == 0) {
            $w = $this->w - $this->rMargin - $this->x;
        }
        $wmax = ($w - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', (string)$txt);
        $nb = strlen($s);
        if ($nb > 0 and $s[$nb - 1] == "\n") {
            $nb--;
        }
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c == "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
                continue;
            }
            if ($c == ' ') {
                $sep = $i;
            }
            $l += $cw[$c];
            if ($l > $wmax) {
                if ($sep == -1) {
                    if ($i == $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }
        return $nl;
    }
}
?>