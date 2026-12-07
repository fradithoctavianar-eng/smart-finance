<?php

namespace App\Http\Controllers;

use App\Models\FinancialDataset;
use App\Services\AdaptabilityEngineService;
use App\Services\CurrencyService;
use App\Services\ExcelToCsvConverter;
use App\Services\FinancialReportAndForecastService;
use App\Services\OptimizationEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DatasetController extends Controller
{
    public function index(Request $request, CurrencyService $currencyService)
    {
        $user = $request->user();
        $currency = $user->currency;
        $rateFromIdr = $currencyService->getRate('IDR', $currency);

        $histories = [];
        if (Schema::hasTable('financial_datasets')) {
            $histories = FinancialDataset::where('user_id', $user->id)
                ->latest()
                ->get(['id', 'title', 'original_filename', 'base_currency', 'sheets_detected', 'available_months', 'cleaning_stats', 'created_at']);
        }

        return view('dashboard', [
            'user' => $user,
            'preferredCurrency' => $currency,
            'rateFromIdr' => $rateFromIdr,
            'histories' => $histories,
        ]);
    }

    public function previewUpload(Request $request, FinancialReportAndForecastService $service)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:15360',
        ]);

        try {
            $file = $request->file('file');
            $parsed = ExcelToCsvConverter::parseUploadedFile($file);

            if (empty($parsed['rows'])) {
                return response()->json([
                    'message' => 'File kosong atau tidak memiliki baris data yang valid.',
                ], 422);
            }

            $mapping = $service->autoDetectMapping($parsed['headers']);

            return response()->json([
                'filename' => $file->getClientOriginalName(),
                'headers' => $parsed['headers'],
                'sheets' => $parsed['sheets'],
                'total_raw_rows' => count($parsed['rows']),
                'sample_rows' => array_slice($parsed['rows'], 0, 8),
                'all_rows' => $parsed['rows'],
                'suggested_mapping' => $mapping,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Gagal membaca file: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function analyzeAndSave(Request $request, FinancialReportAndForecastService $service)
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:180',
            'original_filename' => 'required|string|max:255',
            'base_currency' => 'nullable|string|in:IDR,USD,EUR,SGD,MYR,JPY',
            'sheets' => 'nullable|array',
            'mapping' => 'required|array',
            'remove_outliers' => 'nullable|boolean',
            'rows' => 'required|array|min:1',
        ]);

        $removeOutliers = (bool) ($validated['remove_outliers'] ?? false);
        $result = $service->processDataset($validated['rows'], $validated['mapping'], $removeOutliers);

        if (empty($result['cleaned_rows'])) {
            return response()->json([
                'message' => 'Tidak ada baris transaksi valid setelah pembersihan data. Periksa kembali pemetaan kolom Nominal & Tanggal.',
            ], 422);
        }

        $title = trim((string) ($validated['title'] ?? ''));
        if ($title === '') {
            $title = pathinfo($validated['original_filename'], PATHINFO_FILENAME);
        }

        $datasetId = null;
        if (Schema::hasTable('financial_datasets')) {
            $record = FinancialDataset::create([
                'user_id' => $request->user()->id,
                'title' => $title,
                'original_filename' => $validated['original_filename'],
                'base_currency' => strtoupper($validated['base_currency'] ?? 'IDR'),
                'sheets_detected' => $validated['sheets'] ?? ['Sheet1'],
                'column_mapping' => $validated['mapping'],
                'cleaning_stats' => $result['cleaning_stats'],
                'available_months' => $result['available_months'],
                'cleaned_rows_json' => $result['cleaned_rows'],
                'report_by_period_json' => $result['report_by_period'],
                'forecast_by_period_json' => $result['forecast_by_period'],
            ]);
            $datasetId = $record->id;
        }

        return response()->json([
            'id' => $datasetId,
            'title' => $title,
            'original_filename' => $validated['original_filename'],
            'base_currency' => strtoupper($validated['base_currency'] ?? 'IDR'),
            'sheets_detected' => $validated['sheets'] ?? ['Sheet1'],
            'cleaning_stats' => $result['cleaning_stats'],
            'available_months' => $result['available_months'],
            'cleaned_rows' => $result['cleaned_rows'],
            'report_by_period' => $result['report_by_period'],
            'forecast_by_period' => $result['forecast_by_period'],
        ]);
    }

    /**
     * Simulasi Real-Time untuk Personal Finance Intelligence System:
     * Menghitung ulang Prediction, Optimization, & Adaptability saat user mengganti
     * model prediksi di dropdown, skenario adaptasi (Optimistis/Normal/Pesimistis), atau target tabungan.
     */
    public function simulateDecisionSupport(
        Request $request,
        FinancialReportAndForecastService $service,
        AdaptabilityEngineService $adaptService,
        OptimizationEngineService $optService
    ) {
        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'adapt_scenario' => 'nullable|string|in:auto,optimistic,normal,pessimistic',
            'shock_type' => 'nullable|string|in:none,income_drop_25,inflation_spike_20,emergency_shock,stagflation_crisis,custom',
            'custom_inc_delta' => 'nullable|numeric|min:-90|max:200',
            'custom_exp_delta' => 'nullable|numeric|min:-90|max:200',
            'emergency_cost' => 'nullable|numeric|min:0',
            'opt_strategy' => 'nullable|string|in:balanced,aggressive_saving,business_growth',
            'target_savings_pct' => 'nullable|numeric|min:0|max:80',
            'target_goal_nominal' => 'nullable|numeric|min:0',
            'what_if_cuts' => 'nullable|array',
            'selected_model_key' => 'nullable|string',
        ]);

        $adaptScenario = $validated['adapt_scenario'] ?? 'auto';
        $shockType = $validated['shock_type'] ?? 'none';
        $customIncDelta = (float) ($validated['custom_inc_delta'] ?? 0);
        $customExpDelta = (float) ($validated['custom_exp_delta'] ?? 0);
        $emergencyCost = (float) ($validated['emergency_cost'] ?? 0);
        $optStrategy = $validated['opt_strategy'] ?? 'balanced';
        $targetSavingsPct = (float) ($validated['target_savings_pct'] ?? 20);
        $targetGoalNominal = (float) ($validated['target_goal_nominal'] ?? 5000000);
        $whatIfCuts = $validated['what_if_cuts'] ?? [];

        $intelligence = $service->buildDecisionIntelligence(
            rows: $validated['rows'],
            adaptScenario: $adaptScenario,
            optStrategy: $optStrategy,
            targetSavingsPct: $targetSavingsPct,
            shockType: $shockType,
            customIncDelta: $customIncDelta,
            customExpDelta: $customExpDelta,
            emergencyCost: $emergencyCost,
            whatIfCuts: $whatIfCuts,
            targetGoalNominal: $targetGoalNominal
        );

        $selectedModelKey = $validated['selected_model_key'] ?? $intelligence['recommended_key'];
        if (isset($intelligence['models'][$selectedModelKey])) {
            $chosenModel = $intelligence['models'][$selectedModelKey];
            $projIncome = array_sum($chosenModel['income_predictions'] ?? []);
            $projExpense = array_sum($chosenModel['predictions'] ?? []);
            $histInc = max((float) ($intelligence['historical_total_income'] ?? 1), 1.0);
            $recModel = $intelligence['models'][$intelligence['recommended_key']] ?? $chosenModel;
            $recExp = max(array_sum($recModel['predictions'] ?? []), 1.0);
            $expAdjustRatio = $projExpense > 0 ? ($projExpense / $recExp) : 1.0;

            $adjustedOutflows = [];
            foreach (($intelligence['category_outflows_base'] ?? []) as $cat => $val) {
                $adjustedOutflows[$cat] = round((float) $val * $expAdjustRatio, 2);
            }
            $activeDays = max(count($intelligence['historical_dates'] ?? []), 1);

            $intelligence['optimization'] = $optService->optimize(
                projectedIncome: $projIncome > 0 ? $projIncome : $histInc,
                categoryOutflows: $adjustedOutflows,
                targetSavingsPct: $targetSavingsPct,
                strategy: $optStrategy,
                adaptability: $intelligence['adaptability'],
                whatIfCuts: $whatIfCuts,
                targetGoalNominal: $targetGoalNominal,
                activeDays: $activeDays
            );
        }

        return response()->json($intelligence);
    }

    public function listHistory(Request $request)
    {
        if (!Schema::hasTable('financial_datasets')) {
            return response()->json([]);
        }

        $items = FinancialDataset::where('user_id', $request->user()->id)
            ->latest()
            ->get(['id', 'title', 'original_filename', 'base_currency', 'sheets_detected', 'available_months', 'cleaning_stats', 'created_at']);

        return response()->json($items);
    }

    public function show(Request $request, int $id)
    {
        $record = FinancialDataset::where('user_id', $request->user()->id)->findOrFail($id);

        return response()->json([
            'id' => $record->id,
            'title' => $record->title,
            'original_filename' => $record->original_filename,
            'base_currency' => $record->base_currency,
            'sheets_detected' => $record->sheets_detected ?? [],
            'cleaning_stats' => $record->cleaning_stats ?? [],
            'available_months' => $record->available_months ?? [],
            'cleaned_rows' => $record->cleaned_rows_json ?? [],
            'report_by_period' => $record->report_by_period_json ?? [],
            'forecast_by_period' => $record->forecast_by_period_json ?? [],
            'created_at' => $record->created_at?->toIso8601String(),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $record = FinancialDataset::where('user_id', $request->user()->id)->findOrFail($id);
        $record->delete();

        return response()->json(['message' => 'Riwayat berhasil dihapus.']);
    }

    /**
     * Menambahkan transaksi baru (Input Manual, Hasil Scan Screenshot/PDF, atau File Excel/CSV tambahan)
     * ke dalam dataset riwayat yang sudah tersimpan tanpa menimpa data lama.
     */
    public function appendTransactions(Request $request, int $id, FinancialReportAndForecastService $service)
    {
        $record = FinancialDataset::where('user_id', $request->user()->id)->findOrFail($id);

        $validated = $request->validate([
            'rows' => 'required|array|min:1',
            'mapping' => 'nullable|array',
            'deduplicate' => 'nullable|boolean',
            'remove_outliers' => 'nullable|boolean',
            'source_label' => 'nullable|string|max:120',
            'opening_balance' => 'nullable|numeric',
            'month_openings' => 'nullable|array',
            'month_openings.*' => 'numeric',
        ]);

        $deduplicate = (bool) ($validated['deduplicate'] ?? true);
        $removeOutliers = (bool) ($validated['remove_outliers'] ?? false);
        $existingRows = is_array($record->cleaned_rows_json) ? $record->cleaned_rows_json : [];
        $prevStats = is_array($record->cleaning_stats) ? $record->cleaning_stats : [];
        $openingBalance = (float) ($prevStats['opening_balance'] ?? 0.0);

        // Saat data yang digabung lebih lama dari isi laporan (mis. PDF mutasi bulan sebelumnya),
        // klien mengirim saldo awal periode paling awal agar saldo berjalan tiap bulan tetap benar.
        if (isset($validated['opening_balance'])) {
            $openingBalance = (float) $validated['opening_balance'];
        }

        // Tanpa mapping dari klien (mis. file Excel/CSV tambahan atau input manual), pakai pemetaan kolom
        // yang tersimpan di laporan ini (termasuk arti Debit/Kredit & kolom Proyek). Kolom yang tidak
        // ada di file baru dilengkapi deteksi otomatis.
        $appendMapping = $validated['mapping'] ?? null;
        if (empty($appendMapping) && is_array($record->column_mapping) && !empty($record->column_mapping)) {
            $firstRow = reset($validated['rows']);
            if (is_array($firstRow)) {
                $keys = array_map('strval', array_keys($firstRow));
                $stored = $record->column_mapping;
                $auto = $service->autoDetectMapping($keys);
                $merged = ['debit_meaning' => $stored['debit_meaning'] ?? 'expense'];
                foreach (['date', 'description', 'category', 'type', 'amount', 'channel'] as $field) {
                    $col = (string) ($stored[$field] ?? '');
                    $merged[$field] = ($col !== '' && in_array($col, $keys, true)) ? $col : ($auto[$field] ?? '');
                }
                if ($merged['date'] !== '') {
                    $appendMapping = $merged;
                }
            }
        }

        // Saldo awal per bulan yang sudah tersimpan + yang dikirim klien (mis. "SALDO AWAL" di PDF mutasi bank).
        $monthOpenings = array_merge(
            is_array($prevStats['month_openings'] ?? null) ? $prevStats['month_openings'] : [],
            is_array($validated['month_openings'] ?? null) ? $validated['month_openings'] : []
        );

        $rebuilt = $service->appendAndRebuildDataset(
            existingCleanedRows: $existingRows,
            newRawRows: $validated['rows'],
            mapping: $appendMapping,
            deduplicate: $deduplicate,
            removeOutliers: $removeOutliers,
            openingBalance: $openingBalance,
            monthOpenings: $monthOpenings
        );

        if ($rebuilt['added_count'] === 0 && empty($existingRows)) {
            return response()->json([
                'message' => 'Tidak ada transaksi baru yang valid untuk ditambahkan. Periksa nominal dan tanggal transaksi.',
            ], 422);
        }

        $mergedSheets = array_values(array_unique(array_merge(
            is_array($record->sheets_detected) ? $record->sheets_detected : [],
            $rebuilt['sheets_detected'] ?? []
        )));

        $updatedStats = [
            'raw_count' => ((int) ($prevStats['raw_count'] ?? count($existingRows))) + count($validated['rows']),
            'valid_count' => $rebuilt['cleaning_stats']['valid_count'],
            'removed_empty' => ((int) ($prevStats['removed_empty'] ?? 0)) + ($rebuilt['cleaning_stats']['removed_empty'] ?? 0),
            'removed_duplicates' => ((int) ($prevStats['removed_duplicates'] ?? 0)) + ($rebuilt['skipped_duplicates'] ?? 0),
            'removed_outliers' => $rebuilt['cleaning_stats']['removed_outliers'] ?? 0,
            'opening_balance' => $rebuilt['cleaning_stats']['opening_balance'] ?? $openingBalance,
            'month_openings' => $rebuilt['cleaning_stats']['month_openings'] ?? $monthOpenings,
        ];

        $record->update([
            'sheets_detected' => $mergedSheets,
            'cleaning_stats' => $updatedStats,
            'available_months' => $rebuilt['available_months'],
            'cleaned_rows_json' => $rebuilt['cleaned_rows'],
            'report_by_period_json' => $rebuilt['report_by_period'],
            'forecast_by_period_json' => $rebuilt['forecast_by_period'],
        ]);

        return response()->json([
            'message' => $rebuilt['added_count'] > 0
                ? "Berhasil menambahkan {$rebuilt['added_count']} transaksi baru ke laporan."
                : 'Semua transaksi pada unggahan tambahan sudah ada di laporan (duplikat dilewati).',
            'added_count' => $rebuilt['added_count'],
            'skipped_duplicates' => $rebuilt['skipped_duplicates'],
            'dataset' => [
                'id' => $record->id,
                'title' => $record->title,
                'original_filename' => $record->original_filename,
                'base_currency' => $record->base_currency,
                'sheets_detected' => $mergedSheets,
                'cleaning_stats' => $updatedStats,
                'available_months' => $rebuilt['available_months'],
                'cleaned_rows' => $rebuilt['cleaned_rows'],
                'report_by_period' => $rebuilt['report_by_period'],
                'forecast_by_period' => $rebuilt['forecast_by_period'],
                'created_at' => $record->created_at?->toIso8601String(),
            ],
        ]);
    }

}
