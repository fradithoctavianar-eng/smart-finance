<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class CurrencyService
{
    public const SUPPORTED = ['IDR', 'USD', 'EUR', 'SGD', 'MYR', 'JPY'];

    private const FALLBACK_FROM_IDR = [
        'IDR' => 1.0,
        'USD' => 0.000063,
        'EUR' => 0.000058,
        'SGD' => 0.000084,
        'MYR' => 0.000280,
        'JPY' => 0.009500,
    ];

    public function getRate(string $from, string $to): float
    {
        $from = strtoupper(trim($from ?: 'IDR'));
        $to = strtoupper(trim($to ?: 'IDR'));

        if ($from === $to) {
            return 1.0;
        }

        $cacheKey = "frankfurter_rate_{$from}_{$to}";

        return Cache::remember($cacheKey, now()->addHours(6), function () use ($from, $to) {
            try {
                $response = Http::timeout(4)->get('https://api.frankfurter.app/latest', [
                    'from' => $from,
                    'to' => $to,
                ]);

                if ($response->successful()) {
                    $rate = $response->json("rates.{$to}");
                    if (is_numeric($rate) && (float) $rate > 0) {
                        return (float) $rate;
                    }
                }
            } catch (Throwable $e) {
            }

            $fromIdr = self::FALLBACK_FROM_IDR[$from] ?? 1.0;
            $toIdr = self::FALLBACK_FROM_IDR[$to] ?? 1.0;

            return $fromIdr > 0 ? ($toIdr / $fromIdr) : 1.0;
        });
    }
}
