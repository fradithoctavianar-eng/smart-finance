<?php

namespace App\Services;

use Carbon\Carbon;
use Throwable;

class FinancialReportAndForecastService
{
    private const MONTH_NAMES_ID = [
        '01' => 'Januari',
        '02' => 'Februari',
        '03' => 'Maret',
        '04' => 'April',
        '05' => 'Mei',
        '06' => 'Juni',
        '07' => 'Juli',
        '08' => 'Agustus',
        '09' => 'September',
        '10' => 'Oktober',
        '11' => 'November',
        '12' => 'Desember',
    ];

    public function autoDetectMapping(array $headers): array
    {
        $mapping = [
            'date' => '',
            'description' => '',
            'category' => '',
            'type' => '',
            'amount' => '',
            'channel' => '',
        ];

        $usable = array_values(array_filter($headers, fn($h) => $h !== '_sheet_name'));

        foreach ($usable as $h) {
            $lower = strtolower(trim($h));
            if ($mapping['date'] === '' && in_array($lower, ['tanggal', 'date', 'tgl', 'waktu'], true)) {
                $mapping['date'] = $h;
            } elseif ($mapping['type'] === '' && in_array($lower, ['tipe transaksi', 'tipe', 'type', 'jenis', 'jenis transaksi', 'arus'], true)) {
                $mapping['type'] = $h;
            } elseif ($mapping['amount'] === '' && in_array($lower, ['nominal', 'jumlah', 'amount', 'total', 'nilai'], true)) {
                $mapping['amount'] = $h;
            } elseif ($mapping['category'] === '' && in_array($lower, ['kategori', 'category', 'sub kategori'], true)) {
                $mapping['category'] = $h;
            } elseif ($mapping['channel'] === '' && in_array($lower, ['metode bayar', 'kanal', 'channel', 'metode', 'pembayaran', 'akun', 'dompet'], true)) {
                $mapping['channel'] = $h;
            } elseif ($mapping['description'] === '' && in_array($lower, ['keterangan', 'deskripsi', 'description', 'uraian', 'catatan'], true)) {
                $mapping['description'] = $h;
            }
        }

        foreach ($usable as $h) {
            $lower = strtolower(trim($h));
            if ($mapping['date'] === '' && preg_match('/(tanggal|tgl|date|waktu)/', $lower)) {
                $mapping['date'] = $h;
            } elseif ($mapping['type'] === '' && preg_match('/(tipe|type|jenis|arus|status|debet|kredit)/', $lower)) {
                $mapping['type'] = $h;
            } elseif ($mapping['amount'] === '' && !str_contains($lower, 'saldo') && preg_match('/(nominal|jumlah|amount|total|harga|nilai|rp|idr)/', $lower)) {
                $mapping['amount'] = $h;
            } elseif ($mapping['category'] === '' && preg_match('/(kategori|category|pos|grup|kelompok)/', $lower)) {
                $mapping['category'] = $h;
            } elseif ($mapping['channel'] === '' && preg_match('/(kanal|channel|metode|pembayaran|wallet|dompet|akun|rekening|bank)/', $lower)) {
                $mapping['channel'] = $h;
            } elseif ($mapping['description'] === '' && preg_match('/(keterangan|deskripsi|desc|uraian|catatan|note|item|transaksi|nama)/', $lower)) {
                $mapping['description'] = $h;
            }
        }

        if ($mapping['date'] === '' && isset($usable[0])) {
            $mapping['date'] = $usable[0];
        }
        if ($mapping['description'] === '' && isset($usable[1])) {
            $mapping['description'] = $usable[1];
        }
        if ($mapping['amount'] === '' && count($usable) > 0) {
            $hasSplit = false;
            foreach ($usable as $h) {
                if (preg_match('/^(nominal masuk|uang masuk|pemasukan|nominal keluar|uang keluar|pengeluaran|debit|debet|kredit|credit)$/i', trim($h))) {
                    $hasSplit = true;
                    break;
                }
            }
            if (!$hasSplit) {
                $nonSaldo = array_values(array_filter($usable, fn($h) => !str_contains(strtolower($h), 'saldo')));
                if (count($nonSaldo) > 0) {
                    $mapping['amount'] = $nonSaldo[count($nonSaldo) - 1];
                }
            }
        }

        return $mapping;
    }

