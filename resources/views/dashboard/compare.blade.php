@extends('layouts.app')

@section('title', 'Bandingkan Dua History')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-[#1E293B]">Perbandingan Dua History CSV</h1>
        <p class="text-sm text-[#64748B] mt-1">Bandingkan kinerja arus kas dan rekomendasi model prediksi antar dua dataset milik Anda.</p>
    </div>

    <form method="GET" action="{{ route('dashboard.compare') }}" class="bg-white border border-[#E2E8F0] rounded-2xl p-6 grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
        <div>
            <label class="block text-xs font-medium text-[#334155] mb-1.5">Dataset Pertama (Pembanding Kiri)</label>
            <select name="left_id" required class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3.5 py-2.5 text-sm">
                <option value="">-- Pilih History --</option>
                @foreach($histories as $h)
                    <option value="{{ $h->id }}" {{ request('left_id') == $h->id ? 'selected' : '' }}>{{ $h->title }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-medium text-[#334155] mb-1.5">Dataset Kedua (Pembanding Kanan)</label>
            <select name="right_id" required class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3.5 py-2.5 text-sm">
                <option value="">-- Pilih History --</option>
                @foreach($histories as $h)
                    <option value="{{ $h->id }}" {{ request('right_id') == $h->id ? 'selected' : '' }}>{{ $h->title }}</option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="rounded-xl bg-[#334155] hover:bg-[#1E293B] text-white text-sm font-medium py-2.5 px-5 transition">
            Bandingkan Sekarang
        </button>
    </form>

    @if($left && $right)
        @php
            $sLeft = $left->summary_metrics ?? [];
            $sRight = $right->summary_metrics ?? [];
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @foreach([['Dataset A', $left, $sLeft], ['Dataset B', $right, $sRight]] as [$badge, $doc, $sum])
                <div class="bg-white border border-[#E2E8F0] rounded-2xl p-6 space-y-4">
                    <div>
                        <span class="text-xs font-medium px-2.5 py-1 rounded bg-[#F1F5F9] text-[#334155]">{{ $badge }}</span>
                        <h2 class="text-lg font-semibold text-[#1E293B] mt-2">{{ $doc->title }}</h2>
                        <p class="text-xs text-[#64748B]">{{ $doc->original_filename }}</p>
                    </div>
                    <div class="space-y-2.5 text-sm border-t border-[#E2E8F0] pt-4">
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Total Pemasukan</span>
                            <span class="font-medium text-[#15803D]">{{ $doc->base_currency }} {{ number_format($sum['total_income'] ?? 0, 2) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Total Pengeluaran</span>
                            <span class="font-medium text-[#B45309]">{{ $doc->base_currency }} {{ number_format($sum['total_expense'] ?? 0, 2) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Arus Kas Bersih</span>
                            <span class="font-semibold text-[#1E293B]">{{ $doc->base_currency }} {{ number_format($sum['net_cashflow'] ?? 0, 2) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#64748B]">Model Terbaik</span>
                            <span class="font-medium text-[#334155]">{{ $doc->recommended_model }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
