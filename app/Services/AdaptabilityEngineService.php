<?php

namespace App\Services;

class AdaptabilityEngineService
{
    /**
     * Slide 17 & 18: Adaptability Engine (Optimistis, Normal, Pesimistis, & Simulasi Masalah di Kemudian Hari).
     */
    public function evaluate(
        array $dailySeries,
        string $scenario = 'auto',
        string $shockType = 'none',
        float $customIncomeDeltaPct = 0.0,
        float $customExpenseDeltaPct = 0.0,
        float $emergencyCost = 0.0
    ): array {
        $n = count($dailySeries);
        $inflows = array_column($dailySeries, 'income');
        $outflows = array_column($dailySeries, 'expense');

        $driftScore = 0.0;
        $driftLevel = 'Pola Stabil';

        if ($n >= 6) {
            $splitIdx = (int) floor($n * 0.65);
            $baseline = array_slice($dailySeries, 0, $splitIdx);
            $recent = array_slice($dailySeries, $splitIdx);

            $baseVol = array_map(fn($d) => abs((float) $d['income']) + abs((float) $d['expense']), $baseline);
            $recVol = array_map(fn($d) => abs((float) $d['income']) + abs((float) $d['expense']), $recent);

            $baseMean = array_sum($baseVol) / max(count($baseVol), 1);
            $recMean = array_sum($recVol) / max(count($recVol), 1);
            $baseStd = $this->stdDev($baseVol, $baseMean);

            $zShift = abs($recMean - $baseMean) / max($baseStd, 1.0);
            $driftScore = round(min($zShift / 3.0, 1.0) * 100, 1);

            if ($driftScore >= 55) {
                $driftLevel = 'Pergeseran Tinggi (Concept Drift)';
            } elseif ($driftScore >= 25) {
                $driftLevel = 'Adaptasi Moderat';
            }
        }

        $resolvedScenario = $scenario;
        if ($scenario === 'auto') {
            $totalIn = array_sum($inflows);
            $totalOut = array_sum($outflows);
            $netRatio = $totalIn > 0 ? (($totalIn - $totalOut) / $totalIn) : 0.0;

            if ($shockType !== 'none') {
                $resolvedScenario = 'pessimistic';
            } elseif ($netRatio >= 0.20 && $driftScore < 60) {
                $resolvedScenario = 'optimistic';
            } elseif ($netRatio < 0.05 || $driftScore >= 60) {
                $resolvedScenario = 'pessimistic';
            } else {
                $resolvedScenario = 'normal';
            }
        }

        $scenarioMeta = match ($resolvedScenario) {
            'optimistic' => [
                'label' => 'Optimistis',
                'badge_tone' => 'emerald',
                'lambda' => 0.85,
                'income_multiplier' => 1.12,
                'expense_multiplier' => 0.95,
                'suggested_savings_pct' => 25,
                'action_rule' => 'Sesuaikan strategi dengan kondisi yang lebih baik: tingkatkan alokasi tabungan & modal usaha produktif.',
            ],
            'pessimistic' => [
                'label' => 'Pesimistis',
                'badge_tone' => 'rose',
                'lambda' => 0.78,
                'income_multiplier' => 0.85,
                'expense_multiplier' => 1.15,
                'suggested_savings_pct' => 10,
                'action_rule' => 'Prioritaskan kebutuhan pokok saat pendapatan menurun atau biaya meningkat; pangkas pengeluaran elastis (jajan/hiburan).',
            ],
            default => [
                'label' => 'Normal',
                'badge_tone' => 'slate',
                'lambda' => 0.92,
                'income_multiplier' => 1.00,
                'expense_multiplier' => 1.00,
                'suggested_savings_pct' => 20,
                'action_rule' => 'Pantau anggaran secara berkala dan pertahankan target tabungan standar (patokan 50/30/20).',
            ],
        };

        $shockPresets = [
            'none' => [
                'label' => 'Normal (Tanpa Gangguan Eksternal)',
                'inc_delta' => 0.0,
                'exp_delta' => 0.0,
                'emergency' => 0.0,
                'severity' => 'low',
                'description' => 'Arus kas berjalan sesuai tren historis tanpa guncangan tak terduga.',
                'mitigation' => 'Pertahankan disiplin menabung otomatis dan pantau rasio kebutuhan pokok (maksimal 50%).',
            ],
            'income_drop_25' => [
                'label' => 'Pendapatan Turun -25% (Omzet / Order Sepi)',
                'inc_delta' => -25.0,
                'exp_delta' => 0.0,
                'emergency' => 0.0,
                'severity' => 'high',
                'description' => 'Simulasi penurunan pemasukan sebesar 25% di periode mendatang akibat sepinya permintaan atau pemotongan jam kerja.',
                'mitigation' => 'Bekukan pos Jajan hingga -60%, tahan ekspansi stok non-primer, dan fokuskan kas pada Kebutuhan Hidup & Kewajiban.',
            ],
            'inflation_spike_20' => [
                'label' => 'Biaya Kebutuhan Naik +20% (Inflasi / Harga Naik)',
                'inc_delta' => 0.0,
                'exp_delta' => 20.0,
                'emergency' => 0.0,
                'severity' => 'medium',
                'description' => 'Simulasi lonjakan harga kebutuhan pokok dan operasional sebesar 20% di bulan depan.',
                'mitigation' => 'Alihkan sebagian porsi Keinginan (30%) untuk menutup kenaikan biaya Kebutuhan (50%) tanpa mengorbankan seluruh tabungan.',
            ],
            'emergency_shock' => [
                'label' => 'Biaya Darurat Mendadak (+Rp1.500.000)',
                'inc_delta' => -5.0,
                'exp_delta' => 10.0,
                'emergency' => 1500000.0,
                'severity' => 'critical',
                'description' => 'Simulasi munculnya pengeluaran darurat tak terduga sebesar Rp1.500.000 (servis perangkat / kesehatan).',
                'mitigation' => 'Aktifkan mode survival: gunakan cadangan dana darurat dan pangkas pengeluaran non-esensial selama 2 minggu.',
            ],
            'stagflation_crisis' => [
                'label' => 'Krisis Ganda: Pemasukan -20% & Biaya +15%',
                'inc_delta' => -20.0,
                'exp_delta' => 15.0,
                'emergency' => 500000.0,
                'severity' => 'critical',
                'description' => 'Skenario stress test terburuk: pendapatan menyusut bersamaan dengan naiknya biaya hidup.',
                'mitigation' => 'Restrukturisasi anggaran darurat: amankan kebutuhan pokok minimum dan tunda pengeluaran non-prioritas.',
            ],
            'custom' => [
                'label' => 'Simulasi Kustom (Parameter Manual)',
                'inc_delta' => $customIncomeDeltaPct,
                'exp_delta' => $customExpenseDeltaPct,
                'emergency' => $emergencyCost,
                'severity' => ($customIncomeDeltaPct < -10 || $customExpenseDeltaPct > 10 || $emergencyCost > 0) ? 'high' : 'medium',
                'description' => 'Simulasi parameter guncangan masa depan yang diatur manual oleh pengguna.',
                'mitigation' => 'Sesuaikan batas belanja harian aman dan tingkatkan rasio efisiensi pos elastis.',
            ],
        ];

        $activeShock = $shockPresets[$shockType] ?? $shockPresets['none'];
        $effIncDelta = ($shockType === 'custom') ? $customIncomeDeltaPct : $activeShock['inc_delta'];
        $effExpDelta = ($shockType === 'custom') ? $customExpenseDeltaPct : $activeShock['exp_delta'];
        $effEmergency = ($shockType === 'custom') ? max(0.0, $emergencyCost) : $activeShock['emergency'];

        $finalIncomeMultiplier = round(max(0.1, $scenarioMeta['income_multiplier'] * (1 + ($effIncDelta / 100))), 4);
        $finalExpenseMultiplier = round(max(0.1, $scenarioMeta['expense_multiplier'] * (1 + ($effExpDelta / 100))), 4);

        $lambda = $scenarioMeta['lambda'];
        $weights = [];
        for ($i = 0; $i < max($n, 1); $i++) {
            $age = max($n - 1, 0) - $i;
            $weights[] = round(pow($lambda, $age), 4);
        }

        $totalIn = max(array_sum($inflows), 1.0);
        $totalOut = array_sum($outflows);
        $scenarioMatrix = [];
        foreach (['optimistic' => 'Optimistis', 'normal' => 'Normal', 'pessimistic' => 'Pesimistis'] as $sKey => $sName) {
            $mInc = match ($sKey) {
                'optimistic' => 1.12,
                'pessimistic' => 0.85,
                default => 1.00,
            } * (1 + ($effIncDelta / 100));
            $mExp = match ($sKey) {
                'optimistic' => 0.95,
                'pessimistic' => 1.15,
                default => 1.00,
            } * (1 + ($effExpDelta / 100));

            $simInc = round($totalIn * $mInc, 2);
            $simExp = round(($totalOut * $mExp) + $effEmergency, 2);
            $simNet = round($simInc - $simExp, 2);
            $simRate = $simInc > 0 ? round(($simNet / $simInc) * 100, 1) : 0.0;

            $scenarioMatrix[] = [
                'key' => $sKey,
                'label' => $sName,
                'projected_income' => $simInc,
                'projected_expense' => $simExp,
                'projected_net' => $simNet,
                'savings_rate_pct' => $simRate,
                'status' => $simNet >= 0 ? 'Aman / Surplus' : 'Defisit / Perlu Mitigasi',
            ];
        }

        return [
            'selected_mode' => $scenario,
            'resolved_scenario' => $resolvedScenario,
            'scenario_label' => $scenarioMeta['label'],
            'badge_tone' => $scenarioMeta['badge_tone'],
            'decay_lambda' => $lambda,
            'drift_score' => $driftScore,
            'drift_level' => $driftLevel,
            'income_multiplier' => $finalIncomeMultiplier,
            'expense_multiplier' => $finalExpenseMultiplier,
            'shock_type' => $shockType,
            'shock_label' => $activeShock['label'],
            'shock_severity' => $activeShock['severity'],
            'shock_description' => $activeShock['description'],
            'shock_mitigation' => $activeShock['mitigation'],
            'income_delta_pct' => $effIncDelta,
            'expense_delta_pct' => $effExpDelta,
            'emergency_cost' => round($effEmergency, 2),
            'suggested_savings_pct' => $scenarioMeta['suggested_savings_pct'],
            'action_rule' => $scenarioMeta['action_rule'],
            'scenario_matrix' => $scenarioMatrix,
            'weights' => $weights,
        ];
    }

    private function stdDev(array $values, float $mean): float
    {
        $count = count($values);
        if ($count <= 1) return 1.0;
        $sumSq = 0.0;
        foreach ($values as $v) {
            $sumSq += pow($v - $mean, 2);
        }
        return sqrt($sumSq / ($count - 1));
    }
}
