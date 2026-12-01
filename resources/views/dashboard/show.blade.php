@extends('layouts.app')

@section('title', $csvHistory->title)

@section('content')
@php
    $summary = $csvHistory->summary_metrics ?? [];
    $forecast = $csvHistory->forecast_results ?? [];
    $models = $forecast['models'] ?? [];
    $visibleCols = $csvHistory->visible_columns ?? [];
@endphp

<div class="space-y-6">
    <!-- Header Bar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <a href="{{ route('dashboard.history') }}" class="text-sm text-[#64748B] hover:text-[#1E293B]">← History</a>
                <span class="text-[#CBD5E1]">/</span>
                <span class="text-xs text-[#64748B]">{{ $csvHistory->original_filename }}</span>
            </div>
            <h1 class="text-xl font-semibold text-[#1E293B] mt-1">{{ $csvHistory->title }}</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" onclick="document.getElementById('manualModal').classList.remove('hidden')"
                    class="rounded-xl border border-[#CBD5E1] bg-white hover:bg-[#F1F5F9] text-[#334155] text-xs font-medium px-3.5 py-2 transition">
                + Tambah Transaksi
            </button>

            <a href="{{ route('dashboard.export', $csvHistory) }}"
               class="rounded-xl border border-[#CBD5E1] bg-white hover:bg-[#F1F5F9] text-[#334155] text-xs font-medium px-3.5 py-2 transition">
                Export CSV
            </a>

            <form method="POST" action="{{ route('dashboard.destroy', $csvHistory) }}" onsubmit="return confirm('Hapus history CSV ini beserta seluruh transaksinya?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-xl border border-[#FDE68A] bg-[#FFFBEB] hover:bg-[#FEF3C7] text-[#B45309] text-xs font-medium px-3.5 py-2 transition">
                    Hapus History
                </button>
            </form>
        </div>
    </div>

    <!-- 4 Kartu KPI Utama -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5">
            <p class="text-xs font-medium text-[#64748B]">Total Pemasukan</p>
            <p class="text-lg font-semibold text-[#15803D] mt-1">
                {{ $csvHistory->base_currency }} {{ number_format($summary['total_income'] ?? 0, 2) }}
            </p>
        </div>

        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5">
            <p class="text-xs font-medium text-[#64748B]">Total Pengeluaran</p>
            <p class="text-lg font-semibold text-[#B45309] mt-1">
                {{ $csvHistory->base_currency }} {{ number_format($summary['total_expense'] ?? 0, 2) }}
            </p>
        </div>

        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5">
            <p class="text-xs font-medium text-[#64748B]">Arus Kas Bersih</p>
            <p class="text-lg font-semibold text-[#1E293B] mt-1">
                {{ $csvHistory->base_currency }} {{ number_format($summary['net_cashflow'] ?? 0, 2) }}
            </p>
        </div>

        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5">
            <p class="text-xs font-medium text-[#64748B]">Pos Pengeluaran Terbesar</p>
            <p class="text-lg font-semibold text-[#1E293B] mt-1 truncate">
                {{ $summary['top_expense_category'] ?? '-' }}
            </p>
        </div>
    </div>

    <!-- Rekomendasi Model Prediksi Terbaik & Perbandingan Akurasi -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-[#F0FDF4] border border-[#BBF7D0] rounded-2xl p-6 flex flex-col justify-between space-y-4">
            <div class="space-y-2">
                <span class="inline-block text-xs font-semibold px-2.5 py-1 rounded-md bg-white text-[#15803D] border border-[#BBF7D0]">
                    Rekomendasi Model Terbaik
                </span>
                <h2 class="text-lg font-semibold text-[#1E293B]">{{ $csvHistory->recommended_model }}</h2>
                <p class="text-sm text-[#334155] leading-relaxed">{{ $csvHistory->recommendation_reason }}</p>
            </div>
            <p class="text-xs text-[#15803D]">
                Dipilih otomatis berdasarkan nilai galat RMSE terendah pada pengujian backtesting CSV Anda.
            </p>
        </div>

        <div class="lg:col-span-2 bg-white border border-[#E2E8F0] rounded-2xl p-6 overflow-x-auto">
            <h3 class="text-sm font-semibold text-[#1E293B] mb-3">Evaluasi Akurasi Multi-Model (Backtesting)</h3>
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-[#E2E8F0] text-xs text-[#64748B]">
                        <th class="pb-2.5 font-medium">Algoritma Prediksi</th>
                        <th class="pb-2.5 font-medium">MAE</th>
                        <th class="pb-2.5 font-medium">RMSE</th>
                        <th class="pb-2.5 font-medium">MAPE (%)</th>
                        <th class="pb-2.5 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#F1F5F9]">
                    @foreach($models as $modelName => $mData)
                        <tr>
                            <td class="py-2.5 font-medium text-[#1E293B]">{{ $modelName }}</td>
                            <td class="py-2.5 text-[#475569]">{{ number_format($mData['mae'] ?? 0, 2) }}</td>
                            <td class="py-2.5 text-[#475569]">{{ number_format($mData['rmse'] ?? 0, 2) }}</td>
                            <td class="py-2.5 text-[#475569]">{{ number_format($mData['mape'] ?? 0, 2) }}%</td>
                            <td class="py-2.5">
                                @if($modelName === $csvHistory->recommended_model)
                                    <span class="text-xs font-medium px-2 py-0.5 rounded bg-[#F0FDF4] text-[#15803D]">Direkomendasikan</span>
                                @else
                                    <span class="text-xs text-[#94A3B8]">Pembanding</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Grafik Proyeksi Arus Kas -->
    <div class="bg-white border border-[#E2E8F0] rounded-2xl p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="text-base font-semibold text-[#1E293B]">Tren Historis & Proyeksi 7 Hari ke Depan</h3>
                <p class="text-xs text-[#64748B]">Menggunakan model {{ $csvHistory->recommended_model }} dalam {{ $csvHistory->base_currency }}</p>
            </div>
        </div>
        <div class="h-72">
            <canvas id="forecastChart"></canvas>
        </div>
    </div>

    <!-- Tabel Transaksi Dinamis (HANYA merender visible_columns yang dicentang user) -->
    <div class="bg-white border border-[#E2E8F0] rounded-2xl p-6 overflow-x-auto">
        <div class="mb-4">
            <h3 class="text-base font-semibold text-[#1E293B]">Rincian Data CSV (Kolom Pilihan Anda)</h3>
            <p class="text-xs text-[#64748B]">Menampilkan {{ count($visibleCols) }} kolom yang Anda pilih saat unggah beserta nominal terkonversi ({{ $csvHistory->base_currency }}).</p>
        </div>

        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-[#E2E8F0] text-xs text-[#64748B]">
                    @foreach($visibleCols as $col)
                        <th class="pb-3 pr-4 font-medium">{{ $col }}</th>
                    @endforeach
                    <th class="pb-3 font-medium">Konversi ({{ $csvHistory->base_currency }})</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#F1F5F9]">
                @foreach($transactions as $trx)
                    <tr class="hover:bg-[#F8FAFC]">
                        @foreach($visibleCols as $col)
                            <td class="py-3 pr-4 text-[#334155]">{{ $trx->raw_row[$col] ?? '-' }}</td>
                        @endforeach
                        <td class="py-3 font-medium {{ $trx->type === 'income' ? 'text-[#15803D]' : 'text-[#B45309]' }}">
                            {{ $trx->type === 'income' ? '+' : '-' }} {{ number_format($trx->converted_amount, 2) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Transaksi Manual -->
<div id="manualModal" class="hidden fixed inset-0 bg-slate-900/30 z-40 flex items-center justify-center p-4">
    <div class="bg-white border border-[#E2E8F0] rounded-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-semibold text-[#1E293B]">Tambah Transaksi Manual</h3>
            <button type="button" onclick="document.getElementById('manualModal').classList.add('hidden')" class="text-[#64748B] text-sm">Tutup</button>
        </div>

        <form id="manualTransactionForm" data-url="{{ route('web.csv.manual', $csvHistory) }}" class="space-y-3">
            <div>
                <label class="block text-xs font-medium text-[#334155] mb-1">Tanggal</label>
                <input type="date" name="transaction_date" value="{{ date('Y-m-d') }}" required class="w-full rounded-xl border border-[#CBD5E1] px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-[#334155] mb-1">Tipe</label>
                    <select name="type" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm">
                        <option value="income">Pemasukan</option>
                        <option value="expense">Pengeluaran</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-[#334155] mb-1">Mata Uang</label>
                    <select name="currency" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm">
                        <option value="{{ $csvHistory->base_currency }}">{{ $csvHistory->base_currency }}</option>
                        <option value="IDR">IDR</option>
                        <option value="USD">USD</option>
                        <option value="SGD">SGD</option>
                        <option value="EUR">EUR</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-[#334155] mb-1">Nominal</label>
                <input type="number" step="0.01" name="amount" required class="w-full rounded-xl border border-[#CBD5E1] px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#334155] mb-1">Kategori</label>
                <input type="text" name="category" placeholder="Contoh: Penjualan / Operasional" required class="w-full rounded-xl border border-[#CBD5E1] px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-[#334155] mb-1">Deskripsi</label>
                <input type="text" name="description" placeholder="Catatan singkat" class="w-full rounded-xl border border-[#CBD5E1] px-3 py-2 text-sm">
            </div>
            <button type="submit" class="w-full rounded-xl bg-[#334155] hover:bg-[#1E293B] text-white text-sm font-medium py-2.5">
                Simpan Transaksi
            </button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.FORECAST_PAYLOAD = @json($forecast);
    window.BASE_CURRENCY = @json($csvHistory->base_currency);
</script>
<script src="{{ asset('js/dashboard-charts.js') }}"></script>
@endpush
