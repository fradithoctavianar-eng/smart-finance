<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Throwable;

class DocumentMutationExtractorService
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

    private const MONTH_MAP_ID = [
        'jan' => '01', 'januari' => '01', 'january' => '01',
        'feb' => '02', 'februari' => '02', 'february' => '02',
        'mar' => '03', 'maret' => '03', 'march' => '03',
        'apr' => '04', 'april' => '04',
        'mei' => '05', 'may' => '05',
        'jun' => '06', 'juni' => '06', 'june' => '06',
        'jul' => '07', 'juli' => '07', 'july' => '07',
        'agu' => '08', 'ags' => '08', 'agustus' => '08', 'aug' => '08', 'august' => '08',
        'sep' => '09', 'sept' => '09', 'september' => '09',
        'okt' => '10', 'oktober' => '10', 'oct' => '10', 'october' => '10',
        'nov' => '11', 'november' => '11',
        'des' => '12', 'desember' => '12', 'dec' => '12', 'december' => '12',
    ];

    /**
     * Mengekstrak daftar transaksi dari kumpulan file screenshot (gambar) dan/atau PDF (termasuk hasil pilihan folder).
     *
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, string>     $clientOcrTexts  Map [filename => rawText] dari PDF.js / Tesseract.js browser
     */
    public function extractFromFiles(
        array $files,
        array $clientOcrTexts = [],
        string $defaultChannel = '',
        bool $deduplicate = true
    ): array {
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        $useGemini = $apiKey !== '';

        $allRows = [];
        $fileSummaries = [];
        $seenSignatures = [];
        $duplicatesSkipped = 0;

        foreach ($files as $file) {
            $originalName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension());
            $mime = $file->getMimeType() ?: ($ext === 'pdf' ? 'application/pdf' : 'image/png');
            $clientText = trim((string) ($clientOcrTexts[$originalName] ?? ''));

            $extracted = [];
            $methodUsed = 'local_parser';
            $errorMsg = null;

            if ($useGemini) {
                try {
                    $extracted = $this->extractWithGeminiMultimodal($file->getRealPath(), $mime, $originalName, $defaultChannel);
                    $methodUsed = 'gemini_vision_ai';
                } catch (Throwable $e) {
                    $errorMsg = $e->getMessage();
                    // Fallback otomatis ke parser lokal jika API gagal / quota habis
                    $extracted = $this->extractWithLocalParser($file->getRealPath(), $ext, $originalName, $clientText, $defaultChannel);
                    $methodUsed = 'local_parser_fallback';
                }
            } else {
                $extracted = $this->extractWithLocalParser($file->getRealPath(), $ext, $originalName, $clientText, $defaultChannel);
            }

            $acceptedCount = 0;
            foreach ($extracted as $tx) {
                $normalized = $this->normalizeExtractedRow($tx, $originalName, $defaultChannel);
                if ($normalized === null) {
                    continue;
                }

                $sig = implode('|', [
                    $normalized['Tanggal'],
                    $normalized['Tipe Transaksi'],
                    number_format((float) $normalized['Nominal'], 2, '.', ''),
                    strtolower(preg_replace('/\s+/', ' ', $normalized['Keterangan'])),
                ]);

                if ($deduplicate && isset($seenSignatures[$sig])) {
                    $duplicatesSkipped++;
                    continue;
                }

                $seenSignatures[$sig] = true;
                $allRows[] = $normalized;
                $acceptedCount++;
            }

            $fileSummaries[] = [
                'filename' => $originalName,
                'type' => $ext === 'pdf' ? 'PDF' : 'Screenshot',
                'transactions_found' => $acceptedCount,
                'method' => $methodUsed,
                'warning' => $acceptedCount === 0
                    ? ($errorMsg ?: 'Tidak ditemukan baris nominal transaksi yang terbaca jelas pada file ini.')
                    : null,
            ];
        }

        usort($allRows, fn(array $a, array $b) => strcmp($a['Tanggal'], $b['Tanggal']));

        $sheetsDetected = array_values(array_unique(array_filter(array_column($allRows, '_sheet_name'))));
        if (empty($sheetsDetected)) {
            $sheetsDetected = ['Hasil Scan Mutasi'];
        }

        $headers = [
            'Tanggal',
            'Tipe Transaksi',
            'Kategori',
            'Metode Bayar',
            'Keterangan',
            'Nominal',
            'Nominal Masuk',
            'Nominal Keluar',
            'Sumber File',
            '_sheet_name',
        ];

        return [
            'headers' => $headers,
            'rows' => $allRows,
            'sheets' => $sheetsDetected,
            'total_files' => count($files),
            'total_rows' => count($allRows),
            'duplicates_skipped' => $duplicatesSkipped,
            'extraction_mode' => $useGemini ? 'gemini_vision_ai' : 'local_ocr_parser',
            'file_summaries' => $fileSummaries,
        ];
    }

    /**
     * Ekstraksi tingkat lanjut menggunakan Gemini Multimodal Vision / Document API.
     */
    private function extractWithGeminiMultimodal(string $path, string $mime, string $filename, string $defaultChannel): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $binary = file_get_contents($path);
        if ($binary === false || $binary === '') {
            throw new \RuntimeException('File kosong atau tidak dapat dibaca.');
        }

        $base64Data = base64_encode($binary);
        $channelHint = $defaultChannel !== '' ? "Gunakan '{$defaultChannel}' sebagai Metode Bayar jika nama bank/e-wallet tidak tercantum di gambar/PDF." : "Deteksi nama bank/e-wallet dari tampilan (misal: SeaBank, BCA, Mandiri, BRI, BNI, Jago, GoPay, OVO, DANA, ShopeePay, QRIS, CASH).";

        $prompt = <<<PROMPT