    public function processDataset(array $rawRows, array $mapping, bool $removeOutliers = false): array
    {
        $cleaned = [];
        $removedEmpty = 0;
        $detectedOpeningBalance = null;
        $openingRows = [];

        foreach ($rawRows as $idx => $row) {
            $rawDate = trim((string) ($row[$mapping['date'] ?? ''] ?? ''));
            $description = trim((string) ($row[$mapping['description'] ?? ''] ?? ''));

            if ($rawDate === '' || preg_match('/^(total|jumlah|saldo akhir|grand total|sisa saldo|target|wallet|metode)/i', $rawDate)) {
                $removedEmpty++;
                continue;
            }
            if (preg_match('/^(total|jumlah|saldo akhir|grand total|sisa saldo)/i', $description)) {
                $removedEmpty++;
                continue;
            }

            // 'debit_meaning' = 'income' bila Debit berarti uang masuk (buku kas internal);
            // default 'expense' = konvensi mutasi bank (Debit keluar, Kredit masuk).
            $debitIsIncome = (($mapping['debit_meaning'] ?? 'expense') === 'income');
            $masukCandidates = ['nominal masuk', 'uang masuk', 'pemasukan', 'masuk'];
            $keluarCandidates = ['nominal keluar', 'uang keluar', 'pengeluaran', 'keluar'];
            if ($debitIsIncome) {
                array_push($masukCandidates, 'debit', 'debet');
                array_push($keluarCandidates, 'credit', 'kredit');
            } else {
                array_push($masukCandidates, 'credit', 'kredit');
                array_push($keluarCandidates, 'debit', 'debet');
            }
            $splitMasukKey = $this->findRowKeyCaseInsensitive($row, $masukCandidates);
            $splitKeluarKey = $this->findRowKeyCaseInsensitive($row, $keluarCandidates);

            $saldoKey = $this->findRowKeyCaseInsensitive($row, ['saldo', 'saldo kumulatif', 'sisa saldo', 'balance']);
            $hasSaldoCol = $saldoKey !== null && trim((string) ($row[$saldoKey] ?? '')) !== '';
            $parsedSaldo = $hasSaldoCol ? $this->parseAmount($row[$saldoKey]) : null;

            $mappedAmountCol = $mapping['amount'] ?? '';
            $mappedAmountLower = strtolower(trim($mappedAmountCol));
            $rawType = strtolower(trim((string) ($row[$mapping['type'] ?? ''] ?? '')));

            $amount = 0.0;
            $type = 'expense';

            if ($splitMasukKey !== null && $splitKeluarKey !== null && in_array($mappedAmountLower, ['', 'nominal', 'jumlah', 'amount', 'saldo'], true)) {
                $valMasuk = abs($this->parseAmount($row[$splitMasukKey] ?? 0));
                $valKeluar = abs($this->parseAmount($row[$splitKeluarKey] ?? 0));

                if ($valMasuk > 0 && $valKeluar == 0.0) {
                    $amount = $valMasuk;
                    $type = 'income';
                } elseif ($valKeluar > 0 && $valMasuk == 0.0) {
                    $amount = $valKeluar;
                    $type = 'expense';
                } elseif ($valMasuk > 0 || $valKeluar > 0) {
                    if ($valMasuk >= $valKeluar) {
                        $amount = $valMasuk;
                        $type = 'income';
                    } else {
                        $amount = $valKeluar;
                        $type = 'expense';
                    }
                } else {
                    $rawAmount = $row[$mappedAmountCol] ?? '';
                    $parsedAmt = $this->parseAmount($rawAmount);
                    $amount = abs($parsedAmt);
                    $type = $this->normalizeType($rawType, $parsedAmt);
                }
            } else {
                $rawAmount = $row[$mappedAmountCol] ?? '';
                $parsedAmt = $this->parseAmount($rawAmount);
                $amount = abs($parsedAmt);

                if (str_contains($mappedAmountLower, 'masuk') || str_contains($mappedAmountLower, 'income')) {
                    $type = 'income';
                } elseif (str_contains($mappedAmountLower, 'keluar') || str_contains($mappedAmountLower, 'expense')) {
                    $type = 'expense';
                } else {
                    $type = $this->normalizeType($rawType, $parsedAmt);
                }
            }

            // Baris "Saldo Awal" eksplisit = saldo awal resmi bulan tersebut (dicatat per bulan).
            if ($parsedSaldo !== null && $amount === 0.0 && preg_match('/saldo\s*awal/i', $description)) {
                $openingDate = $this->parseDate($rawDate, trim((string) ($row['_sheet_name'] ?? '')));
                $openingRows[] = ['month' => substr($openingDate, 0, 7), 'date' => $openingDate, 'value' => $parsedSaldo];
            }

            if ($detectedOpeningBalance === null && $parsedSaldo !== null && $amount === 0.0 && preg_match('/saldo\s*awal/i', $description)) {
                $detectedOpeningBalance = $parsedSaldo;
            }

            if ($amount === 0.0) {
                $removedEmpty++;
                continue;
            }

            if ($detectedOpeningBalance === null && $parsedSaldo !== null) {
                $detectedOpeningBalance = $type === 'income'
                    ? ($parsedSaldo - $amount)
                    : ($parsedSaldo + $amount);
            }

            $sheetName = trim((string) ($row['_sheet_name'] ?? ''));
            $parsedDate = $this->parseDate($rawDate, $sheetName);

            if ($description === '') {
                $description = 'Transaksi #' . ($idx + 1);
            }

            $category = trim((string) ($row[$mapping['category'] ?? ''] ?? ''));
            if ($category === '') {
                $category = $type === 'income' ? 'Pemasukan Umum' : 'Pengeluaran Umum';
            }

            $channel = trim((string) ($row[$mapping['channel'] ?? ''] ?? ''));
            if ($channel === '') {
                $channel = 'Utama';
            }

            $monthKey = substr($parsedDate, 0, 7);
            $monthLabel = $this->formatMonthLabel($monthKey);

            $cleaned[] = [
                'date' => $parsedDate,
                'month_key' => $monthKey,
                'month_label' => $monthLabel,
                'sheet_name' => $sheetName,
                'description' => $description,
                'category' => $category,
                'type' => $type,
                'amount' => round($amount, 2),
                'channel' => $channel,
            ];
        }

        // Perbaiki tanggal yang tertukar hari/bulan (mis. 3 Nov tersimpan sebagai 11 Maret karena format dd/mm vs mm/dd).
        $swappedFixed = 0;
        if (($mapping['fix_swapped_dates'] ?? true) !== false) {
            [$cleaned, $swappedFixed] = $this->fixSwappedDayMonth($cleaned);
        }

        // Deduplikasi transaksi identik lintas sheet (misal baris November yang ikut tersalin di sheet Oktober)
        $deduped = [];
        $seenSignatures = [];
        $removedDuplicates = 0;
        foreach ($cleaned as $item) {
            $sig = implode('|', [
                $item['date'],
                strtolower(trim($item['description'])),
                strtolower(trim($item['category'])),
                $item['type'],
                number_format((float) $item['amount'], 2, '.', ''),
                strtolower(trim($item['channel'])),
            ]);
            if (isset($seenSignatures[$sig])) {
                // Hanya anggap duplikat jika berasal dari sheet yang berbeda (copy-paste antar tab)
                if ($seenSignatures[$sig] !== $item['sheet_name']) {
                    $removedDuplicates++;
                    continue;
                }
            } else {
                $seenSignatures[$sig] = $item['sheet_name'];
            }
            $deduped[] = $item;
        }
        $cleaned = $deduped;

        usort($cleaned, fn($a, $b) => strcmp($a['date'], $b['date']));

        $removedOutliers = 0;
        if ($removeOutliers && count($cleaned) >= 8) {
            $amounts = array_column($cleaned, 'amount');
            sort($amounts);
            $q1 = $amounts[(int) floor(count($amounts) * 0.25)];
            $q3 = $amounts[(int) floor(count($amounts) * 0.75)];
            $iqr = $q3 - $q1;
            $upperFence = $q3 + (2.5 * $iqr);

            if ($upperFence > 0) {
                $filtered = [];
                foreach ($cleaned as $item) {
                    if ($item['amount'] > $upperFence) {
                        $removedOutliers++;
                    } else {
                        $filtered[] = $item;
                    }
                }
                if (count($filtered) >= 3) {
                    $cleaned = $filtered;
                }
            }
        }

        $monthsMap = [];
        foreach ($cleaned as $item) {
            $mk = $item['month_key'];
            if (!isset($monthsMap[$mk])) {
                $monthsMap[$mk] = [
                    'key' => $mk,
                    'label' => $item['month_label'],
                    'count' => 0,
                ];
            }
            $monthsMap[$mk]['count']++;
        }
        ksort($monthsMap);
        $availableMonths = array_values($monthsMap);

        $openingBalance = round((float) ($detectedOpeningBalance ?? 0.0), 2);

        // Saldo awal tiap bulan diambil dari data bulan itu sendiri (baris "Saldo Awal"), bukan dari hasil
        // hitungan bulan-bulan sebelumnya, supaya laporan satu bulan tidak berubah karena bulan lain.
        usort($openingRows, fn($a, $b) => strcmp($a['date'], $b['date']));
        $monthOpenings = [];
        foreach ($openingRows as $o) {
            if (!isset($monthOpenings[$o['month']])) {
                $monthOpenings[$o['month']] = round((float) $o['value'], 2);
            }
        }
        $firstMonthKey = $availableMonths[0]['key'] ?? null;
        if ($firstMonthKey !== null && isset($monthOpenings[$firstMonthKey])) {
            $openingBalance = $monthOpenings[$firstMonthKey];
        }

        $reportByPeriod = [];
        $forecastByPeriod = [];

        $reportByPeriod['ALL'] = $this->buildFinancialReport($cleaned, 'Semua Bulan (Gabungan)', $openingBalance);
        $forecastByPeriod['ALL'] = $this->buildDecisionIntelligence($cleaned);

        $runningPeriodOpening = $openingBalance;
        foreach ($availableMonths as $m) {
            $mk = $m['key'];
            $subset = array_values(array_filter($cleaned, fn($r) => $r['month_key'] === $mk));
            if (isset($monthOpenings[$mk])) {
                $runningPeriodOpening = (float) $monthOpenings[$mk];
            }
            $monthReport = $this->buildFinancialReport($subset, $m['label'], $runningPeriodOpening);
            $reportByPeriod[$mk] = $monthReport;
            $forecastByPeriod[$mk] = $this->buildDecisionIntelligence($subset);
            $runningPeriodOpening = (float) ($monthReport['kpis']['closing_balance'] ?? $runningPeriodOpening);
        }

        return [
            'cleaned_rows' => $cleaned,
            'available_months' => $availableMonths,
            'cleaning_stats' => [
                'raw_count' => count($rawRows),
                'valid_count' => count($cleaned),
                'removed_empty' => $removedEmpty + $removedDuplicates,
                'removed_outliers' => $removedOutliers,
                'opening_balance' => $openingBalance,
                'month_openings' => $monthOpenings,
                'swapped_dates_fixed' => $swappedFixed,
            ],
            'report_by_period' => $reportByPeriod,
            'forecast_by_period' => $forecastByPeriod,
        ];
    }

