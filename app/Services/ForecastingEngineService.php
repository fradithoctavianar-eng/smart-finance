<?php

namespace App\Services;

use Carbon\Carbon;

class ForecastingEngineService
{
    /**
     * Menjalankan 4 model peramalan, melakukan backtesting (MAE, RMSE, MAPE),
     * dan otomatis memilih model terbaik untuk dataset user.
     */
    public function analyzeAndForecast(array $transactions, int $horizonDays = 7): array
    {
        $dailySeries = $this->aggregateDailyNetCashflow($transactions);
        $dates = array_keys($dailySeries);
        $values = array_values($dailySeries);
        $n = count($values);

        if ($n < 3) {
            $fallbackVal = $n > 0 ? array_sum($values) / $n : 0.0;
            $futureDates = $this->generateFutureDates($dates[count($dates) - 1] ?? date('Y-m-d'), $horizonDays);
            $flatForecast = array_fill(0, $horizonDays, round($fallbackVal, 2));

            return [
                'historical_dates' => $dates,
                'historical_values' => $values,
                'forecast_dates' => $futureDates,
                'recommended_model' => 'Weighted Moving Average (WMA)',
                'recommendation_reason' => 'Jumlah titik hari transaksi masih sedikit (< 3 hari), sehingga rata-rata bergerak terbobot paling aman untuk menghindari overfitting.',
                'models' => [
                    'Weighted Moving Average (WMA)' => [
                        'mae' => 0.0,
                        'rmse' => 0.0,
                        'mape' => 0.0,
                        'predictions' => $flatForecast,
                    ],
                ],
            ];
        }

        $testSize = max(1, min(5, (int) floor($n * 0.25)));
        $trainValues = array_slice($values, 0, $n - $testSize);
        $testValues = array_slice($values, $n - $testSize);

        $models = [
            'Calendar OLS Regression' => [
                'runner' => fn(array $series, int $steps) => $this->forecastCalendarOls($series, $steps),
                'reason' => 'Pola arus kas menunjukkan kecenderungan tren linear dan ritme kalender yang konsisten sehingga regresi OLS menghasilkan galat terendah.',
            ],
            'Holt-Winters Exponential Smoothing' => [
                'runner' => fn(array $series, int $steps) => $this->forecastHoltWinters($series, $steps),
                'reason' => 'Data memiliki perubahan level dan siklus musiman mingguan yang dinamis sehingga pemulusan eksponensial ganda/musiman paling akurat.',
            ],
            'Weighted Moving Average (WMA)' => [
                'runner' => fn(array $series, int $steps) => $this->forecastWeightedMovingAverage($series, $steps),
                'reason' => 'Fluktuasi transaksi jangka pendek cukup tinggi sehingga pembobotan pada transaksi terbaru memberikan estimasi paling stabil.',
            ],
            'Polynomial Trend (Degree 2)' => [
                'runner' => fn(array $series, int $steps) => $this->forecastPolynomialDegree2($series, $steps),
                'reason' => 'Arus kas membentuk kurva akselerasi/perlambatan non-linear yang paling pas dipetakan oleh regresi polinomial.',
            ],
        ];

        $evaluatedModels = [];
        $bestModelName = null;
        $bestRmse = INF;
        $bestReason = '';

        foreach ($models as $name => $meta) {
            $testPreds = ($meta['runner'])($trainValues, $testSize);
            $metrics = $this->calculateMetrics($testValues, $testPreds);
            $futurePreds = ($meta['runner'])($values, $horizonDays);

            $evaluatedModels[$name] = [
                'mae' => $metrics['mae'],
                'rmse' => $metrics['rmse'],
                'mape' => $metrics['mape'],
                'predictions' => array_map(fn($v) => round($v, 2), $futurePreds),
            ];

            if ($metrics['rmse'] < $bestRmse) {
                $bestRmse = $metrics['rmse'];
                $bestModelName = $name;
                $bestReason = $meta['reason'];
            }
        }

        $lastDate = $dates[$n - 1];
        $futureDates = $this->generateFutureDates($lastDate, $horizonDays);

        return [
            'historical_dates' => $dates,
            'historical_values' => array_map(fn($v) => round($v, 2), $values),
            'forecast_dates' => $futureDates,
            'recommended_model' => $bestModelName,
            'recommendation_reason' => $bestReason,
            'models' => $evaluatedModels,
        ];
    }

    private function aggregateDailyNetCashflow(array $transactions): array
    {
        $daily = [];
        foreach ($transactions as $trx) {
            $date = $trx['transaction_date'];
            if (!isset($daily[$date])) {
                $daily[$date] = 0.0;
            }
            $signed = ($trx['type'] === 'income')
                ? (float) $trx['converted_amount']
                : -(float) $trx['converted_amount'];
            $daily[$date] += $signed;
        }
        ksort($daily);
        return $daily;
    }

    private function generateFutureDates(string $lastDate, int $horizonDays): array
    {
        $base = Carbon::parse($lastDate);
        $dates = [];
        for ($i = 1; $i <= $horizonDays; $i++) {
            $dates[] = $base->copy()->addDays($i)->format('Y-m-d');
        }
        return $dates;
    }

    /**
     * Model 1: Calendar OLS Regression (Linear Trend + 7-day Calendar Residual Adjustment)
     */
    private function forecastCalendarOls(array $y, int $steps): array
    {
        $n = count($y);
        $sumX = 0.0;
        $sumY = 0.0;
        $sumXY = 0.0;
        $sumX2 = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $sumX += $i;
            $sumY += $y[$i];
            $sumXY += $i * $y[$i];
            $sumX2 += $i * $i;
        }

