@extends('layouts.app')

@section('title', 'History Dataset CSV')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-[#1E293B]">History Dataset CSV Anda</h1>
            <p class="text-sm text-[#64748B] mt-1">Riwayat unggahan ini bersifat privat khusus untuk akun Anda.</p>
        </div>
        <a href="{{ route('dashboard.upload') }}" class="inline-flex items-center justify-center rounded-xl bg-[#334155] hover:bg-[#1E293B] text-white text-sm font-medium px-4 py-2.5 transition">
            + Unggah CSV Baru
        </a>
    </div>

    @if($histories->isEmpty())
        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-12 text-center space-y-3">
            <p class="text-base font-medium text-[#1E293B]">Belum ada riwayat CSV tersimpan</p>
            <p class="text-sm text-[#64748B]">Unggah file CSV pertama Anda atau gunakan dataset contoh untuk melihat hasil peramalan.</p>
            <div class="pt-2">
                <a href="{{ route('dashboard.upload') }}" class="inline-block rounded-xl bg-[#334155] text-white text-sm font-medium px-5 py-2.5">
                    Mulai Analisis
                </a>
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($histories as $item)
                @php
                    $summary = $item->summary_metrics ?? [];
                @endphp
                <div class="bg-white border border-[#E2E8F0] rounded-2xl p-6 flex flex-col justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-[#1E293B]">{{ $item->title }}</h2>
                                <p class="text-xs text-[#64748B]">File: {{ $item->original_filename }} · {{ $item->created_at->format('d M Y, H:i') }}</p>
                            </div>
                            <span class="text-xs font-medium px-2.5 py-1 rounded-lg bg-[#F0FDF4] text-[#15803D] border border-[#BBF7D0]">
                                {{ $item->recommended_model }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-3 pt-3">
                            <div class="rounded-xl bg-[#F8FAFC] p-3">
                                <p class="text-xs text-[#64748B]">Arus Kas Bersih</p>
                                <p class="text-sm font-semibold text-[#1E293B] mt-0.5">
                                    {{ $item->base_currency }} {{ number_format($summary['net_cashflow'] ?? 0, 2) }}
                                </p>
                            </div>
                            <div class="rounded-xl bg-[#F8FAFC] p-3">
                                <p class="text-xs text-[#64748B]">Total Transaksi</p>
                                <p class="text-sm font-semibold text-[#1E293B] mt-0.5">
                                    {{ $summary['transaction_count'] ?? 0 }} Baris
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-[#E2E8F0]">
                        <a href="{{ route('dashboard.show', $item) }}" class="text-sm font-medium text-[#334155] hover:text-[#1E293B]">
                            Buka Dashboard →
                        </a>

                        <form method="POST" action="{{ route('dashboard.destroy', $item) }}" onsubmit="return confirm('Hapus permanen history CSV ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-medium text-[#64748B] hover:text-[#B45309] px-2.5 py-1.5 rounded-lg">
                                Hapus History
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