    /**
     * Deteksi & perbaiki tanggal tertukar hari/bulan. Ciri khasnya: sebagian besar transaksi berada di satu bulan
     * dominan (mis. 11), sementara baris yang tertukar punya hari yang sama dengan bulan dominan itu (tanggal 11)
     * dan jatuh di bulan-bulan lain yang berjauhan (Maret, Juli, dst.). Hanya diterapkan bila buktinya kuat:
     * minimal 2 baris yang jaraknya >= 2 bulan dari bulan dominan.
     *
     * @return array{0: array, 1: int} [baris setelah diperbaiki, jumlah baris yang diperbaiki]
     */
    private function fixSwappedDayMonth(array $rows): array
    {
        if (count($rows) < 4) {
            return [$rows, 0];
        }

        $counts = [];
        foreach ($rows as $r) {
            $m = (int) substr((string) ($r['date'] ?? ''), 5, 2);
            if ($m >= 1 && $m <= 12) {
                $counts[$m] = ($counts[$m] ?? 0) + 1;
            }
        }
        if (count($counts) < 2) {
            return [$rows, 0];
        }
        arsort($counts);
        $dominant = (int) array_key_first($counts);
        if (($counts[$dominant] / count($rows)) < 0.5) {
            return [$rows, 0];
        }

        $farSuspicious = 0;
        foreach ($rows as $r) {
            $date = (string) ($r['date'] ?? '');
            $m = (int) substr($date, 5, 2);
            $d = (int) substr($date, 8, 2);
            if ($m !== $dominant && $d === $dominant && abs($m - $dominant) >= 2) {
                $farSuspicious++;
            }
        }
        if ($farSuspicious < 2) {
            return [$rows, 0];
        }

        $fixed = 0;
        foreach ($rows as &$r) {
            $date = (string) ($r['date'] ?? '');
            $y = substr($date, 0, 4);
            $m = (int) substr($date, 5, 2);
            $d = (int) substr($date, 8, 2);
            if ($m !== $dominant && $d === $dominant) {
                $r['date'] = sprintf('%s-%02d-%02d', $y, $dominant, $m);
                $r['month_key'] = substr($r['date'], 0, 7);
                $r['month_label'] = $this->formatMonthLabel($r['month_key']);
                $fixed++;
            }
        }
        unset($r);

        return [$rows, $fixed];
    }

    private function findRowKeyCaseInsensitive(array $row, array $candidates): ?string
    {
        foreach ($row as $k => $v) {
            $lower = strtolower(trim((string) $k));
            if (in_array($lower, $candidates, true)) {
                return (string) $k;
            }
        }
        return null;
    }