Ekstrak SELURUH transaksi keuangan atau mutasi rekening dari dokumen/screenshot ini (nama file: "{$filename}") menjadi array JSON objek transaksi.
Aturan wajib:
1. Jangan masukkan baris "Saldo Awal", "Saldo Akhir", "Total Mutasi", atau header tabel sebagai transaksi.
2. Format "tanggal" wajib YYYY-MM-DD (jika tahun tidak tertulis pada struk/mutasi, gunakan tahun 2026).
3. "tipe_transaksi" wajib salah satu dari: "Masuk" (uang masuk, transfer diterima, top up masuk, kredit/CR, +) atau "Keluar" (pembayaran, transfer keluar, QRIS, beli, tarik tunai, debit/DB, -).
4. "nominal" wajib angka murni positif (contoh: 50000 atau 1250000.50) tanpa simbol Rp atau pemisah ribuan.
5. "kategori" pilih yang paling relevan dalam Bahasa Indonesia: "Penghasilan", "Uang Mingguan", "Modal Usaha", "Kebutuhan", "Jajan", "Tagihan", "Transfer", atau "Lainnya".
6. {$channelHint}
7. "keterangan" isi ringkas dan jelas sesuai nama merchant, tujuan transfer, atau catatan transaksi.

Kembalikan HANYA JSON array valid dengan struktur:
[
  {
    "tanggal": "2026-12-05",
    "tipe_transaksi": "Keluar",
    "kategori": "Jajan",
    "metode_bayar": "QRIS",
    "keterangan": "Pembayaran QRIS Kopi Rawlin",
    "nominal": 25000
  }
]
PROMPT;

        $endpoint = "{$baseUrl}/models/{$model}:generateContent?key=" . urlencode($apiKey);

        $response = Http::timeout(45)->post($endpoint, [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inline_data' => [
                                'mime_type' => $mime,
                                'data' => $base64Data,
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
            ],
        ]);

        if (!$response->successful()) {
            throw new \RuntimeException('Gemini API HTTP ' . $response->status());
        }

        $rawText = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '[]');
        $rawText = preg_replace('/^```json\s*|\s*```$/m', '', trim($rawText));
        $decoded = json_decode($rawText, true);

        if (!is_array($decoded)) {
            return [];
        }

        // Jika dibungkus key seperti {"transactions": [...]}
        if (isset($decoded['transactions']) && is_array($decoded['transactions'])) {
            return $decoded['transactions'];
        }

        return $decoded;
    }

    /**
     * Fallback Parser Lokal (tanpa API eksternal):
     * Membaca teks dari PDF native streams atau hasil OCR browser (Tesseract.js / PDF.js).
     */
    private function extractWithLocalParser(
        string $path,
        string $ext,
        string $filename,
        string $clientText,
        string $defaultChannel
    ): array {
        $combinedText = $clientText;

        if ($ext === 'pdf') {
            $serverPdfText = $this->extractRawTextFromPdf($path);
            if (mb_strlen($serverPdfText) > mb_strlen($combinedText)) {
                $combinedText = $serverPdfText;
            }
        }

        if (trim($combinedText) === '') {
            return [];
        }

        return $this->parseIndonesianMutationText($combinedText, $filename, $defaultChannel);
    }

    /**
     * Mengekstrak teks dari file PDF secara native di PHP (mendukung stream terkompresi FlateDecode).
     */
    private function extractRawTextFromPdf(string $path): string
    {
        $content = @file_get_contents($path);
        if ($content === false || $content === '') {
            return '';
        }

        $chunks = [];
        if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $content, $matches)) {
            foreach ($matches[1] as $streamData) {
                $decoded = @gzuncompress($streamData);
                if ($decoded === false) {
                    $decoded = @gzinflate($streamData);
                }
                if ($decoded === false) {
                    $decoded = $streamData;
                }

                // Ekstrak operator teks PDF (Tj) dan array teks [(...) -10 (...)] TJ
                if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)\s*Tj/s', $decoded, $tjMatches)) {
                    foreach ($tjMatches[1] as $t) {
                        $chunks[] = $this->unescapePdfString($t);
                    }
                }
                if (preg_match_all('/\[(.*?)\]\s*TJ/s', $decoded, $tjArrMatches)) {
                    foreach ($tjArrMatches[1] as $arrBody) {
                        if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)/s', $arrBody, $inner)) {
                            $chunks[] = implode('', array_map([$this, 'unescapePdfString'], $inner[1]));
                        }
                    }
                }
            }
        }

        return implode("\n", $chunks);
    }

    private function unescapePdfString(string $str): string
    {
        $str = str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", "\t"], $str);
        return trim(preg_replace('/[^\P{C}\n\t]+/u', ' ', $str) ?? $str);
    }

    /**
     * Mengurai teks mentah mutasi bank / e-wallet / struk Indonesia menjadi baris transaksi terstruktur.
     */
    public function parseIndonesianMutationText(string $text, string $filename, string $defaultChannel = ''): array
    {
        $detectedChannel = $defaultChannel !== '' ? $defaultChannel : $this->inferChannelFromText($filename . "\n" . $text);
        $lines = preg_split("/\r\n|\n|\r/", $text) ?: [];

        $results = [];
        $currentDate = date('Y-m-d');

        // Cek tanggal global di dokumen (misal struk tunggal)
        if (preg_match('/\b(\d{4}-\d{2}-\d{2}|\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4}|\d{1,2}\s+(?:jan|feb|mar|apr|mei|may|jun|jul|agu|ags|aug|sep|sept|okt|oct|nov|des|dec)[a-z]*\s+\d{2,4})\b/i', $text, $globalDateMatch)) {
            $parsedGlobal = $this->parseFlexibleIndonesianDate($globalDateMatch[1]);
            if ($parsedGlobal !== null) {
                $currentDate = $parsedGlobal;
            }
        }

        $bufferDesc = [];

        foreach ($lines as $rawLine) {
            $line = trim(preg_replace('/\s+/', ' ', $rawLine) ?? '');
            if ($line === '' || mb_strlen($line) < 3) {
                continue;
            }

            // Abaikan baris ringkasan saldo/header
            if (preg_match('/^(saldo awal|saldo akhir|mutasi kredit|mutasi debet|total pemasukan|total pengeluaran|ringkasan|halaman\s+\d+|page\s+\d+)/i', $line)) {
                $bufferDesc = [];
                continue;
            }

            // Deteksi tanggal pada baris
            if (preg_match('/\b(\d{4}-\d{2}-\d{2}|\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4}|\d{1,2}\s+(?:jan|feb|mar|apr|mei|may|jun|jul|agu|ags|aug|sep|sept|okt|oct|nov|des|dec)[a-z]*(?:\s+\d{2,4})?)\b/i', $line, $dm)) {
                $d = $this->parseFlexibleIndonesianDate($dm[1]);
                if ($d !== null) {
                    $currentDate = $d;
                }
            }

            // Deteksi nominal Rupiah / mutasi (Rp 50.000, +150.000, -25.000,00, 450.000 CR, 120.000 DB)
            if (preg_match('/([+\-])?\s*(?:rp\.?\s*)?(\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?|\d{4,9}(?:[.,]\d{1,2})?)\s*(cr|db|kredit|debit|debet|masuk|keluar)?\b/i', $line, $am)) {
                $sign = trim((string) ($am[1] ?? ''));
                $numRaw = (string) ($am[2] ?? '');
                $suffix = strtolower(trim((string) ($am[3] ?? '')));

                // Hindari salah baca nomor rekening / ID transaksi 10+ digit tanpa pemisah ribuan
                if (!str_contains($numRaw, '.') && !str_contains($numRaw, ',') && strlen($numRaw) >= 9) {
                    $bufferDesc[] = $line;
                    continue;
                }

                $amount = $this->cleanNumericString($numRaw);
                if ($amount < 500 || $amount > 1000000000) {
                    $bufferDesc[] = $line;
                    continue;
                }

                $lowerLine = strtolower($line . ' ' . implode(' ', $bufferDesc));
                $isIncome = false;
                if ($sign === '+' || in_array($suffix, ['cr', 'kredit', 'masuk'], true)) {
                    $isIncome = true;
                } elseif ($sign === '-' || in_array($suffix, ['db', 'debit', 'debet', 'keluar'], true)) {
                    $isIncome = false;
                } elseif (preg_match('/\b(transfer masuk|uang masuk|top up berhasil|terima dana|kredit|cashback|penjualan|gaji|pemasukan|income)\b/i', $lowerLine)) {
                    $isIncome = true;
                }

                // Bersihkan deskripsi dari tanggal & nominal mentah
                $descCandidate = trim(str_replace([$am[0]], '', $line));
                if (mb_strlen($descCandidate) < 4 && !empty($bufferDesc)) {
                    $descCandidate = trim(implode(' - ', array_slice($bufferDesc, -2)));
                }
                $descCandidate = preg_replace('/\b\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4}\b/', '', $descCandidate);
                $descCandidate = trim(preg_replace('/\s+/', ' ', $descCandidate) ?? '');
                if ($descCandidate === '') {
                    $descCandidate = 'Transaksi Mutasi (' . pathinfo($filename, PATHINFO_FILENAME) . ')';
                }

                $typeLabel = $isIncome ? 'Masuk' : 'Keluar';
                $category = $this->inferCategory($descCandidate, $typeLabel);

                $results[] = [
                    'tanggal' => $currentDate,
                    'tipe_transaksi' => $typeLabel,
                    'kategori' => $category,
                    'metode_bayar' => $detectedChannel,
                    'keterangan' => mb_substr($descCandidate, 0, 140),
                    'nominal' => $amount,
                ];

                $bufferDesc = [];
            } else {
                // Simpan konteks baris sebelumnya (biasanya nama merchant / keterangan muncul 1 baris di atas nominal)
                if (!preg_match('/^(berhasil|sukses|detail transaksi|no\.?\s*ref|id transaksi|waktu|tanggal|total|biaya admin)/i', $line)) {
                    $bufferDesc[] = $line;
                    if (count($bufferDesc) > 3) {
                        array_shift($bufferDesc);
                    }
                }
            }
        }

        return $results;
    }

    private function normalizeExtractedRow(array $raw, string $filename, string $defaultChannel): ?array
    {
        $dateRaw = trim((string) ($raw['tanggal'] ?? $raw['Tanggal'] ?? ''));
        $date = $this->parseFlexibleIndonesianDate($dateRaw) ?? date('Y-m-d');

        $amountRaw = $raw['nominal'] ?? $raw['Nominal'] ?? 0;
        $amount = is_numeric($amountRaw) ? abs((float) $amountRaw) : $this->cleanNumericString((string) $amountRaw);
        if ($amount <= 0) {
            return null;
        }

        $typeRaw = strtolower(trim((string) ($raw['tipe_transaksi'] ?? $raw['Tipe Transaksi'] ?? 'keluar')));
        $isIncome = in_array($typeRaw, ['masuk', 'income', 'in', 'cr', 'kredit', 'pemasukan'], true);
        $typeLabel = $isIncome ? 'Masuk' : 'Keluar';

        $desc = trim((string) ($raw['keterangan'] ?? $raw['Keterangan'] ?? ''));
        if ($desc === '') {
            $desc = 'Transaksi ' . pathinfo($filename, PATHINFO_FILENAME);
        }

        $category = trim((string) ($raw['kategori'] ?? $raw['Kategori'] ?? ''));
        if ($category === '') {
            $category = $this->inferCategory($desc, $typeLabel);
        }

        $channel = trim((string) ($raw['metode_bayar'] ?? $raw['Metode Bayar'] ?? ''));
        if ($channel === '') {
            $channel = $defaultChannel !== '' ? $defaultChannel : $this->inferChannelFromText($filename . ' ' . $desc);
        }

        $monthKey = substr($date, 0, 7);
        $parts = explode('-', $monthKey);
        $monthLabel = (count($parts) === 2 && isset(self::MONTH_NAMES_ID[$parts[1]]))
            ? self::MONTH_NAMES_ID[$parts[1]] . ' ' . $parts[0]
            : 'Hasil Scan Mutasi';

        return [
            'Tanggal' => $date,
            'Tipe Transaksi' => $typeLabel,
            'Kategori' => $category,
            'Metode Bayar' => $channel,
            'Keterangan' => $desc,
            'Nominal' => round($amount, 2),
            'Nominal Masuk' => $isIncome ? round($amount, 2) : 0,
            'Nominal Keluar' => !$isIncome ? round($amount, 2) : 0,
            'Sumber File' => $filename,
            '_sheet_name' => $monthLabel,
        ];
    }

    private function parseFlexibleIndonesianDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
        }

        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})/', $raw, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            if ($month > 12 && $day <= 12) {
                [$day, $month] = [$month, $day];
            }
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        if (preg_match('/^(\d{1,2})\s+([a-zA-Z]+)(?:\s+(\d{2,4}))?/i', $raw, $m)) {
            $day = (int) $m[1];
            $monStr = strtolower($m[2]);
            $year = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) date('Y');
            if ($year < 100) {
                $year += 2000;
            }
            if (isset(self::MONTH_MAP_ID[$monStr])) {
                $month = (int) self::MONTH_MAP_ID[$monStr];
                if (checkdate($month, $day, $year)) {
                    return sprintf('%04d-%02d-%02d', $year, $month, $day);
                }
            }
        }

        try {
            return Carbon::parse($raw)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function cleanNumericString(string $str): float
    {
        $s = preg_replace('/[^0-9.,]/', '', $str) ?? '';
        if ($s === '') {
            return 0.0;
        }

        // Format Indonesia: 1.250.000,00 atau 50.000
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
            return abs((float) $s);
        }

        // Format US/Internasional: 1,250,000.00
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $s)) {
            $s = str_replace(',', '', $s);
            return abs((float) $s);
        }

        $s = str_replace(',', '.', $s);
        return abs((float) $s);
    }

    private function inferChannelFromText(string $text): string
    {
        $l = strtolower($text);
        $channels = [
            'seabank' => 'SeaBank',
            'bca' => 'BCA',
            'mandiri' => 'Mandiri',
            'livin' => 'Mandiri',
            'bri' => 'BRI',
            'brimo' => 'BRI',
            'bni' => 'BNI',
            'jago' => 'Bank Jago',
            'blu' => 'blu BCA',
            'gopay' => 'GoPay',
            'ovo' => 'OVO',
            'dana' => 'DANA',
            'shopeepay' => 'ShopeePay',
            'qris' => 'QRIS',
            'cash' => 'CASH',
            'tunai' => 'CASH',
        ];

        foreach ($channels as $keyword => $label) {
            if (str_contains($l, $keyword)) {
                return $label;
            }
        }

        return 'E-Wallet / Transfer';
    }

    private function inferCategory(string $description, string $typeLabel): string
    {
        $l = strtolower($description);

        if ($typeLabel === 'Masuk') {
            if (preg_match('/(mingguan|saku|allowance|sisa)/', $l)) {
                return 'Uang Mingguan';
            }
            return 'Penghasilan';
        }

        if (preg_match('/(modal|kulakan|beli item|restock|supplier|stok)/', $l)) {
            return 'Modal Usaha';
        }
        if (preg_match('/(kopi|nasi|ayam|makan|minum|jajan|snack|cafe|boba|mie|bakso|geprek|warung|gofood|grabfood|shopeefood)/', $l)) {
            return 'Jajan';
        }
        if (preg_match('/(listrik|pln|air|pdam|wifi|internet|kuota|pulsa|bpjs|cicilan|tagihan)/', $l)) {
            return 'Tagihan';
        }
        if (preg_match('/(bensin|pertalite|pertamax|oli|servis|parkir|transport|gojek|grab|maxim|belanja|indomaret|alfamart|kebutuhan)/', $l)) {
            return 'Kebutuhan';
        }

        return 'Kebutuhan';
    }
}