        $denom = ($n * $sumX2) - ($sumX * $sumX);
        $slope = $denom != 0.0 ? (($n * $sumXY) - ($sumX * $sumY)) / $denom : 0.0;
        $intercept = ($sumY - ($slope * $sumX)) / $n;

        // Efek kalender mingguan (mod 7)
        $dayOffsets = array_fill(0, 7, 0.0);
        $dayCounts = array_fill(0, 7, 0);
        for ($i = 0; $i < $n; $i++) {
            $trend = $intercept + $slope * $i;
            $bucket = $i % 7;
            $dayOffsets[$bucket] += ($y[$i] - $trend);
            $dayCounts[$bucket]++;
        }
        for ($b = 0; $b < 7; $b++) {
            $dayOffsets[$b] = $dayCounts[$b] > 0 ? ($dayOffsets[$b] / $dayCounts[$b]) * 0.5 : 0.0;
        }

        $preds = [];
        for ($s = 0; $s < $steps; $s++) {
            $idx = $n + $s;
            $preds[] = $intercept + ($slope * $idx) + $dayOffsets[$idx % 7];
        }
        return $preds;
    }

    /**
     * Model 2: Holt-Winters Exponential Smoothing (Holt Linear + Seasonal Dampening)
     */
    private function forecastHoltWinters(array $y, int $steps): array
    {
        $n = count($y);
        $alpha = 0.45;
        $beta = 0.20;

        $level = $y[0];
        $trend = $n > 1 ? ($y[1] - $y[0]) : 0.0;

        for ($i = 1; $i < $n; $i++) {
            $prevLevel = $level;
            $level = $alpha * $y[$i] + (1 - $alpha) * ($level + $trend);
            $trend = $beta * ($level - $prevLevel) + (1 - $beta) * $trend;
        }

        $preds = [];
        for ($s = 1; $s <= $steps; $s++) {
            $preds[] = $level + ($s * $trend * 0.85);
        }
        return $preds;
    }

    /**
     * Model 3: Weighted Moving Average (WMA)
     */
    private function forecastWeightedMovingAverage(array $y, int $steps): array
    {
        $history = $y;
        $window = min(5, count($history));
        $preds = [];

        for ($s = 0; $s < $steps; $s++) {
            $slice = array_slice($history, -$window);
            $wSum = 0.0;
            $weightTotal = 0;
            foreach ($slice as $idx => $val) {
                $w = $idx + 1;
                $wSum += $val * $w;
                $weightTotal += $w;
            }
            $nextVal = $weightTotal > 0 ? $wSum / $weightTotal : 0.0;
            $preds[] = $nextVal;
            $history[] = $nextVal;
        }
        return $preds;
    }

    /**
     * Model 4: Polynomial Trend (Degree 2)
     */
    private function forecastPolynomialDegree2(array $y, int $steps): array
    {
        $n = count($y);
        if ($n < 4) {
            return $this->forecastCalendarOls($y, $steps);
        }

        $s0 = $n;
        $s1 = 0; $s2 = 0; $s3 = 0; $s4 = 0;
        $t0 = 0; $t1 = 0; $t2 = 0;

        for ($i = 0; $i < $n; $i++) {
            $x2 = $i * $i;
            $s1 += $i;
            $s2 += $x2;
            $s3 += $x2 * $i;
            $s4 += $x2 * $x2;
            $t0 += $y[$i];
            $t1 += $i * $y[$i];
            $t2 += $x2 * $y[$i];
        }

        $matrix = [
            [$s0, $s1, $s2, $t0],
            [$s1, $s2, $s3, $t1],
            [$s2, $s3, $s4, $t2],
        ];

        $coeffs = $this->solveLinearSystem3x3($matrix);
        if (!$coeffs) {
            return $this->forecastCalendarOls($y, $steps);
        }

        [$c0, $c1, $c2] = $coeffs;
        $preds = [];
        for ($s = 0; $s < $steps; $s++) {
            $x = $n + $s;
            $preds[] = $c0 + ($c1 * $x) + ($c2 * $x * $x);
        }
        return $preds;
    }

    private function solveLinearSystem3x3(array $m): ?array
    {
        for ($i = 0; $i < 3; $i++) {
            $pivot = $m[$i][$i];
            if (abs($pivot) < 1e-9) {
                return null;
            }
            for ($j = $i; $j < 4; $j++) {
                $m[$i][$j] /= $pivot;
            }
            for ($k = 0; $k < 3; $k++) {
                if ($k !== $i) {
                    $factor = $m[$k][$i];
                    for ($j = $i; $j < 4; $j++) {
                        $m[$k][$j] -= $factor * $m[$i][$j];
                    }
                }
            }
        }
        return [$m[0][3], $m[1][3], $m[2][3]];
    }

    private function calculateMetrics(array $actual, array $predicted): array
    {
        $count = min(count($actual), count($predicted));
        if ($count === 0) {
            return ['mae' => 0.0, 'rmse' => 0.0, 'mape' => 0.0];
        }

        $absErr = 0.0;
        $sqErr = 0.0;
        $pctErr = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $diff = $actual[$i] - $predicted[$i];
            $absErr += abs($diff);
            $sqErr += $diff * $diff;
            $denom = max(abs($actual[$i]), 1.0);
            $pctErr += (abs($diff) / $denom) * 100.0;
        }

        return [
            'mae' => round($absErr / $count, 2),
            'rmse' => round(sqrt($sqErr / $count), 2),
            'mape' => round(min($pctErr / $count, 999.9), 2),
        ];
    }
}
