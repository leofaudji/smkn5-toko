<?php

class LaporanRepository
{
    private $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Mengambil semua data yang diperlukan untuk Laporan Harian.
     *
     * @param int $user_id
     * @param string $tanggal
     * @return array
     */
    public function getLaporanHarianData(int $user_id, string $tanggal): array
    {
        $tanggal_sebelumnya = date('Y-m-d', strtotime($tanggal . ' -1 day'));
        $saldo_awal = get_cash_balance_on_date($this->conn, $user_id, $tanggal_sebelumnya);
        
        $stmt_entries = $this->conn->prepare("
            SELECT 
                ref_type as source,
                ref_id as id,
                gl.nomor_referensi as ref,
                keterangan,
                SUM(CASE WHEN a.is_kas = 1 THEN gl.debit ELSE 0 END) as pemasukan,
                SUM(CASE WHEN a.is_kas = 1 THEN gl.kredit ELSE 0 END) as pengeluaran,
                (SELECT GROUP_CONCAT(acc.nama_akun SEPARATOR ', ') FROM general_ledger gl_inner JOIN accounts acc ON gl_inner.account_id = acc.id WHERE gl_inner.ref_id = gl.ref_id AND gl_inner.ref_type = gl.ref_type AND acc.is_kas = 0) as akun_terkait
            FROM general_ledger gl
            JOIN accounts a ON gl.account_id = a.id
            WHERE gl.user_id = ? AND gl.tanggal = ?
            GROUP BY source, id, ref, keterangan, tanggal
            ORDER BY gl.created_at ASC
        ");
        $stmt_entries->bind_param('is', $user_id, $tanggal);
        $stmt_entries->execute();
        $all_transactions = stmt_fetch_all($stmt_entries);
        $stmt_entries->close();
        
        $total_pemasukan = array_sum(array_column($all_transactions, 'pemasukan'));
        $total_pengeluaran = array_sum(array_column($all_transactions, 'pengeluaran'));

        $saldo_akhir = $saldo_awal + $total_pemasukan - $total_pengeluaran;

        return [
            'saldo_awal' => $saldo_awal, 
            'transaksi' => $all_transactions, 
            'total_pemasukan' => $total_pemasukan, 
            'total_pengeluaran' => $total_pengeluaran, 
            'saldo_akhir' => $saldo_akhir
        ];
    }

    /**
     * Mengambil data untuk Laporan Laba Rugi pada periode tertentu.
     *
     * @param int $user_id
     * @param string $tanggal_mulai
     * @param string $tanggal_akhir
     * @return array
     */
    public function getLabaRugiData(int $user_id, string $tanggal_mulai, string $tanggal_akhir, bool $include_closing = false): array
    {
        // Laporan Laba Rugi hanya menghitung mutasi dalam periode yang ditentukan.
        // Saldo awal akun pendapatan dan beban selalu dianggap nol di awal periode.
        $closing_filter = !$include_closing ? "AND gl.keterangan NOT LIKE 'Jurnal Penutup Periode%'" : "";

        $stmt = $this->conn->prepare("
            SELECT
                a.id, a.nama_akun, a.tipe_akun,
                -- Hitung mutasi dalam periode
                COALESCE((SELECT SUM(
                    CASE
                        WHEN a.tipe_akun = 'Pendapatan' THEN gl.kredit - gl.debit
                        WHEN a.tipe_akun = 'Beban' THEN gl.debit - gl.kredit
                        ELSE 0
                    END
                ) FROM general_ledger gl WHERE gl.account_id = a.id AND gl.tanggal BETWEEN ? AND ? {$closing_filter}), 0) as total
            FROM accounts a
            WHERE a.user_id = ? AND a.tipe_akun IN ('Pendapatan', 'Beban')
            GROUP BY a.id, a.nama_akun, a.tipe_akun
            ORDER BY a.kode_akun ASC
        ");
        $stmt->bind_param('ssi', $tanggal_mulai, $tanggal_akhir, $user_id);
        $stmt->execute();
        $accounts = [];
        $res_rows = stmt_fetch_all($stmt);
        foreach ($res_rows as $row) {
            $row['total'] = (float)$row['total'];
            $accounts[] = $row;
        }
        $stmt->close();
    
        $pendapatan = array_values(array_filter($accounts, fn($acc) => $acc['tipe_akun'] === 'Pendapatan'));
        $beban = array_values(array_filter($accounts, fn($acc) => $acc['tipe_akun'] === 'Beban'));
    
        $total_pendapatan = array_sum(array_column($pendapatan, 'total'));
        $total_beban = array_sum(array_column($beban, 'total'));
    
        return [
            'pendapatan' => $pendapatan,
            'beban' => $beban,
            'summary' => [
                'total_pendapatan' => $total_pendapatan,
                'total_beban' => $total_beban,
                'laba_bersih' => $total_pendapatan - $total_beban
            ]
        ];
    }

    /**
     * Mengambil data untuk Laporan Neraca pada tanggal tertentu.
     *
     * @param int $user_id
     * @param string $tanggal
     * @return array
     */
    public function getNeracaData(int $user_id, string $tanggal, bool $include_closing = false): array
    {
        $closing_filter_mutasi = !$include_closing ? "AND gl.keterangan NOT LIKE 'Jurnal Penutup Periode%'" : "";

        // Cari tanggal tutup buku terakhir yang relevan (sebelum atau sama dengan tanggal laporan)
        // untuk menentukan awal periode fiskal.
        $stmt_last_lock = $this->conn->prepare("SELECT MAX(tanggal) as last_lock FROM general_ledger WHERE user_id = ? AND keterangan LIKE 'Jurnal Penutup Periode%' AND tanggal < ?");
        $stmt_last_lock->bind_param('is', $user_id, $tanggal);
        $stmt_last_lock->execute();
        $last_lock_before_date = stmt_fetch_assoc($stmt_last_lock)['last_lock'];
        $stmt_last_lock->close();

        // Tentukan awal periode mutasi (dan perhitungan laba/rugi).
        // Jika ada tanggal tutup buku sebelumnya, periode dimulai sehari setelahnya. Jika tidak, dimulai dari awal tahun.
        $mutasi_calc_from_date = $last_lock_before_date
            ? date('Y-m-d', strtotime($last_lock_before_date . ' +1 day'))
            : date('Y-01-01', strtotime($tanggal));

        // Saldo awal periode adalah saldo pada H-1 dari awal periode mutasi.
        $saldo_awal_calc_until_date = date('Y-m-d', strtotime($mutasi_calc_from_date . ' -1 day'));

        $stmt = $this->conn->prepare("
            SELECT
                a.id, a.parent_id, a.nama_akun, a.tipe_akun, a.saldo_normal, a.is_kas,
                -- Hitung saldo awal efektif untuk periode pelaporan.
                -- Ini adalah semua entri GL hingga saldo_awal_calc_until_date.
                COALESCE((
                    SELECT SUM(
                        CASE
                            WHEN a.tipe_akun = 'Aset' THEN gl_ob.debit - gl_ob.kredit
                            ELSE gl_ob.kredit - gl_ob.debit -- Untuk Liabilitas & Ekuitas
                        END
                ) FROM general_ledger gl_ob WHERE gl_ob.account_id = a.id AND gl_ob.tanggal <= ?
                ), 0) as saldo_awal_periode,
                -- Hitung mutasi dalam periode pelaporan (dari mutasi_calc_from_date hingga $tanggal).
                COALESCE((SELECT SUM(
                    CASE
                        WHEN a.tipe_akun = 'Aset' THEN gl.debit - gl.kredit
                        ELSE gl.kredit - gl.debit -- Untuk Liabilitas & Ekuitas
                    END
                ) FROM general_ledger gl WHERE gl.account_id = a.id AND gl.tanggal BETWEEN ? AND ? {$closing_filter_mutasi}), 0) as mutasi_periode
            FROM accounts a
            WHERE a.user_id = ? AND a.tipe_akun IN ('Aset', 'Liabilitas', 'Ekuitas') -- Optional: AND (a.saldo_awal != 0 OR saldo_awal_periode != 0 OR mutasi_periode != 0)
            GROUP BY a.id, a.parent_id, a.nama_akun, a.tipe_akun, a.saldo_normal, a.is_kas
            ORDER BY a.kode_akun ASC
        ");
        // Bind parameters: saldo_awal_calc_until_date, mutasi_calc_from_date, $tanggal, user_id
        $stmt->bind_param('sssi', $saldo_awal_calc_until_date, $mutasi_calc_from_date, $tanggal, $user_id);
        $stmt->execute();
        $data = [];
        $res_neraca = stmt_fetch_all($stmt);
        foreach ($res_neraca as $row) {
            // Saldo akhir adalah saldo awal periode + mutasi selama periode
            $row['saldo_akhir'] = (float)$row['saldo_awal_periode'] + (float)$row['mutasi_periode'];
            $data[] = $row;
        }
        $stmt->close();
        
        return $data;
    }

    private function getNeracaCashBalance(int $user_id, string $tanggal, bool $include_closing): float
    {
        $accounts = $this->getNeracaData($user_id, $tanggal, $include_closing);
        $cashAccounts = array_filter(
            $accounts,
            fn($account) => $account['tipe_akun'] === 'Aset' && (int)$account['is_kas'] === 1
        );

        return array_sum(array_map(
            fn($account) => (float)$account['saldo_akhir'],
            $cashAccounts
        ));
    }

    /**
     * Mengambil data Neraca lengkap dengan Laba (Rugi) Periode Berjalan.
     * Fungsi ini menggabungkan getNeracaData dengan logika perhitungan laba berjalan.
     *
     * @param int $user_id
     * @param string $tanggal
     * @param bool $include_closing
     * @return array
     */
    public function getNeracaDataWithProfitLoss(int $user_id, string $tanggal, bool $include_closing = false): array
    {
        // 1. Get base neraca data
        $neraca_accounts = $this->getNeracaData($user_id, $tanggal, $include_closing);

        // 2. Calculate current profit/loss
        $period_lock_date = get_setting('period_lock_date', null, $this->conn);

        $stmt_last_lock = $this->conn->prepare("SELECT MAX(tanggal) as last_lock FROM general_ledger WHERE user_id = ? AND keterangan LIKE 'Jurnal Penutup Periode%' AND tanggal < ?");
        $stmt_last_lock->bind_param('is', $user_id, $tanggal);
        $stmt_last_lock->execute();
        $last_lock_before_date = stmt_fetch_assoc($stmt_last_lock)['last_lock'];
        $stmt_last_lock->close();

        $fiscal_year_start = $last_lock_before_date ? date('Y-m-d', strtotime($last_lock_before_date . ' + 1 day')) : date('Y-01-01', strtotime($tanggal));
        $is_on_lock_date_with_closing = ($period_lock_date && $tanggal == $period_lock_date && $include_closing);

        if (!$is_on_lock_date_with_closing) {
            $laba_rugi_data = $this->getLabaRugiData($user_id, $fiscal_year_start, $tanggal, false);
            $laba_rugi_berjalan = $laba_rugi_data['summary']['laba_bersih'];
            if (abs($laba_rugi_berjalan) > 0.001) {
                $neraca_accounts[] = ['id' => 'laba_rugi_virtual', 'parent_id' => null, 'nama_akun' => 'Laba (Rugi) Periode Berjalan', 'tipe_akun' => 'Ekuitas', 'saldo_akhir' => $laba_rugi_berjalan];
            }
        }
        return $neraca_accounts;
    }

    /**
     * Mengambil data untuk Laporan Arus Kas pada periode tertentu.
     *
     * @param int $user_id
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getArusKasData(int $user_id, string $start_date, string $end_date, bool $include_closing = false): array
    {
        $closing_filter = !$include_closing ? "AND gl.keterangan NOT LIKE 'Jurnal Penutup Periode%'" : "";

        // 1. Hitung Laba Bersih pada periode tersebut sebagai titik awal Arus Kas Operasi (Metode Tidak Langsung)
        // Laba bersih untuk arus kas harus selalu memperhitungkan kondisi sebelum jurnal penutup agar logis.
        $laba_rugi_data = $this->getLabaRugiData($user_id, $start_date, $end_date, $include_closing);
        $laba_bersih = (float)$laba_rugi_data['summary']['laba_bersih'];

        // 2. Ambil perubahan pada akun-akun non-kas lainnya
        $stmt = $this->conn->prepare("
            SELECT 
                a.cash_flow_category,
                a.nama_akun,
                -- Perubahan kredit-debit bernilai positif untuk kenaikan liabilitas/ekuitas
                -- dan penurunan aset non-kas, sesuai dampaknya terhadap kas.
                SUM(gl.kredit - gl.debit) as net_flow
            FROM general_ledger gl
            JOIN accounts a ON gl.account_id = a.id
            WHERE gl.user_id = ? AND gl.tanggal BETWEEN ? AND ? AND a.is_kas = 0 AND a.tipe_akun NOT IN ('Pendapatan', 'Beban') {$closing_filter}
            GROUP BY a.cash_flow_category, a.nama_akun
            HAVING net_flow != 0
            ORDER BY a.cash_flow_category, a.nama_akun
        ");
        $stmt->bind_param('iss', $user_id, $start_date, $end_date);
        $stmt->execute();
        $transactions = stmt_fetch_all($stmt);
        $stmt->close();

        // Use the same balance calculation as the balance sheet for opening and closing cash.
        $tanggal_sebelum_mulai = date('Y-m-d', strtotime($start_date . ' -1 day'));
        $saldo_kas_awal = $this->getNeracaCashBalance($user_id, $tanggal_sebelum_mulai, $include_closing);
        $saldo_kas_akhir = $this->getNeracaCashBalance($user_id, $end_date, $include_closing);

        return [
            'laba_bersih' => $laba_bersih,
            'transactions' => $transactions,
            'saldo_kas_awal' => $saldo_kas_awal,
            'saldo_kas_akhir' => $saldo_kas_akhir
        ];
    }

    /**
     * Mengambil data untuk Laporan Perubahan Laba Ditahan.
     *
     * @param int $user_id
     * @param string $start_date
     * @param string $end_date
     * @return array
     * @throws Exception
     */
    public function getLabaDitahanData(int $user_id, string $start_date, string $end_date): array
    {
        $retained_earnings_acc_id = (int)get_setting('retained_earnings_account_id', 0, $this->conn);
        if ($retained_earnings_acc_id === 0) {
            throw new Exception("Akun Laba Ditahan belum diatur di Pengaturan > Akuntansi.");
        }

        // Get account info
        $stmt_acc = $this->conn->prepare("SELECT nama_akun FROM accounts WHERE id = ? AND user_id = ?");
        $stmt_acc->bind_param('ii', $retained_earnings_acc_id, $user_id);
        $stmt_acc->execute();
        $account_info = stmt_fetch_assoc($stmt_acc);
        $stmt_acc->close();
        if (!$account_info) throw new Exception("Akun Laba Ditahan yang diatur tidak ditemukan.");

        $date_before_start = date('Y-m-d', strtotime($start_date . ' -1 day'));
        $saldo_awal = get_account_balance_on_date($this->conn, $user_id, $retained_earnings_acc_id, $date_before_start);

        $stmt_transaksi = $this->conn->prepare("SELECT tanggal, keterangan, debit, kredit FROM general_ledger WHERE user_id = ? AND account_id = ? AND tanggal BETWEEN ? AND ? ORDER BY tanggal ASC, id ASC");
        $stmt_transaksi->bind_param('iiss', $user_id, $retained_earnings_acc_id, $start_date, $end_date);
        $stmt_transaksi->execute();
        $transactions = stmt_fetch_all($stmt_transaksi);
        $stmt_transaksi->close();

        return compact('account_info', 'saldo_awal', 'transactions');
    }

    /**
     * Mengambil data untuk Laporan Pertumbuhan Laba.
     *
     * @param int $user_id
     * @param int $tahun
     * @param string $view_mode
     * @param bool $compare
     * @return array
     */
    public function getPertumbuhanLabaData(int $user_id, int $tahun, string $view_mode, bool $compare): array
    {
        $tahun_lalu = $tahun - 1;
        $is_cumulative = $view_mode === 'cumulative';

        if ($view_mode === 'quarterly') {
            $period_field = 'QUARTER(gl.tanggal)'; $period_alias = 'triwulan'; $period_count = 4;
        } elseif ($view_mode === 'yearly') {
            $period_field = 'YEAR(gl.tanggal)'; $period_alias = 'tahun'; $period_count = 5;
        } else { // monthly or cumulative
            $period_field = 'MONTH(gl.tanggal)'; $period_alias = 'bulan'; $period_count = 12;
        }

        $period_table_parts = [];
        for ($i = 0; $i < $period_count; $i++) {
            $p_val = ($view_mode === 'yearly') ? ($tahun - ($period_count - 1) + $i) : ($i + 1);
            $period_table_parts[] = "SELECT $p_val as period";
        }
        $period_table = '(' . implode(' UNION ', $period_table_parts) . ') as p';

        $years_to_query = [$tahun];
        if ($compare) $years_to_query[] = $tahun_lalu;
        $year_placeholders = implode(',', array_fill(0, count($years_to_query), '?'));

        $sql = "
            SELECT p.period as $period_alias,
                COALESCE(SUM(CASE WHEN YEAR(gl.tanggal) = ? AND acc.tipe_akun = 'Pendapatan' THEN gl.kredit - gl.debit ELSE 0 END), 0) as total_pendapatan,
                COALESCE(SUM(CASE WHEN YEAR(gl.tanggal) = ? AND acc.tipe_akun = 'Beban' THEN gl.debit - gl.kredit ELSE 0 END), 0) as total_beban,
                COALESCE(SUM(CASE WHEN YEAR(gl.tanggal) = ? AND acc.tipe_akun = 'Pendapatan' THEN gl.kredit - gl.debit ELSE 0 END), 0) as total_pendapatan_lalu,
                COALESCE(SUM(CASE WHEN YEAR(gl.tanggal) = ? AND acc.tipe_akun = 'Beban' THEN gl.debit - gl.kredit ELSE 0 END), 0) as total_beban_lalu
            FROM $period_table
            LEFT JOIN general_ledger gl ON p.period = $period_field AND gl.user_id = ? AND YEAR(gl.tanggal) IN ($year_placeholders) AND gl.keterangan NOT LIKE 'Jurnal Penutup Periode%'
            LEFT JOIN accounts acc ON gl.account_id = acc.id AND acc.tipe_akun IN ('Pendapatan', 'Beban')
            GROUP BY p.period ORDER BY p.period ASC
        ";

        $stmt = $this->conn->prepare($sql);
        $bind_types = str_repeat('i', 4 + 1 + count($years_to_query));
        $bind_params = array_merge([$tahun, $tahun, $tahun_lalu, $tahun_lalu, $user_id], $years_to_query);
        $stmt->bind_param($bind_types, ...$bind_params);
        $stmt->execute();
        $result = stmt_fetch_all($stmt);
        $stmt->close();

        $report_data = [];
        $cumulative_pendapatan = 0; $cumulative_beban = 0;
        $cumulative_pendapatan_lalu = 0; $cumulative_beban_lalu = 0;

        foreach ($result as $row) {
            if ($is_cumulative) {
                $cumulative_pendapatan += (float)$row['total_pendapatan'];
                $cumulative_beban += (float)$row['total_beban'];
                $cumulative_pendapatan_lalu += (float)$row['total_pendapatan_lalu'];
                $cumulative_beban_lalu += (float)$row['total_beban_lalu'];

                $row['total_pendapatan'] = $cumulative_pendapatan;
                $row['total_beban'] = $cumulative_beban;
                $row['total_pendapatan_lalu'] = $cumulative_pendapatan_lalu;
                $row['total_beban_lalu'] = $cumulative_beban_lalu;
            }

            $row['laba_bersih'] = (float)$row['total_pendapatan'] - (float)$row['total_beban'];
            $row['laba_bersih_lalu'] = (float)$row['total_pendapatan_lalu'] - (float)$row['total_beban_lalu'];

            $report_data[] = $row;
        }
        return $report_data;
    }

    /**
     * Mengambil data ringkasan keuangan (Aset, Liabilitas, Ekuitas, Pendapatan, Laba) untuk tanggal tertentu.
     * Ini adalah pengganti dari AnalisisRasioDataTrait.
     *
     * @param int $user_id
     * @param string $date
     * @return array
     */
    public function getFinancialSummaryData(int $user_id, string $date): array
    {
        // 1. Ambil data Neraca
        $neraca_data = $this->getNeracaData($user_id, $date);

        // 2. Ambil data Laba Rugi (YTD - Year to Date)
        $start_of_year = date('Y-01-01', strtotime($date));
        $laba_rugi_data = $this->getLabaRugiData($user_id, $start_of_year, $date);

        // 3. Hitung total dari data Neraca
        $total_aset = 0;
        $total_liabilitas = 0;
        $total_ekuitas = 0;
        foreach ($neraca_data as $item) {
            if ($item['tipe_akun'] === 'Aset') $total_aset += (float)$item['saldo_akhir'];
            if ($item['tipe_akun'] === 'Liabilitas') $total_liabilitas += (float)$item['saldo_akhir'];
            if ($item['tipe_akun'] === 'Ekuitas') $total_ekuitas += (float)$item['saldo_akhir'];
        }

        return [
            'total_aset' => $total_aset,
            'total_liabilitas' => $total_liabilitas,
            'total_ekuitas' => $total_ekuitas,
            'total_pendapatan' => (float)$laba_rugi_data['summary']['total_pendapatan'],
            'laba_bersih' => (float)$laba_rugi_data['summary']['laba_bersih'],
        ];
    }

    /**
     * Mengambil data untuk Laporan Anggaran vs Realisasi.
     *
     * @param int $user_id
     * @param int $tahun
     * @param int $bulan
     * @param bool $compare
     * @return array
     */
    public function getAnggaranData(int $user_id, int $tahun, int $bulan, bool $compare): array
    {
        $tahun_lalu = $tahun - 1;
        $stmt = $this->conn->prepare("
            SELECT 
                a.id as account_id,
                a.nama_akun,
                COALESCE(ang_current.jumlah_anggaran / 12, 0) as anggaran_bulanan,
                COALESCE(realisasi_current.total_beban, 0) as realisasi_belanja,
                COALESCE(realisasi_prev.total_beban, 0) as realisasi_belanja_lalu
            FROM accounts a
            LEFT JOIN (
                SELECT account_id, jumlah_anggaran 
                FROM anggaran 
                WHERE user_id = ? AND periode_tahun = ?
            ) ang_current ON a.id = ang_current.account_id
            LEFT JOIN (
                SELECT account_id, SUM(debit - kredit) as total_beban
                FROM general_ledger
                WHERE user_id = ? AND YEAR(tanggal) = ? AND MONTH(tanggal) = ?
                GROUP BY account_id
            ) realisasi_current ON a.id = realisasi_current.account_id
            LEFT JOIN (
                SELECT account_id, SUM(debit - kredit) as total_beban
                FROM general_ledger
                WHERE user_id = ? AND YEAR(tanggal) = ? AND MONTH(tanggal) = ?
                GROUP BY account_id
            ) realisasi_prev ON a.id = realisasi_prev.account_id
            WHERE a.user_id = ? AND a.tipe_akun = 'Beban'
            ORDER BY a.kode_akun
        ");
        $stmt->bind_param('iiiiiiiii', $user_id, $tahun, $user_id, $tahun, $bulan, $user_id, $tahun_lalu, $bulan, $user_id);
        $stmt->execute();
        $data = stmt_fetch_all($stmt);
        $stmt->close();

        $total_anggaran = 0;
        $total_realisasi = 0;
        $total_realisasi_lalu = 0;
        foreach ($data as &$row) {
            $row['sisa_anggaran'] = (float)$row['anggaran_bulanan'] - (float)$row['realisasi_belanja'];
            $row['persentase'] = ((float)$row['anggaran_bulanan'] > 0) ? (((float)$row['realisasi_belanja'] / (float)$row['anggaran_bulanan']) * 100) : 0;
            $total_anggaran += (float)$row['anggaran_bulanan'];
            $total_realisasi += (float)$row['realisasi_belanja'];
            $total_realisasi_lalu += (float)$row['realisasi_belanja_lalu'];
        }

        return [
            'data' => $data,
            'summary' => [
                'total_anggaran' => $total_anggaran,
                'total_realisasi' => $total_realisasi,
                'total_sisa' => $total_anggaran - $total_realisasi,
                'total_realisasi_lalu' => $total_realisasi_lalu,
                'compare_mode' => $compare
            ]
        ];
    }

    /**
     * Mengambil data untuk Laporan Buku Besar.
     *
     * @param int $user_id
     * @param int $account_id
     * @param string $start_date
     * @param string $end_date
     * @return array
     * @throws Exception
     */
    public function getBukuBesarData(int $user_id, int $account_id, string $start_date, string $end_date): array
    {
        if ($account_id === 0) {
            throw new Exception("Silakan pilih akun terlebih dahulu.");
        }

        $stmt_acc = $this->conn->prepare("SELECT kode_akun, nama_akun, saldo_normal FROM accounts WHERE id = ? AND user_id = ?");
        $stmt_acc->bind_param('ii', $account_id, $user_id);
        $stmt_acc->execute();
        $account_info = stmt_fetch_assoc($stmt_acc);
        if (!$account_info) throw new Exception("Akun tidak ditemukan.");
        $stmt_acc->close();

        $date_before_start = date('Y-m-d', strtotime($start_date . ' -1 day'));
        $saldo_awal = get_account_balance_on_date($this->conn, $user_id, $account_id, $date_before_start);

        $query = "
            SELECT tanggal, keterangan, CONCAT(UPPER(ref_type), '-', ref_id) as ref, debit, kredit, created_at 
            FROM general_ledger 
            WHERE user_id = ? AND account_id = ? AND tanggal BETWEEN ? AND ?
            ORDER BY tanggal ASC, created_at ASC
        ";
        $stmt_transaksi = $this->conn->prepare($query);
        $stmt_transaksi->bind_param('iiss', $user_id, $account_id, $start_date, $end_date);
        $stmt_transaksi->execute();
        $transactions = stmt_fetch_all($stmt_transaksi);
        $stmt_transaksi->close();

        return compact('account_info', 'saldo_awal', 'transactions');
    }

    /**
     * Mengambil data untuk Laporan Daftar Jurnal.
     *
     * @param int $user_id
     * @param string $search
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getDaftarJurnalData(int $user_id, string $search, string $start_date, string $end_date): array
    {
        $where_clauses = ['je.user_id = ?'];
        $params = ['i', $user_id];

        if (!empty($search)) { $where_clauses[] = 'je.keterangan LIKE ?'; $params[0] .= 's'; $params[] = '%' . $search . '%'; }
        if (!empty($start_date)) { $where_clauses[] = 'je.tanggal >= ?'; $params[0] .= 's'; $params[] = $start_date; }
        if (!empty($end_date)) { $where_clauses[] = 'je.tanggal <= ?'; $params[0] .= 's'; $params[] = $end_date; }

        $query = "
            SELECT CONCAT(UPPER(je.ref_type), '-', je.ref_id) as ref, je.tanggal, je.keterangan, acc.nama_akun, je.debit, je.kredit
            FROM general_ledger je
            JOIN accounts acc ON je.account_id = acc.id
            WHERE " . implode(' AND ', $where_clauses) . "
            ORDER BY je.tanggal DESC, je.ref_id DESC, je.debit DESC
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($params[0], ...array_slice($params, 1));
        $stmt->execute();
        return stmt_fetch_all($stmt);
    }
    /**
     * Mengambil data pertumbuhan laba harian dari penjualan.
     *
     * @param int $user_id
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function getDailySalesProfitGrowth(int $user_id, string $start_date, string $end_date): array
    {
        $query = "
            SELECT 
                DATE(p.tanggal_penjualan) as tanggal,
                SUM(pd.subtotal) as total_penjualan,
                SUM(CASE 
                    WHEN pd.item_type = 'normal' THEN pd.quantity * i.harga_beli 
                    WHEN pd.item_type = 'consignment' THEN pd.quantity * ci.harga_beli 
                    ELSE 0 
                END) as total_hpp
            FROM penjualan p
            JOIN penjualan_details pd ON p.id = pd.penjualan_id
            LEFT JOIN items i ON pd.item_id = i.id AND pd.item_type = 'normal'
            LEFT JOIN consignment_items ci ON pd.item_id = ci.id AND pd.item_type = 'consignment'
            WHERE p.user_id = ? AND p.status = 'completed' AND DATE(p.tanggal_penjualan) BETWEEN ? AND ?
            GROUP BY DATE(p.tanggal_penjualan)
            ORDER BY DATE(p.tanggal_penjualan) ASC
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param('iss', $user_id, $start_date, $end_date);
        $stmt->execute();
        $results = stmt_fetch_all($stmt);
        $stmt->close();

        $report_data = [];
        $profit_sebelumnya = 0;

        foreach ($results as $row) {
            $sales = (float)$row['total_penjualan'];
            $hpp = (float)$row['total_hpp'];
            $profit = $sales - $hpp;

            // Hitung pertumbuhan
            $pertumbuhan = 0;
            if ($profit_sebelumnya != 0) {
                $pertumbuhan = (($profit - $profit_sebelumnya) / abs($profit_sebelumnya)) * 100;
            } elseif ($profit != 0) {
                $pertumbuhan = 100.0;
            }

            $row['total_penjualan'] = $sales;
            $row['total_hpp'] = $hpp;
            $row['profit'] = $profit;
            $row['pertumbuhan'] = $pertumbuhan;
            $row['margin_pct'] = ($sales > 0) ? ($profit / $sales * 100) : 0;

            $report_data[] = $row;
            $profit_sebelumnya = $profit;
        }

        return $report_data;
    }

    /**
     * Mengambil konfigurasi persentase Pembagian SHU dari tabel settings (atau default).
     *
     * @return array
     */
    public function getShuConfig(): array
    {
        $default = [
            'anggota_percent' => 40.0,
            'pengurus_percent' => 20.0,
            'cadangan_percent' => 40.0,
            'pengurus_roles' => [
                ['jabatan' => 'Ketua', 'nama' => 'Sangga', 'kategori' => 'Pengurus', 'persen' => 3.0],
                ['jabatan' => 'Bendahara 2 / Penjab Toko', 'nama' => 'B. Pipin', 'kategori' => 'Pengurus', 'persen' => 3.25],
                ['jabatan' => 'Wakil Ketua / Pembantu Penjab Toko 1', 'nama' => 'Agus Salim', 'kategori' => 'Pengurus', 'persen' => 2.75],
                ['jabatan' => 'Bendahara 2 / Pembantu Penjab Toko 2', 'nama' => 'B. Lita', 'kategori' => 'Pengurus', 'persen' => 2.75],
                ['jabatan' => 'Sekretaris', 'nama' => 'Holyda', 'kategori' => 'Pengurus', 'persen' => 2.0],
                ['jabatan' => 'Pengawas Toko / Koordinator Pengawas', 'nama' => 'B. Rustika', 'kategori' => 'Pengawas', 'persen' => 2.25],
                ['jabatan' => 'Pengawas', 'nama' => 'B. Ina', 'kategori' => 'Pengawas', 'persen' => 2.0],
                ['jabatan' => 'Pengawas', 'nama' => 'B. Rina', 'kategori' => 'Pengawas', 'persen' => 2.0],
            ],
        ];

        $raw = get_setting('shu_config', null, $this->conn);
        if (!$raw) {
            return $default;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $default;
        }

        return [
            'anggota_percent' => isset($decoded['anggota_percent']) ? (float)$decoded['anggota_percent'] : $default['anggota_percent'],
            'pengurus_percent' => isset($decoded['pengurus_percent']) ? (float)$decoded['pengurus_percent'] : $default['pengurus_percent'],
            'cadangan_percent' => isset($decoded['cadangan_percent']) ? (float)$decoded['cadangan_percent'] : $default['cadangan_percent'],
            'pengurus_roles' => (isset($decoded['pengurus_roles']) && is_array($decoded['pengurus_roles']))
                ? $decoded['pengurus_roles']
                : $default['pengurus_roles'],
        ];
    }

    /**
     * Mengambil data lengkap Pembagian SHU (Anggota, Pengurus & Pengawas, Cadangan) untuk tahun tertentu.
     *
     * @param int $user_id
     * @param int $tahun
     * @param array|null $config
     * @return array
     */
    public function getPembagianShuData(int $user_id, int $tahun, ?array $config = null): array
    {
        $cfg = $config ?? $this->getShuConfig();
        $anggota_pct = (float)$cfg['anggota_percent'];
        $pengurus_pct = (float)$cfg['pengurus_percent'];
        $cadangan_pct = (float)$cfg['cadangan_percent'];

        $lr = $this->getLabaRugiData($user_id, "{$tahun}-01-01", "{$tahun}-12-31");
        $laba_bersih = (float)($lr['summary']['laba_bersih'] ?? 0);
        $laba_pos = max(0.0, $laba_bersih);

        $anggota_pool = round($laba_pos * ($anggota_pct / 100.0), 2);
        $pengurus_pool = round($laba_pos * ($pengurus_pct / 100.0), 2);
        $cadangan_pool = round($laba_pos * ($cadangan_pct / 100.0), 2);

        // Rincian Pengurus & Pengawas
        $pengurus_list = [];
        $pengurus_configured_pct = 0.0;
        $pengurus_configured_total = 0.0;
        foreach ($cfg['pengurus_roles'] as $role) {
            $pct = (float)($role['persen'] ?? 0);
            $nominal = round($laba_pos * ($pct / 100.0), 2);
            $pengurus_configured_pct += $pct;
            $pengurus_configured_total += $nominal;
            $pengurus_list[] = [
                'jabatan' => $role['jabatan'] ?? '',
                'nama' => $role['nama'] ?? '',
                'kategori' => $role['kategori'] ?? 'Pengurus',
                'persen' => $pct,
                'nominal' => $nominal,
            ];
        }

        // Total belanja seluruh anggota pada tahun terpilih
        $stmt_tot = $this->conn->prepare("
            SELECT COALESCE(SUM(p.total), 0) AS total_belanja_tahun
            FROM penjualan p
            JOIN anggota a ON a.id = p.customer_id
            WHERE p.status = 'completed'
              AND YEAR(p.tanggal_penjualan) = ?
        ");
        $stmt_tot->bind_param('i', $tahun);
        $stmt_tot->execute();
        $tot_row = stmt_fetch_assoc($stmt_tot);
        $stmt_tot->close();
        $total_belanja_tahun = (float)($tot_row['total_belanja_tahun'] ?? 0);

        $stmt = $this->conn->prepare("
            SELECT 
                a.id, a.nama_lengkap, a.nomor_anggota,
                COUNT(p.id) AS total_transaksi,
                SUM(p.total) AS total_belanja
            FROM anggota a
            JOIN penjualan p ON a.id = p.customer_id
            WHERE p.status = 'completed'
              AND YEAR(p.tanggal_penjualan) = ?
            GROUP BY a.id, a.nama_lengkap, a.nomor_anggota
            ORDER BY total_belanja DESC, total_transaksi DESC
        ");
        $stmt->bind_param('i', $tahun);
        $stmt->execute();
        $members = stmt_fetch_all($stmt);
        $stmt->close();

        foreach ($members as &$m) {
            $belanja = (float)$m['total_belanja'];
            $porsi = ($total_belanja_tahun > 0) ? ($belanja / $total_belanja_tahun) : 0.0;
            $m['porsi_persen'] = round($porsi * 100, 2);
            $m['shu'] = round($porsi * $anggota_pool, 2);
        }
        unset($m);

        $posted_journal = $this->getPostedShuJournal($user_id, $tahun);

        return [
            'config' => $cfg,
            'members' => $members,
            'pengurus_list' => $pengurus_list,
            'summary' => [
                'tahun' => $tahun,
                'laba_bersih' => $laba_bersih,
                'anggota_percent' => $anggota_pct,
                'anggota_pool' => $anggota_pool,
                'pengurus_percent' => $pengurus_pct,
                'pengurus_pool' => $pengurus_pool,
                'pengurus_configured_percent' => round($pengurus_configured_pct, 2),
                'pengurus_configured_total' => round($pengurus_configured_total, 2),
                'pengurus_sisa_pool' => round($pengurus_pool - $pengurus_configured_total, 2),
                'cadangan_percent' => $cadangan_pct,
                'cadangan_pool' => $cadangan_pool,
                'total_belanja_tahun' => $total_belanja_tahun,
                'posted_journal' => $posted_journal,
            ],
        ];
    }

    /**
     * Mengecek apakah pembagian SHU untuk tahun tertentu sudah diposting ke jurnal.
     *
     * @param int $user_id
     * @param int $tahun
     * @return array|null
     */
    public function getPostedShuJournal(int $user_id, int $tahun): ?array
    {
        $pattern1 = "%Pembagian SHU Tahun {$tahun}%";
        $pattern2 = "%Pembagian SHU Belanja Anggota Tahun {$tahun}%";
        $pattern3 = "%[SHU-{$tahun}]%";
        $stmt = $this->conn->prepare("
            SELECT nomor_referensi, tanggal, SUM(debit) AS nominal
            FROM general_ledger
            WHERE user_id = ?
              AND ref_type = 'jurnal'
              AND (keterangan LIKE ? OR keterangan LIKE ? OR keterangan LIKE ?)
            GROUP BY nomor_referensi, tanggal
            ORDER BY tanggal DESC, MAX(id) DESC
            LIMIT 1
        ");
        $stmt->bind_param('isss', $user_id, $pattern1, $pattern2, $pattern3);
        $stmt->execute();
        $row = stmt_fetch_assoc($stmt);
        $stmt->close();

        if (!$row) {
            return null;
        }

        return [
            'nomor_referensi' => $row['nomor_referensi'],
            'tanggal' => $row['tanggal'],
            'nominal' => (float)$row['nominal'],
        ];
    }
}