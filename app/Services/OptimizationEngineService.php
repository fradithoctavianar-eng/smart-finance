<?php

namespace App\Services;

class OptimizationEngineService
{
    public function optimize(
        float $projectedIncome,
        array $categoryOutflows,
        float $targetSavingsPct = 20.0,
        string $strategy = 'balanced',
        array $adaptability = [],
        array $whatIfCuts = [],
        float $targetGoalNominal = 5000000.0,
        int $activeDays = 30
    ): array {
        $incMult = (float) ($adaptability['income_multiplier'] ?? 1.0);
        $expMult = (float) ($adaptability['expense_multiplier'] ?? 1.0);
        $emergencyCost = (float) ($adaptability['emergency_cost'] ?? 0.0);
        $scenarioLabel = (string) ($adaptability['scenario_label'] ?? 'Normal');
        $shockLabel = (string) ($adaptability['shock_label'] ?? 'Normal');

        $adjustedIncome = round(max($projectedIncome * $incMult, 0), 2);
        $totalHistoricalOutflow = array_sum($categoryOutflows);

        if ($adjustedIncome <= 0) {
            $adjustedIncome = max($totalHistoricalOutflow, 1.0);
        }

        $rules = match ($strategy) {
            'aggressive_saving' => [
                'Kebutuhan'   => 0.88,
                'Modal Usaha' => 0.95,
                'Jajan'       => 0.50,
                'default'     => 0.70,
            ],
            'business_growth' => [
                'Kebutuhan'   => 0.92,
                'Modal Usaha' => 1.12,
                'Jajan'       => 0.65,
                'default'     => 0.80,
            ],
            default => [
                'Kebutuhan'   => 0.95,
                'Modal Usaha' => 1.00,
                'Jajan'       => 0.75,
                'default'     => 0.85,
            ],
        };

        $targetSavingsAmount = round($adjustedIncome * ($targetSavingsPct / 100), 2);
        $maxSpendBudget = max(0.0, $adjustedIncome - $targetSavingsAmount - $emergencyCost);

        $allocations = [];
        $totalOptimalSpend = 0.0;
        $totalScenarioBaselineSpend = 0.0;

        foreach ($categoryOutflows as $category => $rawSpend) {
            $rawVal = (float) $rawSpend;
            $baselineSpend = round($rawVal * $expMult, 2);
            $totalScenarioBaselineSpend += $baselineSpend;

            $hasCustomCut = array_key_exists($category, $whatIfCuts) && $whatIfCuts[$category] !== null;
            if ($hasCustomCut) {
                $cutPct = max(0.0, min(80.0, (float) $whatIfCuts[$category]));
                $factor = round(1.0 - ($cutPct / 100.0), 4);
                $optimalSpend = round($baselineSpend * $factor, 2);
            } else {
                $factor = $rules[$category] ?? $rules['default'];
                $cutPct = round(max(0.0, (1.0 - $factor) * 100), 1);
                $optimalSpend = round($baselineSpend * $factor, 2);
            }

            $bucket = $this->classifyBucket($category);
            $priority = match ($bucket) {
                'needs' => 'Kebutuhan Hidup & Kewajiban (50%)',
                'wants' => 'Keinginan / Elastis (30%)',
                default => 'Modal Usaha / Produktif',
            };

            $allocations[] = [
                'category' => $category,
                'bucket' => $bucket,
                'priority' => $priority,
                'historical_spend' => round($rawVal, 2),
                'scenario_baseline' => $baselineSpend,
                'optimal_spend' => $optimalSpend,
                'cut_pct' => $cutPct,
                'is_manual_whatif' => $hasCustomCut,
                'adjustment' => round($optimalSpend - $baselineSpend, 2),
                'share_of_income_pct' => $adjustedIncome > 0 ? round(($optimalSpend / $adjustedIncome) * 100, 1) : 0.0,
            ];
            $totalOptimalSpend += $optimalSpend;
        }

        if ($totalOptimalSpend > $maxSpendBudget && $totalOptimalSpend > 0) {
            $excess = $totalOptimalSpend - $maxSpendBudget;
            foreach ($allocations as &$item) {
                if (!$item['is_manual_whatif'] && $item['bucket'] === 'wants' && $item['optimal_spend'] > 0 && $excess > 0) {
                    $cut = min($excess, $item['optimal_spend'] * 0.65);
                    $item['optimal_spend'] = round($item['optimal_spend'] - $cut, 2);
                    $item['adjustment'] = round($item['optimal_spend'] - $item['scenario_baseline'], 2);
                    $item['cut_pct'] = $item['scenario_baseline'] > 0
                        ? round(max(0.0, (1 - ($item['optimal_spend'] / $item['scenario_baseline'])) * 100), 1)
                        : 0.0;
                    $item['share_of_income_pct'] = $adjustedIncome > 0 ? round(($item['optimal_spend'] / $adjustedIncome) * 100, 1) : 0.0;
                    $totalOptimalSpend -= $cut;
                    $excess -= $cut;
                }
            }
            unset($item);
        }

        $totalOutflowWithEmergency = round($totalOptimalSpend + $emergencyCost, 2);
        $baselineOutflowWithEmergency = round($totalScenarioBaselineSpend + $emergencyCost, 2);

        $potentialSavings = round(max(0.0, $baselineOutflowWithEmergency - $totalOutflowWithEmergency), 2);
        $baselineSurplus = round($adjustedIncome - $baselineOutflowWithEmergency, 2);
        $projectedSurplus = round($adjustedIncome - $totalOutflowWithEmergency, 2);
        $shortfall = max(0.0, round($targetSavingsAmount - $projectedSurplus, 2));
        $isFeasible = $projectedSurplus >= ($targetSavingsAmount - 1);

        $needsTotal = 0.0;
        $wantsTotal = 0.0;
        $productiveTotal = 0.0;
        foreach ($allocations as $a) {
            if ($a['bucket'] === 'needs') $needsTotal += $a['optimal_spend'];
            elseif ($a['bucket'] === 'wants') $wantsTotal += $a['optimal_spend'];
            else $productiveTotal += $a['optimal_spend'];
        }
        $needsWithEmergency = $needsTotal + $emergencyCost;
        $needsPct = $adjustedIncome > 0 ? round(($needsWithEmergency / $adjustedIncome) * 100, 1) : 0.0;
        $wantsPct = $adjustedIncome > 0 ? round(($wantsTotal / $adjustedIncome) * 100, 1) : 0.0;
        $productivePct = $adjustedIncome > 0 ? round(($productiveTotal / $adjustedIncome) * 100, 1) : 0.0;
        $savingsActualPct = $adjustedIncome > 0 ? round((max(0.0, $projectedSurplus) / $adjustedIncome) * 100, 1) : 0.0;

        $safeDays = max($activeDays, 1);
        $scaleTo30Days = 30.0 / $safeDays;

        $monthlySavingCurrent = round(max(0.0, $baselineSurplus) * $scaleTo30Days, 2);
        $monthlySavingOptimized = round(max(0.0, $projectedSurplus) * $scaleTo30Days, 2);

        $goalNominal = max(0.0, $targetGoalNominal);
        $monthsCurrent = ($goalNominal > 0 && $monthlySavingCurrent > 0) ? ceil($goalNominal / $monthlySavingCurrent) : null;
        $monthsOptimized = ($goalNominal > 0 && $monthlySavingOptimized > 0) ? ceil($goalNominal / $monthlySavingOptimized) : null;

        $daysCurrent = ($goalNominal > 0 && $monthlySavingCurrent > 0) ? (int) ceil(($goalNominal / $monthlySavingCurrent) * 30) : null;
        $daysOptimized = ($goalNominal > 0 && $monthlySavingOptimized > 0) ? (int) ceil(($goalNominal / $monthlySavingOptimized) * 30) : null;

        $daysFaster = ($daysCurrent !== null && $daysOptimized !== null) ? max(0, $daysCurrent - $daysOptimized) : 0;
        $monthsFaster = ($monthsCurrent !== null && $monthsOptimized !== null) ? max(0, $monthsCurrent - $monthsOptimized) : 0;

        $safeDailySpendLimit = round(max(0.0, ($adjustedIncome - $targetSavingsAmount - $emergencyCost) / $safeDays), 2);
        $currentDailySpendAvg = round($totalOutflowWithEmergency / $safeDays, 2);

        $recommendations = $this->buildDecisionRecommendations(
            $adjustedIncome, $totalOutflowWithEmergency, $projectedSurplus,
            $targetSavingsAmount, $shortfall, $allocations,
            $scenarioLabel, $shockLabel, $strategy,
            $needsPct, $wantsPct, $savingsActualPct
        );

        return [
            'strategy' => $strategy,
            'scenario_label' => $scenarioLabel,
            'shock_label' => $shockLabel,
            'target_savings_pct' => $targetSavingsPct,
            'target_savings_amount' => $targetSavingsAmount,
            'projected_income' => $adjustedIncome,
            'historical_total_spend' => round($totalHistoricalOutflow, 2),
            'baseline_total_spend' => $baselineOutflowWithEmergency,
            'optimal_total_spend' => $totalOutflowWithEmergency,
            'emergency_cost' => round($emergencyCost, 2),
            'total_efficiency_gain' => $potentialSavings,
            'baseline_surplus' => $baselineSurplus,
            'projected_surplus' => $projectedSurplus,
            'potential_shortfall' => $shortfall,
            'is_feasible' => $isFeasible,
            'status_label' => $isFeasible ? 'Target Tabungan Tercapai (Optimal)' : 'Potensi Kekurangan Dana — Perlu Penyesuaian',
            'safe_daily_spend_limit' => $safeDailySpendLimit,
            'current_daily_spend_avg' => $currentDailySpendAvg,
            'goal_simulation' => [
                'target_nominal' => $goalNominal,
                'monthly_saving_current' => $monthlySavingCurrent,
                'monthly_saving_optimized' => $monthlySavingOptimized,
                'months_current' => $monthsCurrent,
                'months_optimized' => $monthsOptimized,
                'days_faster' => $daysFaster,
                'months_faster' => $monthsFaster,
            ],
            'rule_50_30_20' => [
                'needs_amount' => round($needsWithEmergency, 2),
                'needs_pct' => $needsPct,
                'needs_ok' => $needsPct <= 50.0,
                'wants_amount' => round($wantsTotal, 2),
                'wants_pct' => $wantsPct,
                'wants_ok' => $wantsPct <= 30.0,
                'productive_amount' => round($productiveTotal, 2),
                'productive_pct' => $productivePct,
                'savings_amount' => round(max(0.0, $projectedSurplus), 2),
                'savings_pct' => $savingsActualPct,
                'savings_ok' => $savingsActualPct >= $targetSavingsPct,
            ],
            'allocations' => $allocations,
            'decisions' => $recommendations,
        ];
    }