    public function buildFinancialReport(array $rows, string $periodLabel, float $openingBalance = 0.0): array
    {
        $totalIncome = 0.0;
        $totalExpense = 0.0;
        $incomeCount = 0;
        $expenseCount = 0;

        $dailyMap = [];
        $monthlyMap = [];
        $categoryMap = [];
        $channelMap = [];

        foreach ($rows as $r) {
            $amt = (float) $r['amount'];
            $isIncome = $r['type'] === 'income';

            if ($isIncome) {
                $totalIncome += $amt;
                $incomeCount++;
            } else {
                $totalExpense += $amt;
                $expenseCount++;
            }

            $d = $r['date'];
            if (!isset($dailyMap[$d])) {
                $dailyMap[$d] = ['date' => $d, 'income' => 0.0, 'expense' => 0.0, 'net' => 0.0];
            }
            if ($isIncome) {
                $dailyMap[$d]['income'] += $amt;
            } else {
                $dailyMap[$d]['expense'] += $amt;
            }
            $dailyMap[$d]['net'] = $dailyMap[$d]['income'] - $dailyMap[$d]['expense'];

            $mk = $r['month_key'];
            if (!isset($monthlyMap[$mk])) {
                $monthlyMap[$mk] = [
                    'month_key' => $mk,
                    'month_label' => $r['month_label'],
                    'income' => 0.0,
                    'expense' => 0.0,
                    'net' => 0.0,
                    'count' => 0,
                ];
            }
            if ($isIncome) {
                $monthlyMap[$mk]['income'] += $amt;
            } else {
                $monthlyMap[$mk]['expense'] += $amt;
            }
            $monthlyMap[$mk]['net'] = $monthlyMap[$mk]['income'] - $monthlyMap[$mk]['expense'];
            $monthlyMap[$mk]['count']++;

            $catKey = $r['type'] . '::' . $r['category'];
            if (!isset($categoryMap[$catKey])) {
                $categoryMap[$catKey] = [
                    'category' => $r['category'],
                    'type' => $r['type'],
                    'total' => 0.0,
                    'count' => 0,
                ];
            }
            $categoryMap[$catKey]['total'] += $amt;
            $categoryMap[$catKey]['count']++;

            $ch = $r['channel'];
            if (!isset($channelMap[$ch])) {
                $channelMap[$ch] = [
                    'channel' => $ch,
                    'income' => 0.0,
                    'expense' => 0.0,
                    'net' => 0.0,
                    'count' => 0,
                ];
            }
            if ($isIncome) {
                $channelMap[$ch]['income'] += $amt;
            } else {
                $channelMap[$ch]['expense'] += $amt;
            }
            $channelMap[$ch]['net'] = $channelMap[$ch]['income'] - $channelMap[$ch]['expense'];
            $channelMap[$ch]['count']++;
        }

        ksort($dailyMap);
        $runningBalance = $openingBalance;
        $dailySeries = [];
        foreach ($dailyMap as $day) {
            $runningBalance += $day['net'];
            $day['cumulative_balance'] = round($runningBalance, 2);
            $day['income'] = round($day['income'], 2);
            $day['expense'] = round($day['expense'], 2);
            $day['net'] = round($day['net'], 2);
            $dailySeries[] = $day;
        }

        ksort($monthlyMap);
        $monthlyComparison = array_values($monthlyMap);

        $expenseCategories = [];
        $incomeCategories = [];
        foreach ($categoryMap as $c) {
            if ($c['type'] === 'expense') {
                $c['share_pct'] = $totalExpense > 0 ? round(($c['total'] / $totalExpense) * 100, 1) : 0.0;
                $expenseCategories[] = $c;
            } else {
                $c['share_pct'] = $totalIncome > 0 ? round(($c['total'] / $totalIncome) * 100, 1) : 0.0;
                $incomeCategories[] = $c;
            }
        }
        usort($expenseCategories, fn($a, $b) => $b['total'] <=> $a['total']);
        usort($incomeCategories, fn($a, $b) => $b['total'] <=> $a['total']);

        $netCashFlow = $totalIncome - $totalExpense;
        $closingBalance = round($openingBalance + $netCashFlow, 2);
        $savingsRate = $totalIncome > 0 ? round(($netCashFlow / $totalIncome) * 100, 1) : 0.0;
        $activeDays = max(1, count($dailySeries));
        $avgDailyExpense = round($totalExpense / $activeDays, 2);

        return [
            'period_label' => $periodLabel,
            'kpis' => [
                'opening_balance' => round($openingBalance, 2),
                'closing_balance' => $closingBalance,
                'total_income' => round($totalIncome, 2),
                'total_expense' => round($totalExpense, 2),
                'net_cash_flow' => round($netCashFlow, 2),
                'savings_rate_pct' => $savingsRate,
                'transaction_count' => count($rows),
                'income_count' => $incomeCount,
                'expense_count' => $expenseCount,
                'avg_daily_expense' => $avgDailyExpense,
                'top_expense_category' => $expenseCategories[0]['category'] ?? '-',
                'top_expense_amount' => $expenseCategories[0]['total'] ?? 0,
            ],
            'daily_series' => $dailySeries,
            'monthly_comparison' => $monthlyComparison,
            'expense_categories' => $expenseCategories,
            'income_categories' => $incomeCategories,
            'channel_summary' => array_values($channelMap),
        ];
    }

