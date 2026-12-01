<?php

namespace App\Http\Controllers;

use App\Services\CurrencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function update(Request $request, CurrencyService $currencyService)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'nullable|string|max:120',
            'preferred_currency' => 'nullable|string|in:IDR,USD,EUR,SGD,MYR,JPY',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:3072',
        ]);

        if (!empty($validated['name'])) {
            $user->name = $validated['name'];
        }

        if (!empty($validated['preferred_currency'])) {
            $curr = strtoupper($validated['preferred_currency']);
            session(['preferred_currency' => $curr]);
            if (Schema::hasColumn('users', 'preferred_currency')) {
                $user->preferred_currency = $curr;
            }
        }

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            if (Schema::hasColumn('users', 'avatar_path')) {
                if ($user->avatar_path) {
                    Storage::disk('public')->delete($user->avatar_path);
                }
                $user->avatar_path = $path;
            }
        }

        $user->save();

        $targetCurrency = $user->currency;
        $rateFromIdr = $currencyService->getRate('IDR', $targetCurrency);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Profil berhasil diperbarui.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar_url' => $user->avatar_url,
                    'preferred_currency' => $targetCurrency,
                ],
                'rate_from_idr' => $rateFromIdr,
            ]);
        }

        return back()->with('status', 'Profil & mata uang berhasil diperbarui.');
    }

    public function exchangeRate(Request $request, CurrencyService $currencyService)
    {
        $from = strtoupper($request->query('from', 'IDR'));
        $to = strtoupper($request->query('to', $request->user()?->currency ?? 'IDR'));
        $rate = $currencyService->getRate($from, $to);

        return response()->json([
            'from' => $from,
            'to' => $to,
            'rate' => $rate,
        ]);
    }
}
