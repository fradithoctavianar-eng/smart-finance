<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CsvHistory;
use App\Models\User;
use App\Services\CsvDynamicParserService;
use App\Services\CurrencyConverterService;
use App\Services\ForecastingEngineService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardWebController extends Controller
{
    use AuthorizesRequests;

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            return redirect()->route('dashboard.upload');
        }

        return back()->withErrors([
            'email' => 'Email atau kata sandi tidak cocok.',
        ])->onlyInput('email');
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
            'preferred_currency' => 'required|string|in:IDR,USD,EUR,SGD,MYR,JPY',
        ]);

        $user = User::create($validated);
        Auth::login($user);

        return redirect()->route('dashboard.upload');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function uploadPage(): View
    {
        $recentHistories = Auth::user()
            ->csvHistories()
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        return view('dashboard.upload', compact('recentHistories'));
    }

    public function historyIndex(): View
    {
        $histories = Auth::user()
            ->csvHistories()
            ->orderByDesc('created_at')
            ->get();

        return view('dashboard.history', compact('histories'));
    }

    public function showHistory(CsvHistory $csvHistory): View
    {
        $this->authorize('view', $csvHistory);

        $transactions = $csvHistory->transactions()
            ->orderByDesc('transaction_date')
            ->limit(150)
            ->get();

        return view('dashboard.show', compact('csvHistory', 'transactions'));
    }

    public function comparePage(Request $request): View
    {
        $histories = Auth::user()
            ->csvHistories()
            ->orderByDesc('created_at')
            ->get();

        $left = null;
        $right = null;

        if ($request->filled(['left_id', 'right_id'])) {
            $left = CsvHistory::findOrFail($request->input('left_id'));
            $right = CsvHistory::findOrFail($request->input('right_id'));
            $this->authorize('view', $left);
            $this->authorize('view', $right);
        }

        return view('dashboard.compare', compact('histories', 'left', 'right'));
    }

    public function editProfile(CurrencyConverterService $currencyService): View
    {
        $user = Auth::user();
        $currencies = $currencyService->getSupportedCurrencies();
        $stats = [
            'histories' => $user->csvHistories()->count(),
            'transactions' => $user->transactions()->count(),
        ];

        return view('profile.edit', compact('user', 'currencies', 'stats'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'preferred_currency' => 'required|string|in:IDR,USD,EUR,SGD,MYR,JPY',
            'password' => 'nullable|string|min:6|confirmed',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path && Storage::disk('public')->exists($user->avatar_path)) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store('avatars', 'public');
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->preferred_currency = $validated['preferred_currency'];

        if (!empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        $user->save();

        return back()->with('status', 'Profil, foto, dan preferensi mata uang berhasil disimpan.');
    }

    public function destroyHistory(CsvHistory $csvHistory): RedirectResponse
    {
        $this->authorize('delete', $csvHistory);
        $csvHistory->delete();

        return redirect()->route('dashboard.history')
            ->with('status', 'History CSV berhasil dihapus secara permanen.');
    }

    public function exportCsv(CsvHistory $csvHistory): StreamedResponse
    {
        $this->authorize('view', $csvHistory);

        $filename = str($csvHistory->title)->slug() . '-laporan.csv';

        return response()->streamDownload(function () use ($csvHistory) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tanggal', 'Tipe', 'Kategori', 'Deskripsi', 'Nominal_Asli', 'Mata_Uang_Asli', 'Nominal_Terkonversi (' . $csvHistory->base_currency . ')']);

            foreach ($csvHistory->transactions()->orderBy('transaction_date')->cursor() as $trx) {
                fputcsv($out, [
                    $trx->transaction_date->format('Y-m-d'),
                    $trx->type,
                    $trx->category,
                    $trx->description,
                    $trx->original_amount,
                    $trx->original_currency,
                    $trx->converted_amount,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