    /**
     * Slide 11 - 18: Personal Finance Intelligence System
     * 1. Prediction (Multi-Model: Linear Regression, Moving Average, WMA, Exponential Smoothing)
     * 2. Optimization (Alokasi Anggaran & Target Tabungan)
     * 3. Adaptability (Optimistis, Normal, Pesimistis, & Otomatis Concept Drift)
     */
    public function buildDecisionIntelligence(
        array $rows,
        string $adaptScenario = 'auto',
        string $optStrategy = 'balanced',
        float $targetSavingsPct = 20.0,
        string $shockType = 'none',
        float $customIncDelta = 0.0,
        float $customExpDelta = 0.0,
        float $emergencyCost = 0.0,
        array $whatIfCuts = [],
        float $targetGoalNominal = 5000000.0
    ): array {
        $daily = [];
        $categoryOutflows = [];
        $totalIncome = 0.0;
        $totalExpense = 0.0;

        foreach ($rows as $r) {
            $d = $r['date'];
            $amt = (float) $r['amount'];
            if (!isset($daily[$d])) {
                $daily[$d] = ['date' => $d, 'income' => 0.0, 'expense' => 0.0, 'net' => 0.0];
            }
            if ($r['type'] === 'income') {
                $daily[$d]['income'] += $amt;
                $daily[$d]['net'] += $amt;
                $totalIncome += $amt;
            } else {
                $daily[$d]['expense'] += $amt;
                $daily[$d]['net'] -= $amt;
                $totalExpense += $amt;

                $cat = $r['category'] ?: 'Pengeluaran Umum';
                $categoryOutflows[$cat] = ($categoryOutflows[$cat] ?? 0.0) + $amt;
            }
        }
        ksort($daily);
        $series = array_values($daily);

        $adaptService = new AdaptabilityEngineService();
        $adaptability = $adaptService->evaluate(
            dailySeries: $series,
            scenario: $adaptScenario,
            shockType: $shockType,
            customIncomeDeltaPct: $customIncDelta,
            customExpenseDeltaPct: $customExpDelta,
            emergencyCost: $emergencyCost
        );

        $forecast = $this->buildMultiModelForecast($series, $adaptability);

        // Prediksi 1 bulan ke depan (deret bulanan, SMA/WMA memakai 3 bulan terakhir)
        [$monthlySeries, $monthlyMeta] = $this->aggregateMonthlySeries($series);
        $forecastMonthly = array_merge(
            $this->runForecastModels($monthlySeries, $adaptability, 'monthly'),
            $monthlyMeta
        );

        $bestKey = $forecast['recommended_key'];
        $bestModel = $forecast['models'][$bestKey];
        $projected7dIncome = array_sum($bestModel['income_predictions'] ?? []);
        $projected7dExpense = array_sum($bestModel['predictions'] ?? []);
        $scaleRatio = $totalExpense > 0
            ? ($projected7dExpense / $totalExpense)
            : ($totalIncome > 0 ? ($projected7dIncome / $totalIncome) : 1.0);

        $scaledCategoryOutflows = [];
        foreach ($categoryOutflows as $cat => $val) {
            $scaledCategoryOutflows[$cat] = round($val * max($scaleRatio, 0.01), 2);
        }

        $activeDays = max(count($series), 1);
        $optService = new OptimizationEngineService();
        $optimization = $optService->optimize(
            projectedIncome: $projected7dIncome > 0 ? $projected7dIncome : $totalIncome,
            categoryOutflows: $scaledCategoryOutflows,
            targetSavingsPct: $targetSavingsPct,
            strategy: $optStrategy,
            adaptability: $adaptability,
            whatIfCuts: $whatIfCuts,
            targetGoalNominal: $targetGoalNominal,
            activeDays: $activeDays
        );

        return array_merge($forecast, [
            'adaptability' => $adaptability,
            'optimization' => $optimization,
            'forecast_monthly' => $forecastMonthly,
            'category_outflows_base' => $scaledCategoryOutflows,
            'historical_total_income' => round($totalIncome, 2),
            'historical_total_expense' => round($totalExpense, 2),
        ]);
    }

    public function buildForecast(array $rows): array
    {
        return $this->buildDecisionIntelligence($rows);
    }

    private function buildMultiModelForecast(array $series, array $adaptability): array
    {
        return $this->runForecastModels($series, $adaptability, 'daily');
    }

