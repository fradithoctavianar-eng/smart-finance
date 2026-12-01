<?php

namespace App\Services;

use Carbon\Carbon;

class CsvDynamicParserService
{
    public function __construct(
        private readonly CurrencyConverterService $currencyConverter
    ) {}

    /**
     * Langkah 1 (Post-Upload): Membaca header asli CSV & maksimal 3 baris contoh tanpa hardcode kolom.
     */
    public function inspectHeaders(string $filePath): array
    {
        $delimiter = $this->detectDelimiter($filePath);
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new \RuntimeException('File CSV tidak dapat dibaca.');
        }

        $rawHeaders = fgetcsv($handle, 0, $delimiter);
        if (!$rawHeaders || count($rawHeaders) === 0) {
            fclose($handle);
            throw new \RuntimeException('Header CSV kosong atau format file tidak valid.');
        }

        // Bersihkan UTF-8 BOM jika ada
        $headers = array_map(function ($h, $idx) {
            $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $h));
            return $cleaned !== '' ? $cleaned : 'Kolom_' . ($idx + 1);
        }, $rawHeaders, array_keys($rawHeaders));

        $sampleRows = [];
        $rowCount = 0;
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false && $rowCount < 3) {
            if (count(array_filter($row, fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $headerName) {
                $assoc[$headerName] = $row[$i] ?? '';
            }
            $sampleRows[] = $assoc;
            $rowCount++;
        }

        fclose($handle);

        return [
            'headers' => $headers,
            'sample_rows' => $sampleRows,
            'suggested_mapping' => $this->guessRoleMapping($headers),
        ];
    }

    /**
     * Langkah 2: Memproses seluruh isi CSV berdasarkan mapping kolom pilihan user.
     */
    public function parseAndNormalize(
        string $filePath,
        array $columnMapping,
        string $targetCurrency = 'IDR',
        bool $filterOutliers = false
    ): array {
        $delimiter = $this->detectDelimiter($filePath);
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new \RuntimeException('Gagal membuka file CSV untuk diproses.');
        }

        $rawHeaders = fgetcsv($handle, 0, $delimiter);
        $headers = array_map(function ($h, $idx) {
            $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $h));
            return $cleaned !== '' ? $cleaned : 'Kolom_' . ($idx + 1);
        }, $rawHeaders ?: [], array_keys($rawHeaders ?: []));

        $dateCol = $columnMapping['date'] ?? null;
        $amountCol = $columnMapping['amount'] ?? null;
        $incomeCol = $columnMapping['income'] ?? null;
        $expenseCol = $columnMapping['expense'] ?? null;
        $typeCol = $columnMapping['type'] ?? null;
        $categoryCol = $columnMapping['category'] ?? null;
        $descriptionCol = $columnMapping['description'] ?? null;
        $currencyCol = $columnMapping['currency'] ?? null;

        $parsedRows = [];

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($row, fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $i => $h) {
                $assoc[$h] = trim((string) ($row[$i] ?? ''));
            }

            $dateStr = $dateCol ? ($assoc[$dateCol] ?? '') : '';
            $normalizedDate = $this->normalizeDate($dateStr);

            // Deteksi tipe & nominal
            $type = 'expense';
            $rawAmountStr = '0';

            if ($incomeCol && $expenseCol) {
                $incVal = $this->parseNumericAmount($assoc[$incomeCol] ?? '0');
                $expVal = $this->parseNumericAmount($assoc[$expenseCol] ?? '0');
                if ($incVal > 0) {
                    $type = 'income';
                    $rawAmountStr = $assoc[$incomeCol] ?? '0';
                    $amount = $incVal;
                } else {
                    $type = 'expense';
                    $rawAmountStr = $assoc[$expenseCol] ?? '0';
                    $amount = abs($expVal);
                }
            } else {
                $rawAmountStr = $amountCol ? ($assoc[$amountCol] ?? '0') : '0';
                $numeric = $this->parseNumericAmount($rawAmountStr);

                if ($typeCol && isset($assoc[$typeCol])) {
                    $typeVal = strtolower(trim($assoc[$typeCol]));
                    if (in_array($typeVal, ['in', 'income', 'masuk', 'pemasukan', 'credit', 'kredit', 'pendapatan', '+'])) {
                        $type = 'income';
                    } elseif (in_array($typeVal, ['out', 'expense', 'keluar', 'pengeluaran', 'debit', 'beban', '-'])) {
                        $type = 'expense';
                    } else {
                        $type = $numeric >= 0 ? 'income' : 'expense';
                    }
                    $amount = abs($numeric);
                } else {
                    if ($numeric < 0) {
                        $type = 'expense';
                        $amount = abs($numeric);
                    } else {
                        $type = 'income';
                        $amount = $numeric;
                    }
                }
            }

            if ($amount <= 0) {
                continue;
            }

            // Deteksi mata uang & konversi jika berbeda dari preferensi user
            $currencyHint = $currencyCol ? ($assoc[$currencyCol] ?? $rawAmountStr) : $rawAmountStr;
            $detectedCurrency = $this->currencyConverter->detectCurrencyCode($currencyHint, $targetCurrency);
            $convertedAmount = $this->currencyConverter->convert($amount, $detectedCurrency, $targetCurrency);

            $category = ($categoryCol && !empty($assoc[$categoryCol])) ? $assoc[$categoryCol] : 'Umum';
            $description = ($descriptionCol && !empty($assoc[$descriptionCol])) ? $assoc[$descriptionCol] : '-';

            $parsedRows[] = [
                'transaction_date' => $normalizedDate,
                'type' => $type,
                'original_amount' => $amount,
                'original_currency' => $detectedCurrency,
                'converted_amount' => $convertedAmount,
                'category' => $category,
                'description' => $description,
                'is_outlier' => false,
                'raw_row' => $assoc,
            ];
        }

        fclose($handle);

        // Deteksi outlier menggunakan metode IQR (Interquartile Range)
        $parsedRows = $this->flagOutliers($parsedRows);

        $forecastRows = $filterOutliers
            ? array_values(array_filter($parsedRows, fn($r) => !$r['is_outlier']))
            : $parsedRows;

        return [
            'headers' => $headers,
            'all_transactions' => $parsedRows,
            'forecast_transactions' => count($forecastRows) >= 3 ? $forecastRows : $parsedRows,
        ];
    }

    /**
     * Membuat file CSV sampel sementara untuk fitur "Coba Data Contoh".
     */
    public function createSampleCsvFile(): string
    {
        $tempPath = storage_path('app/sample_finance_' . uniqid() . '.csv');
        $handle = fopen($tempPath, 'w');

        fputcsv($handle, ['Tanggal_Transaksi', 'Kategori', 'Keterangan', 'Tipe_Arus', 'Mata_Uang', 'Nominal']);

        $startDate = Carbon::now()->subDays(45);
        $sampleEntries = [
            ['Penjualan Produk', 'Order Harian E-Commerce', 'Masuk', 'IDR', 1450000],
            ['Operasional', 'Belanja Bahan Baku', 'Keluar', 'IDR', 520000],
            ['Logistik', 'Biaya Pengiriman Paket', 'Keluar', 'IDR', 135000],
            ['Penjualan Produk', 'Transaksi Pelanggan Retail', 'Masuk', 'IDR', 1890000],
            ['Langganan Software', 'Cloud Server Bulanan', 'Keluar', 'USD', 25],
            ['Konsumsi & Tim', 'Makan Siang Tim', 'Keluar', 'IDR', 165000],
            ['Penjualan Jasa', 'Konsultasi Digital', 'Masuk', 'SGD', 180],
        ];

        for ($i = 0; $i < 42; $i++) {
            $date = $startDate->copy()->addDays($i)->format('Y-m-d');
            $template = $sampleEntries[$i % count($sampleEntries)];
            $variance = 1 + (($i % 5) - 2) * 0.08;
            $amount = round($template[4] * $variance, 2);

            fputcsv($handle, [
                $date,
                $template[0],
                $template[1] . ' #' . ($i + 1),
                $template[2],
                $template[3],
                $amount,
            ]);
        }

        fclose($handle);
        return $tempPath;
    }

    private function detectDelimiter(string $filePath): string
    {
        $line = '';
        $f = fopen($filePath, 'r');
        if ($f) {
            $line = fgets($f) ?: '';
            fclose($f);
        }
        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }

    private function guessRoleMapping(array $headers): array
    {
        $mapping = [
            'date' => $headers[0] ?? null,
            'amount' => null,
            'type' => null,
            'category' => null,
            'description' => null,
            'currency' => null,
        ];

        foreach ($headers as $h) {
            $lower = strtolower($h);
            if (preg_match('/(tgl|tanggal|date|waktu|time)/', $lower)) {
                $mapping['date'] = $h;
            } elseif (preg_match('/(nominal|amount|jumlah|total|harga|price|nilai|saldo)/', $lower)) {
                $mapping['amount'] = $h;
            } elseif (preg_match('/(tipe|type|jenis|arus|status|debit|kredit)/', $lower)) {
                $mapping['type'] = $h;
            } elseif (preg_match('/(kategori|category|pos|divisi|kelompok)/', $lower)) {
                $mapping['category'] = $h;
            } elseif (preg_match('/(ket|keterangan|desc|deskripsi|catatan|note|uraian)/', $lower)) {
                $mapping['description'] = $h;
            } elseif (preg_match('/(curr|currency|mata_uang|kurs|valuta)/', $lower)) {
                $mapping['currency'] = $h;
            }
        }

        if (!$mapping['amount'] && count($headers) > 1) {
            $mapping['amount'] = $headers[count($headers) - 1];
        }

        return $mapping;
    }

    private function normalizeDate(string $value): string
    {
        $clean = trim($value);
        if ($clean === '') {
            return Carbon::now()->format('Y-m-d');
        }

        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d', 'd M Y', 'd F Y'];
        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $clean);
                if ($dt !== false) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // Coba format berikutnya
            }
        }

        try {
            return Carbon::parse($clean)->format('Y-m-d');
        } catch (\Throwable $e) {
            return Carbon::now()->format('Y-m-d');
        }
    }

    private function parseNumericAmount(string $raw): float
    {
        $clean = preg_replace('/[^0-9,\.\-]/', '', $raw);
        if ($clean === '' || $clean === '-') {
            return 0.0;
        }

        // Tangani format ribuan Indonesia (contoh: 1.500.000,50 vs 1,500,000.50)
        if (str_contains($clean, '.') && str_contains($clean, ',')) {
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif (substr_count($clean, '.') > 1) {
            $clean = str_replace('.', '', $clean);
        } elseif (substr_count($clean, ',') > 1) {
            $clean = str_replace(',', '', $clean);
        } elseif (str_contains($clean, ',')) {
            $parts = explode(',', $clean);
            if (strlen($parts[1]) === 3) {
                $clean = str_replace(',', '', $clean);
            } else {
                $clean = str_replace(',', '.', $clean);
            }
        }

        return (float) $clean;
    }

    private function flagOutliers(array $rows): array
    {
        if (count($rows) < 6) {
            return $rows;
        }

        $amounts = array_column($rows, 'converted_amount');
        sort($amounts);
        $n = count($amounts);
        $q1 = $amounts[(int) floor($n * 0.25)];
        $q3 = $amounts[(int) floor($n * 0.75)];
        $iqr = $q3 - $q1;
        $upperBound = $q3 + (1.5 * $iqr);

        foreach ($rows as &$row) {
            if ($iqr > 0 && $row['converted_amount'] > $upperBound) {
                $row['is_outlier'] = true;
            }
        }

        return $rows;
    }
}
