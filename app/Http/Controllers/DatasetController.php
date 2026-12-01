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
}