    /**
     * Mengubah deret harian menjadi deret bulanan (total pengeluaran & pemasukan per bulan).
     * Bulan terakhir yang belum lengkap tidak dipakai (jika masih tersisa >= 3 bulan lengkap)
     * agar rata-rata bulanan tidak bias turun.
     */
    private function aggregateMonthlySeries(array $series): array
    {
        $agg = [];
        foreach ($series as $row) {
            $mk = substr((string) $row['date'], 0, 7);
            if (!isset($agg[$mk])) {
                $agg[$mk] = ['expense' => 0.0, 'income' => 0.0, 'last' => $row['date']];
            }
            $agg[$mk]['expense'] += (float) $row['expense'];
            $agg[$mk]['income'] += (float) $row['income'];
            if ($row['date'] > $agg[$mk]['last']) {
                $agg[$mk]['last'] = $row['date'];
            }
        }
        ksort($agg);

        $partialMonth = null;
        $partialExcluded = false;
        if (!empty($agg)) {
            $keys = array_keys($agg);
            $lastKey = end($keys);
            try {
                $endOfMonth = Carbon::parse($lastKey . '-01')->endOfMonth()->format('Y-m-d');
                if ($agg[$lastKey]['last'] < $endOfMonth) {
                    $partialMonth = $lastKey;
                    if (count($keys) >= 4) {
                        unset($agg[$lastKey]);
                        $partialExcluded = true;
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $monthly = [];
        foreach ($agg as $mk => $v) {
            $monthly[] = [
                'date' => $mk,
                'expense' => round($v['expense'], 2),
                'income' => round($v['income'], 2),
            ];
        }

        return [$monthly, [
            'partial_month' => $partialMonth,
            'partial_excluded' => $partialExcluded,
        ]];
    }

    private function runForecastModels(array $series, array $adaptability, string $mode = 'daily'): array
    {
        $monthly = ($mode === 'monthly');
        $expValues = array_column($series, 'expense');
        $incValues = array_column($series, 'income');
        $dates = array_column($series, 'date');
        $n = count($expValues);
        $horizon = $monthly ? 1 : 7;
        $labelSuffix = $monthly ? ' Bulan' : '';

        $futureDates = [];
        $lastDate = end($dates) ?: date($monthly ? 'Y-m' : 'Y-m-d');
        for ($step = 1; $step <= $horizon; $step++) {
            try {
                $futureDates[] = $monthly
                    ? Carbon::parse($lastDate . '-01')->addMonths($step)->format('Y-m')
                    : Carbon::parse($lastDate)->addDays($step)->format('Y-m-d');
            } catch (Throwable $e) {
                $futureDates[] = 'H+' . $step;
            }
        }

        if ($n < 3) {
            $avgExp = $n > 0 ? array_sum($expValues) / $n : 0.0;
            $avgInc = $n > 0 ? array_sum($incValues) / $n : 0.0;
            return [
                'recommended_model' => 'Simple Moving Average (SMA-3)',
                'recommended_key' => 'SMA',
                'horizon_mode' => $mode,
                'horizon_unit' => $monthly ? 'bulan' : 'hari',
                'reason' => 'Data historis masih terbatas (< 3 titik waktu), sehingga rata-rata bergerak sederhana paling stabil.',
                'historical_dates' => $dates,
                'historical_values' => $expValues,
                'historical_income_values' => $incValues,
                'future_dates' => $futureDates,
                'models' => [
                    'SMA' => [
                        'key' => 'SMA',
                        'label' => 'Simple Moving Average (SMA-3)',
                        'short_desc' => 'Rata-rata pengeluaran & pemasukan harian secara merata.',
                        'rmse' => 0,
                        'mape' => 0,
                        'suitability_score' => 95.0,
                        'is_recommended' => true,
                        'predictions' => array_fill(0, $horizon, round($avgExp, 2)),
                        'income_predictions' => array_fill(0, $horizon, round($avgInc, 2)),
                    ],
                ],
            ];
        }

        $testSize = $monthly ? max(1, min(3, $n - 3)) : min(5, max(1, $n - 2));
        $trainEnd = $n - $testSize;
        $lambda = (float) ($adaptability['decay_lambda'] ?? 0.90);
        $alphaSes = min(0.65, max(0.20, round(1 - $lambda + 0.25, 2)));

        $errors = [
            'SMA' => [],
            'WMA' => [],
            'SES' => [],
            'LINEAR' => [],
        ];
        $ape = [
            'SMA' => [],
            'WMA' => [],
            'SES' => [],
            'LINEAR' => [],
        ];

        for ($i = $trainEnd; $i < $n; $i++) {
            $actual = $expValues[$i];
            $hist = array_slice($expValues, 0, $i);

            $preds = [
                'SMA' => $this->predictSma($hist, 3),
                'WMA' => $this->predictWma($hist, 3),
                'SES' => $this->predictSes($hist, $alphaSes),
                'LINEAR' => $this->predictLinear($hist),
            ];

            foreach ($preds as $k => $p) {
                $err = abs($actual - $p);
                $errors[$k][] = pow($err, 2);
                if ($actual > 0) {
                    $ape[$k][] = min(($err / $actual) * 100, 100);
                }
            }
        }

        $rmse = [];
        $mape = [];
        foreach ($errors as $k => $sqList) {
            $rmse[$k] = count($sqList) > 0 ? round(sqrt(array_sum($sqList) / count($sqList)), 2) : 999999999;
            $mape[$k] = count($ape[$k]) > 0 ? round(array_sum($ape[$k]) / count($ape[$k]), 1) : 15.0;
        }

        asort($rmse);
        $bestKey = array_key_first($rmse);

        $modelSpecs = [
            'SMA' => [
                'label' => 'Simple Moving Average (SMA-3' . $labelSuffix . ')',
                'short_desc' => 'Mengambil rata-rata pergerakan 3 periode terakhir untuk meredam fluktuasi harian.',
                'fn' => fn($h) => $this->predictSma($h, 3),
            ],
            'WMA' => [
                'label' => 'Weighted Moving Average (WMA-3' . $labelSuffix . ')',
                'short_desc' => 'Memberi bobot lebih besar pada transaksi terbaru agar cepat merespons perubahan arus kas.',
                'fn' => fn($h) => $this->predictWma($h, 3),
            ],
            'SES' => [
                'label' => "Adaptive Exponential Smoothing (α={$alphaSes})",
                'short_desc' => 'Menyesuaikan tingkat pemulusan secara otomatis mengikuti parameter Adaptability Engine.',
                'fn' => fn($h) => $this->predictSes($h, $alphaSes),
            ],
            'LINEAR' => [
                'label' => 'Linear Trend Regression',
                'short_desc' => 'Memproyeksikan garis tren kenaikan atau penurunan pengeluaran & saldo secara konsisten.',
                'fn' => fn($h) => $this->predictLinear($h),
            ],
        ];

        $models = [];
        foreach ($modelSpecs as $k => $spec) {
            $isRec = ($k === $bestKey);
            $score = round(max(10.0, min(99.5, 100 - ($mape[$k] * 0.65))), 1);
            $models[$k] = [
                'key' => $k,
                'label' => $spec['label'],
                'short_desc' => $spec['short_desc'],
                'rmse' => $rmse[$k],
                'mape' => $mape[$k],
                'suitability_score' => $score,
                'is_recommended' => $isRec,
                'predictions' => $this->rollForecast($expValues, $horizon, $spec['fn']),
                'income_predictions' => $this->rollForecast($incValues, $horizon, $spec['fn']),
            ];
        }

        $reasons = [
            'SMA' => 'Pola pengeluaran ' . ($monthly ? 'bulanan' : 'harian') . ' relatif stabil tanpa lonjakan ekstrem, sehingga Simple Moving Average (SMA-3) menghasilkan error (RMSE) terendah.',
            'WMA' => 'Transaksi terbaru memiliki pengaruh kuat terhadap pola berikutnya, menjadikan Weighted Moving Average (WMA-3) paling akurat.',
            'SES' => 'Fluktuasi jangka pendek berhasil diredam secara adaptif oleh Exponential Smoothing dengan nilai RMSE paling kecil.',
            'LINEAR' => 'Terdapat kecenderungan arah tren kenaikan/penurunan yang konsisten sehingga Linear Trend Regression memberikan estimasi terbaik.',
        ];

        return [
            'recommended_model' => $models[$bestKey]['label'],
            'recommended_key' => $bestKey,
            'horizon_mode' => $mode,
            'horizon_unit' => $monthly ? 'bulan' : 'hari',
            'alpha_ses' => $alphaSes,
            'reason' => $reasons[$bestKey],
            'historical_dates' => $dates,
            'historical_values' => $expValues,
            'historical_income_values' => $incValues,
            'future_dates' => $futureDates,
            'models' => $models,
        ];
    }

    private function rollForecast(array $values, int $steps, callable $fn): array
    {
        $hist = $values;
        $preds = [];
        for ($s = 0; $s < $steps; $s++) {
            $next = max(0, round((float) $fn($hist), 2));
            $preds[] = $next;
            $hist[] = $next;
        }
        return $preds;
    }

    private function predictSma(array $hist, int $k): float
    {
        $slice = array_slice($hist, -$k);
        return count($slice) > 0 ? array_sum($slice) / count($slice) : 0.0;
    }

    private function predictWma(array $hist, int $k): float
    {
        $slice = array_values(array_slice($hist, -$k));
        $m = count($slice);
        if ($m === 0) return 0.0;
        $num = 0.0;
        $den = 0.0;
        for ($i = 0; $i < $m; $i++) {
            $w = $i + 1;
            $num += $slice[$i] * $w;
            $den += $w;
        }
        return $den > 0 ? $num / $den : 0.0;
    }

    private function predictSes(array $hist, float $alpha): float
    {
        if (empty($hist)) return 0.0;
        $level = (float) $hist[0];
        foreach ($hist as $v) {
            $level = $alpha * (float) $v + (1 - $alpha) * $level;
        }
        return $level;
    }

    private function predictLinear(array $hist): float
    {
        $n = count($hist);
        if ($n < 2) return (float) ($hist[0] ?? 0);
        $sumX = 0.0; $sumY = 0.0; $sumXY = 0.0; $sumX2 = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $x = (float) $i;
            $y = (float) $hist[$i];
            $sumX += $x; $sumY += $y; $sumXY += $x * $y; $sumX2 += $x * $x;
        }
        $denom = ($n * $sumX2) - ($sumX * $sumX);
        if ($denom == 0.0) return $sumY / $n;
        $slope = (($n * $sumXY) - ($sumX * $sumY)) / $denom;
        $intercept = ($sumY - $slope * $sumX) / $n;
        return $intercept + $slope * $n;
    }

    private function parseAmount(mixed $raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        $str = trim((string) $raw);
        if ($str === '') return 0.0;
        $isNegative = str_contains($str, '-') || (str_starts_with($str, '(') && str_ends_with($str, ')'));
        $clean = preg_replace('/[^0-9.,]/', '', $str);
        if ($clean === '') return 0.0;

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } elseif (str_contains($clean, ',') && !str_contains($clean, '.')) {
            $parts = explode(',', $clean);
            if (strlen(end($parts)) === 3) {
                $clean = str_replace(',', '', $clean);
            } else {
                $clean = str_replace(',', '.', $clean);
            }
        }
        $val = (float) $clean;
        return $isNegative ? -$val : $val;
    }

    private function normalizeType(string $rawType, float $signedAmount): string
    {
        if ($rawType !== '') {
            if (preg_match('/(masuk|income|kredit|credit|in|terima|pendapatan|profit|gaji|bonus|\+)/', $rawType)) {
                return 'income';
            }
            if (preg_match('/(keluar|expense|debit|debet|out|bayar|belanja|pengeluaran|biaya|-)/', $rawType)) {
                return 'expense';
            }
        }
        return 'expense';
    }

    private function parseDate(string $rawDate, string $sheetName = ''): string
    {
        if ($rawDate !== '') {
            if (is_numeric($rawDate) && (float) $rawDate > 25569 && (float) $rawDate < 60000) {
                $ts = (int) round(((float) $rawDate - 25569) * 86400);
                return gmdate('Y-m-d', $ts);
            }

            $indoMonths = [
                'januari' => 'January', 'februari' => 'February', 'maret' => 'March',
                'april' => 'April', 'mei' => 'May', 'juni' => 'June',
                'juli' => 'July', 'agustus' => 'August', 'september' => 'September',
                'oktober' => 'October', 'november' => 'November', 'desember' => 'December',
                'okt' => 'Oct', 'agu' => 'Aug', 'des' => 'Dec',
            ];
            $normalized = str_ireplace(array_keys($indoMonths), array_values($indoMonths), $rawDate);

            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $normalized, $m)) {
                $p1 = (int) $m[1];
                $p2 = (int) $m[2];
                $yr = (int) $m[3];
                if ($yr < 100) {
                    $yr += 2000;
                }
                // Jika p2 > 12 (mis. 10/13/2026 dari format Excel US mm/dd/yyyy), maka p1 = bulan, p2 = tanggal
                if ($p2 > 12 && $p1 <= 12) {
                    return sprintf('%04d-%02d-%02d', $yr, $p1, $p2);
                }
                // Jika p1 > 12 (mis. 13/10/2026 format dd/mm/yyyy), maka p1 = tanggal, p2 = bulan
                if ($p1 > 12 && $p2 <= 12) {
                    return sprintf('%04d-%02d-%02d', $yr, $p2, $p1);
                }
                // Jika keduanya <= 12 dan dipisahkan '/', cek apakah nama sheet menyebut bulan yang cocok dengan p1 (US mm/dd/yyyy)
                if (str_contains($normalized, '/') && $sheetName !== '') {
                    $lowerSheet = strtolower($sheetName);
                    $monthHint = [
                        1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr',
                        5 => 'mei', 6 => 'jun', 7 => 'jul', 8 => 'agu',
                        9 => 'sep', 10 => 'okt', 11 => 'nov', 12 => 'des',
                    ];
                    if (isset($monthHint[$p1]) && str_contains($lowerSheet, $monthHint[$p1])) {
                        return sprintf('%04d-%02d-%02d', $yr, $p1, $p2);
                    }
                }
                return sprintf('%04d-%02d-%02d', $yr, $p2, $p1);
            }

            try {
                return Carbon::parse($normalized)->format('Y-m-d');
            } catch (Throwable $e) {
            }
        }

        if ($sheetName !== '') {
            $lowerSheet = strtolower($sheetName);
            $year = preg_match('/(20\d{2})/', $lowerSheet, $ym) ? $ym[1] : date('Y');
            $monthMap = [
                'jan' => '01', 'feb' => '02', 'mar' => '03', 'apr' => '04',
                'mei' => '05', 'may' => '05', 'jun' => '06', 'jul' => '07',
                'agu' => '08', 'aug' => '08', 'sep' => '09', 'okt' => '10',
                'oct' => '10', 'nov' => '11', 'des' => '12', 'dec' => '12',
            ];
            foreach ($monthMap as $k => $num) {
                if (str_contains($lowerSheet, $k)) {
                    return "{$year}-{$num}-01";
                }
            }
        }

        return date('Y-m-d');
    }