    private function classifyBucket(string $category): string
    {
        $lower = strtolower(trim($category));
        if (str_contains($lower, 'modal') || str_contains($lower, 'usaha') || str_contains($lower, 'invest')) {
            return 'productive';
        }
        if (
            str_contains($lower, 'jajan') || str_contains($lower, 'hiburan') ||
            str_contains($lower, 'keinginan') || str_contains($lower, 'kopi') ||
            str_contains($lower, 'game') || str_contains($lower, 'shopping')
        ) {
            return 'wants';
        }
        return 'needs';
    }

    private function buildDecisionRecommendations(
        float $income, float $optimalSpend, float $surplus,
        float $targetSavings, float $shortfall, array $allocations,
        string $scenarioLabel, string $shockLabel, string $strategy,
        float $needsPct, float $wantsPct, float $savingsActualPct
    ): array {
        $decisions = [];

        if ($surplus >= $targetSavings) {
            $decisions[] = [
                'type' => 'positive',
                'title' => 'Kemampuan Menabung Terpenuhi',
                'detail' => "Surplus proyeksi ({$savingsActualPct}% dari pemasukan) mencukupi target tabungan pada skenario {$scenarioLabel}. Sisihkan dana tabungan di awal periode.",
            ];
        } else {
            $decisions[] = [
                'type' => 'warning',
                'title' => 'Peringatan Potensi Kekurangan Dana',
                'detail' => "Surplus proyeksi masih di bawah target tabungan pada kondisi {$shockLabel}. Geser slider What-If untuk memangkas pos elastis atau turunkan target tabungan sementara.",
            ];
        }

        if ($needsPct > 50.0) {
            $decisions[] = [
                'type' => 'warning',
                'title' => "Rasio Kebutuhan ({$needsPct}%) Melebihi Patokan 50%",
                'detail' => 'Porsi kebutuhan pokok & biaya darurat melebihi setengah pemasukan. Evaluasi pengeluaran rutin atau tingkatkan arus pemasukan tambahan.',
            ];
        }

        foreach ($allocations as $a) {
            if ($a['adjustment'] < -1000) {
                $decisions[] = [
                    'type' => 'action',
                    'title' => "Efisiensi Pos {$a['category']} (-{$a['cut_pct']}%)",
                    'detail' => "Batasi belanja {$a['category']} maksimal ke pagu optimal agar rasio tabungan terjaga pada kondisi {$scenarioLabel}.",
                ];
            } elseif ($a['adjustment'] > 1000 && $a['bucket'] === 'productive') {
                $decisions[] = [
                    'type' => 'growth',
                    'title' => 'Ekspansi Perputaran Modal Usaha',
                    'detail' => 'Alokasi modal stok produktif ditingkatkan untuk memaksimalkan margin keuntungan bersih.',
                ];
            }
        }

        return array_slice($decisions, 0, 4);
    }
}
