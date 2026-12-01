<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CsvHistory;
use App\Models\Transaction;
use App\Services\CsvDynamicParserService;
use App\Services\CurrencyConverterService;
use App\Services\ForecastingEngineService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CsvHistoryController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly CsvDynamicParserService $parserService,
        private readonly ForecastingEngineService $forecastingService,
        private readonly CurrencyConverterService $currencyConverter
    ) {}

    /**
     * Langkah 1 (Post-Upload): Baca header asli CSV tanpa menyimpan data terlebih dahulu.
     */
    public function inspect(Request $request): JsonResponse
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        $path = $request->file('csv_file')->getRealPath();
        $inspection = $this->parserService->inspectHeaders($path);

        return response()->json($inspection);
    }

    /**
     * Langkah 2: Simpan CSV dengan checklist kolom & mapping pilihan user, lalu jalankan prediksi.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:10240',
            'title' => 'nullable|string|max:150',
            'visible_columns' => 'required',
            'column_mapping' => 'required',
            'filter_outliers' => 'nullable|boolean',
        ]);

        $visibleColumns = is_string($validated['visible_columns'])
            ? json_decode($validated['visible_columns'], true)
            : $validated['visible_columns'];

        $columnMapping = is_string($validated['column_mapping'])
            ? json_decode($validated['column_mapping'], true)
            : $validated['column_mapping'];

        $user = $request->user();
        $targetCurrency = $user->preferred_currency ?? 'IDR';
        $filterOutliers = (bool) ($validated['filter_outliers'] ?? false);

        $file = $request->file('csv_file');
        $parsed = $this->parserService->parseAndNormalize(
            $file->getRealPath(),
            $columnMapping,
            $targetCurrency,
            $filterOutliers
        );

        $history = $this->persistHistoryWithForecast(
            $user->id,
            $validated['title'] ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            $file->getClientOriginalName(),
            $parsed['headers'],
            $visibleColumns,
            $columnMapping,
            $targetCurrency,
            $filterOutliers,
            $parsed['all_transactions'],
            $parsed['forecast_transactions']
        );

        return response()->json([
            'message' => 'Analisis CSV berhasil disimpan ke history akun Anda.',
            'history' => $history,
        ], 201);
    }

    /**
     * Tombol "Coba Data Contoh" untuk akun baru.
     */
    public function storeSample(Request $request): JsonResponse
    {
        $user = $request->user();
        $targetCurrency = $user->preferred_currency ?? 'IDR';
        $tempCsv = $this->parserService->createSampleCsvFile();

        try {
            $headers = ['Tanggal_Transaksi', 'Kategori', 'Keterangan', 'Tipe_Arus', 'Mata_Uang', 'Nominal'];
            $mapping = [
                'date' => 'Tanggal_Transaksi',
                'category' => 'Kategori',
                'description' => 'Keterangan',
                'type' => 'Tipe_Arus',
                'currency' => 'Mata_Uang',
                'amount' => 'Nominal',
            ];

            $parsed = $this->parserService->parseAndNormalize($tempCsv, $mapping, $targetCurrency, false);

            $history = $this->persistHistoryWithForecast(
                $user->id,
                'Dataset Contoh Bisnis (Multi-Mata Uang)',
                'sample_business_cashflow.csv',
                $headers,
                $headers,
                $mapping,
                $targetCurrency,
                false,
                $parsed['all_transactions'],
                $parsed['forecast_transactions']
            );
        } finally {
            @unlink($tempCsv);
        }

        return response()->json([
            'message' => 'Dataset contoh berhasil dimuat.',
            'history' => $history,
        ], 201);
    }

    /**
     * Daftar history terisolasi khusus milik user yang sedang login.
     */
    public function index(Request $request): JsonResponse
    {
        $histories = $request->user()
            ->csvHistories()
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'histories' => $histories,
        ]);
    }

    /**
     * Detail lengkap history (termasuk filter visible_columns pilihan user).
     */
    public function show(Request $request, CsvHistory $csvHistory): JsonResponse
    {
        $this->authorize('view', $csvHistory);

        $transactions = $csvHistory->transactions()
            ->orderByDesc('transaction_date')
            ->get()
            ->map(function (Transaction $trx) use ($csvHistory) {
                $visibleCols = $csvHistory->visible_columns ?? [];
                $filteredRaw = [];
                if (is_array($trx->raw_row)) {
                    foreach ($visibleCols as $col) {
                        if (array_key_exists($col, $trx->raw_row)) {
                            $filteredRaw[$col] = $trx->raw_row[$col];
                        }
                    }
                }

                return [
                    'id' => $trx->id,
                    'transaction_date' => $trx->transaction_date->format('Y-m-d'),
                    'type' => $trx->type,
                    'original_amount' => $trx->original_amount,
                    'original_currency' => $trx->original_currency,
                    'converted_amount' => $trx->converted_amount,
                    'category' => $trx->category,
                    'description' => $trx->description,
                    'is_outlier' => $trx->is_outlier,
                    'visible_raw' => $filteredRaw,
                ];
            });

        return response()->json([
            'history' => $csvHistory,
            'transactions' => $transactions,
        ]);
    }

    /**
     * Perbandingan dua history milik user yang sama (side-by-side).
     */
    public function compare(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'left_id' => 'required|integer|exists:csv_histories,id',
            'right_id' => 'required|integer|exists:csv_histories,id',
        ]);

        $left = CsvHistory::findOrFail($validated['left_id']);
        $right = CsvHistory::findOrFail($validated['right_id']);

        $this->authorize('view', $left);
        $this->authorize('view', $right);

        return response()->json([
            'left' => $left,
            'right' => $right,
        ]);
    }

    /**
     * Menambah transaksi manual ke dalam history aktif lalu menghitung ulang KPI & prediksi.
     */
    public function storeManualTransaction(Request $request, CsvHistory $csvHistory): JsonResponse
    {
        $this->authorize('addTransaction', $csvHistory);

        $validated = $request->validate([
            'transaction_date' => 'required|date',
            'type' => 'required|in:income,expense',
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'nullable|string|in:IDR,USD,EUR,SGD,MYR,JPY',
            'category' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $origCurrency = $validated['currency'] ?? $csvHistory->base_currency;
        $converted = $this->currencyConverter->convert(
            (float) $validated['amount'],
            $origCurrency,
            $csvHistory->base_currency
        );

        Transaction::create([
            'csv_history_id' => $csvHistory->id,
            'user_id' => $request->user()->id,
            'transaction_date' => $validated['transaction_date'],
            'type' => $validated['type'],
            'original_amount' => $validated['amount'],
            'original_currency' => $origCurrency,
            'converted_amount' => $converted,
            'category' => $validated['category'],
            'description' => $validated['description'] ?? 'Input Manual',
            'is_outlier' => false,
            'raw_row' => [
                'Tanggal' => $validated['transaction_date'],
                'Kategori' => $validated['category'],
                'Keterangan' => $validated['description'] ?? 'Input Manual',
                'Nominal' => $converted,
            ],
        ]);

        $this->recalculateHistoryMetrics($csvHistory);

        return response()->json([
            'message' => 'Transaksi manual berhasil ditambahkan.',
            'history' => $csvHistory->fresh(),
        ]);
    }

    /**
     * Menghapus history CSV yang sudah tidak dibutuhkan user.
     */
    public function destroy(CsvHistory $csvHistory): JsonResponse
    {
        $this->authorize('delete', $csvHistory);

        $csvHistory->delete();

        return response()->json([
            'message' => 'History CSV dan seluruh transaksinya berhasil dihapus.',
        ]);
    }

    private function persistHistoryWithForecast(
        int $userId,
        string $title,
        string $filename,
        array $headers,
        array $visibleColumns,
        array $columnMapping,
        string $baseCurrency,
        bool $outlierFiltered,
        array $allTransactions,
        array $forecastTransactions
    ): CsvHistory {
        return DB::transaction(function () use (
            $userId,
            $title,
            $filename,
            $headers,
            $visibleColumns,
            $columnMapping,
            $baseCurrency,
            $outlierFiltered,
            $allTransactions,
            $forecastTransactions
        ) {
            $forecast = $this->forecastingService->analyzeAndForecast($forecastTransactions, 7);
            $summary = $this->buildSummaryMetrics($allTransactions);

            $history = CsvHistory::create([
                'user_id' => $userId,
                'title' => $title,
                'original_filename' => $filename,
                'original_headers' => $headers,
                'visible_columns' => $visibleColumns,
                'column_mapping' => $columnMapping,
                'base_currency' => $baseCurrency,
                'outlier_filtered' => $outlierFiltered,
                'recommended_model' => $forecast['recommended_model'],
                'recommendation_reason' => $forecast['recommendation_reason'],
                'forecast_results' => $forecast,
                'summary_metrics' => $summary,
            ]);

            $now = now();
            $insertPayload = array_map(fn($row) => [
                'csv_history_id' => $history->id,
                'user_id' => $userId,
                'transaction_date' => $row['transaction_date'],
                'type' => $row['type'],
                'original_amount' => $row['original_amount'],
                'original_currency' => $row['original_currency'],
                'converted_amount' => $row['converted_amount'],
                'category' => $row['category'],
                'description' => $row['description'],
                'is_outlier' => $row['is_outlier'],
                'raw_row' => json_encode($row['raw_row']),
                'created_at' => $now,
                'updated_at' => $now,
            ], $allTransactions);

            foreach (array_chunk($insertPayload, 500) as $chunk) {
                Transaction::insert($chunk);
            }

            return $history;
        });
    }

    private function recalculateHistoryMetrics(CsvHistory $csvHistory): void
    {
        $rows = $csvHistory->transactions()->get()->map(fn(Transaction $t) => [
            'transaction_date' => $t->transaction_date->format('Y-m-d'),
            'type' => $t->type,
            'converted_amount' => $t->converted_amount,
            'category' => $t->category,
            'is_outlier' => $t->is_outlier,
        ])->toArray();

        $forecastRows = $csvHistory->outlier_filtered
            ? array_values(array_filter($rows, fn($r) => !$r['is_outlier']))
            : $rows;

        $forecast = $this->forecastingService->analyzeAndForecast($forecastRows, 7);
        $summary = $this->buildSummaryMetrics($rows);

        $csvHistory->update([
            'recommended_model' => $forecast['recommended_model'],
            'recommendation_reason' => $forecast['recommendation_reason'],
            'forecast_results' => $forecast,
            'summary_metrics' => $summary,
        ]);
    }

    private function buildSummaryMetrics(array $rows): array
    {
        $totalIncome = 0.0;
        $totalExpense = 0.0;
        $outlierCount = 0;
        $categoryTotals = [];

        foreach ($rows as $r) {
            $amt = (float) $r['converted_amount'];
            if ($r['type'] === 'income') {
                $totalIncome += $amt;
            } else {
                $totalExpense += $amt;
                $cat = $r['category'] ?? 'Umum';
                $categoryTotals[$cat] = ($categoryTotals[$cat] ?? 0.0) + $amt;
            }
            if (!empty($r['is_outlier'])) {
                $outlierCount++;
            }
        }

        arsort($categoryTotals);
        $topCategory = array_key_first($categoryTotals) ?? '-';

        return [
            'total_income' => round($totalIncome, 2),
            'total_expense' => round($totalExpense, 2),
            'net_cashflow' => round($totalIncome - $totalExpense, 2),
            'transaction_count' => count($rows),
            'outlier_count' => $outlierCount,
            'top_expense_category' => $topCategory,
        ];
    }
}