    private function formatMonthLabel(string $monthKey): string
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $monthKey, $m)) {
            $monthName = self::MONTH_NAMES_ID[$m[2]] ?? $m[2];
            return "{$monthName} {$m[1]}";
        }
        return $monthKey;
    }

    /**
     * Menggabungkan transaksi tambahan (input manual, hasil scan OCR/PDF, atau file Excel/CSV baru)
     * ke dalam dataset yang sudah tersimpan di riwayat, lalu membangun ulang seluruh laporan,
     * periode bulan, dan modul Decision Support (Prediction, Optimization, Adaptability).
     */
    public function appendAndRebuildDataset(
        array $existingCleanedRows,
        array $newRawRows,
        ?array $mapping = null,
        bool $deduplicate = true,
        bool $removeOutliers = false,
        float $openingBalance = 0.0,
        array $monthOpenings = []
    ): array {
        $resolvedMapping = $mapping;
        if (empty($resolvedMapping) && !empty($newRawRows)) {
            $firstRow = reset($newRawRows);
            if (is_array($firstRow)) {
                $resolvedMapping = $this->autoDetectMapping(array_keys($firstRow));
            }
        }
        $resolvedMapping = $resolvedMapping ?? [
            'date' => 'Tanggal',
            'description' => 'Keterangan',
            'category' => 'Kategori',
            'type' => 'Tipe Transaksi',
            'amount' => 'Nominal',
            'channel' => 'Metode Bayar',
        ];

        $parsedNew = $this->processDataset($newRawRows, $resolvedMapping, false);
        $incomingRows = $parsedNew['cleaned_rows'] ?? [];

        $merged = [];
        $existingCounts = [];
        $skippedDuplicates = 0;

        foreach ($existingCleanedRows as $item) {
            if (!is_array($item)) {
                continue;
            }
            $sig = $this->buildTransactionSignature($item);
            $existingCounts[$sig] = ($existingCounts[$sig] ?? 0) + 1;
            $merged[] = $item;
        }

        // Duplikat hanya dihitung terhadap transaksi yang SUDAH ADA di laporan (per kemunculan). Dua transaksi
        // kembar yang sah di file yang sama (mis. dua transfer Rp 200.000 dengan keterangan sama di hari yang sama)
        // tetap masuk keduanya; mengunggah ulang file yang sama tetap tidak menambah baris.
        $addedCount = 0;
        foreach ($incomingRows as $item) {
            $sig = $this->buildTransactionSignature($item);
            if ($deduplicate && ($existingCounts[$sig] ?? 0) > 0) {
                $existingCounts[$sig]--;
                $skippedDuplicates++;
                continue;
            }
            $merged[] = $item;
            $addedCount++;
        }

        usort($merged, fn($a, $b) => strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? '')));

        $removedOutliers = 0;
        if ($removeOutliers && count($merged) >= 8) {
            $amounts = array_column($merged, 'amount');
            sort($amounts);
            $q1 = $amounts[(int) floor(count($amounts) * 0.25)];
            $q3 = $amounts[(int) floor(count($amounts) * 0.75)];
            $iqr = $q3 - $q1;
            $upperFence = $q3 + (2.5 * $iqr);

            if ($upperFence > 0) {
                $filtered = [];
                foreach ($merged as $item) {
                    if (($item['amount'] ?? 0) > $upperFence) {
                        $removedOutliers++;
                    } else {
                        $filtered[] = $item;
                    }
                }
                if (count($filtered) >= 3) {
                    $merged = $filtered;
                }
            }
        }

        $monthsMap = [];
        $sheetsMap = [];
        foreach ($merged as $item) {
            $mk = $item['month_key'] ?? substr((string) ($item['date'] ?? ''), 0, 7);
            $ml = $item['month_label'] ?? $this->formatMonthLabel($mk);
            if (!isset($monthsMap[$mk])) {
                $monthsMap[$mk] = [
                    'key' => $mk,
                    'label' => $ml,
                    'count' => 0,
                ];
            }
            $monthsMap[$mk]['count']++;

            $sn = trim((string) ($item['sheet_name'] ?? ''));
            if ($sn !== '') {
                $sheetsMap[$sn] = true;
            }
        }
        ksort($monthsMap);
        $availableMonths = array_values($monthsMap);

        $effectiveOpening = round($openingBalance !== 0.0 ? $openingBalance : (float) ($parsedNew['cleaning_stats']['opening_balance'] ?? 0.0), 2);

        // Saldo awal per bulan: yang sudah tersimpan, lalu dari baris "Saldo Awal" file baru, lalu dari klien (PDF bank).
        $allMonthOpenings = [];
        foreach ([$monthOpenings, $parsedNew['cleaning_stats']['month_openings'] ?? []] as $src) {
            foreach ((array) $src as $k => $v) {
                $allMonthOpenings[(string) $k] = round((float) $v, 2);
            }
        }
        ksort($allMonthOpenings);
        $firstMonthKey = $availableMonths[0]['key'] ?? null;
        if ($firstMonthKey !== null && isset($allMonthOpenings[$firstMonthKey])) {
            $effectiveOpening = $allMonthOpenings[$firstMonthKey];
        }

        $reportByPeriod = [];
        $forecastByPeriod = [];

        $reportByPeriod['ALL'] = $this->buildFinancialReport($merged, 'Semua Bulan (Gabungan)', $effectiveOpening);
        $forecastByPeriod['ALL'] = $this->buildDecisionIntelligence($merged);

        $runningPeriodOpening = $effectiveOpening;
        foreach ($availableMonths as $mInfo) {
            $mKey = $mInfo['key'];
            $mLabel = $mInfo['label'];
            $subset = array_values(array_filter($merged, fn($r) => ($r['month_key'] ?? '') === $mKey));
            if (isset($allMonthOpenings[$mKey])) {
                $runningPeriodOpening = (float) $allMonthOpenings[$mKey];
            }
            if (!empty($subset)) {
                $monthReport = $this->buildFinancialReport($subset, $mLabel, $runningPeriodOpening);
                $reportByPeriod[$mKey] = $monthReport;
                $forecastByPeriod[$mKey] = $this->buildDecisionIntelligence($subset);
                $runningPeriodOpening = (float) ($monthReport['kpis']['closing_balance'] ?? $runningPeriodOpening);
            }
        }

        return [
            'added_count' => $addedCount,
            'skipped_duplicates' => $skippedDuplicates,
            'sheets_detected' => array_keys($sheetsMap),
            'cleaning_stats' => [
                'raw_count' => count($existingCleanedRows) + count($newRawRows),
                'valid_count' => count($merged),
                'removed_empty' => (int) ($parsedNew['cleaning_stats']['removed_empty'] ?? 0),
                'removed_duplicates' => $skippedDuplicates,
                'removed_outliers' => $removedOutliers,
                'opening_balance' => $effectiveOpening,
                'month_openings' => $allMonthOpenings,
            ],
            'available_months' => $availableMonths,
            'cleaned_rows' => $merged,
            'report_by_period' => $reportByPeriod,
            'forecast_by_period' => $forecastByPeriod,
        ];
    }

    private function buildTransactionSignature(array $item): string
    {
        return implode('|', [
            trim((string) ($item['date'] ?? '')),
            strtolower(trim((string) ($item['description'] ?? ''))),
            strtolower(trim((string) ($item['category'] ?? ''))),
            trim((string) ($item['type'] ?? 'expense')),
            number_format((float) ($item['amount'] ?? 0), 2, '.', ''),
            strtolower(trim((string) ($item['channel'] ?? ''))),
        ]);
    }

}
