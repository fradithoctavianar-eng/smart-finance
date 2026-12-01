<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class CurrencyConverterService
{
    /**
     * Fallback kurs relatif terhadap USD jika API eksternal sedang tidak dapat dijangkau.
     */
    private array $fallbackUsdRates = [
        'USD' => 1.0,
        'IDR' => 16200.0,
        'EUR' => 0.92,
        'SGD' => 1.34,
        'MYR' => 4.45,
        'JPY' => 154.0,
        'GBP' => 0.79,
        'AUD' => 1.53,
    ];

    public function getSupportedCurrencies(): array
    {
        return [
            'IDR' => 'Indonesian Rupiah (Rp)',
            'USD' => 'US Dollar ($)',
            'EUR' => 'Euro (€)',
            'SGD' => 'Singapore Dollar (S$)',
            'MYR' => 'Malaysian Ringgit (RM)',
            'JPY' => 'Japanese Yen (¥)',
        ];
    }

    /**
     * Mengambil kurs terkini dari Frankfurter API (gratis, tanpa API key) dengan cache 12 jam.
     */
    public function getRatesAgainstUsd(): array
    {
        return Cache::remember('frankfurter_usd_rates_v1', now()->addHours(12), function () {
            try {
                $response = Http::timeout(5)->get('https://api.frankfurter.dev/v1/latest', [
                    'base' => 'USD',
                ]);

                if ($response->successful()) {
                    $rates = $response->json('rates', []);
                    $rates['USD'] = 1.0;
                    return array_merge($this->fallbackUsdRates, $rates);
                }
            } catch (\Throwable $e) {
                // Gunakan fallback lokal jika jaringan offline
            }

            return $this->fallbackUsdRates;
        });
    }

    public function convert(float $amount, string $fromCurrency, string $toCurrency): float
    {
        $from = strtoupper(trim($fromCurrency ?: 'IDR'));
        $to = strtoupper(trim($toCurrency ?: 'IDR'));

        if ($from === $to) {
            return round($amount, 2);
        }

        $rates = $this->getRatesAgainstUsd();
        $fromRate = $rates[$from] ?? ($this->fallbackUsdRates[$from] ?? 1.0);
        $toRate = $rates[$to] ?? ($this->fallbackUsdRates[$to] ?? 1.0);

        $amountInUsd = $amount / $fromRate;
        $converted = $amountInUsd * $toRate;

        return round($converted, 2);
    }

    public function detectCurrencyCode(string $rawValue, string $defaultCurrency = 'IDR'): string
    {
        $upper = strtoupper(trim($rawValue));

        if (str_contains($upper, 'USD') || str_contains($upper, '$')) {
            return 'USD';
        }
        if (str_contains($upper, 'EUR') || str_contains($upper, '€')) {
            return 'EUR';
        }
        if (str_contains($upper, 'SGD') || str_contains($upper, 'S$')) {
            return 'SGD';
        }
        if (str_contains($upper, 'MYR') || str_contains($upper, 'RM')) {
            return 'MYR';
        }
        if (str_contains($upper, 'JPY') || str_contains($upper, '¥')) {
            return 'JPY';
        }
        if (str_contains($upper, 'IDR') || str_contains($upper, 'RP')) {
            return 'IDR';
        }

        if (preg_match('/^[A-Z]{3}$/', $upper) && isset($this->fallbackUsdRates[$upper])) {
            return $upper;
        }

        return strtoupper($defaultCurrency);
    }
}
