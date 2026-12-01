@extends('layouts.app')

@section('title', 'Analisis CSV Baru')

@section('content')
<div class="max-w-4xl mx-auto space-y-8">
    <!-- Panduan 3 Langkah Sederhana -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-[#1E293B]">Analisis Keuangan CSV Baru</h1>
            <p class="text-sm text-[#64748B] mt-1">Unggah file CSV Anda untuk mendeteksi kolom otomatis dan mendapatkan rekomendasi model prediksi.</p>
        </div>

        <button type="button" id="loadSampleBtn"
                class="inline-flex items-center justify-center rounded-xl border border-[#CBD5E1] bg-white hover:bg-[#F1F5F9] text-[#334155] text-sm font-medium px-4 py-2.5 transition">
            Coba Data Contoh
        </button>
    </div>

    <div class="grid grid-cols-3 gap-3 text-xs font-medium">
        <div id="stepBadge1" class="rounded-xl border border-[#334155] bg-white p-3 text-[#1E293B]">
            1. Pilih File CSV
        </div>
        <div id="stepBadge2" class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[#64748B]">
            2. Pilih Kolom & Peran Data
        </div>
        <div id="stepBadge3" class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-[#64748B]">
            3. Hasil & Rekomendasi Model
        </div>
    </div>

    <!-- LANGKAH 1: Tampilan Awal Bersih (Pre-Upload tanpa opsi kolom apa pun) -->
    <div id="uploadDropzoneCard" class="bg-white border border-[#E2E8F0] rounded-2xl p-8 text-center space-y-4">
        <div class="w-12 h-12 rounded-2xl bg-[#F1F5F9] text-[#334155] mx-auto flex items-center justify-center font-semibold">
            CSV
        </div>
        <div>
            <p class="text-base font-medium text-[#1E293B]">Pilih file CSV dari perangkat Anda</p>
            <p class="text-sm text-[#64748B] mt-1">Header kolom akan otomatis menyesuaikan isi file CSV Anda setelah diunggah.</p>
        </div>
        <div class="pt-2">
            <input type="file" id="csvFileInput" accept=".csv,text/csv" class="hidden">
            <button type="button" onclick="document.getElementById('csvFileInput').click()"
                    class="rounded-xl bg-[#334155] hover:bg-[#1E293B] text-white text-sm font-medium px-6 py-2.5 transition">
                Pilih File CSV
            </button>
        </div>
        <p id="inspectStatusText" class="text-xs text-[#64748B]"></p>
    </div>

    <!-- LANGKAH 2: Muncul HANYA SETELAH CSV diunggah (Checklist Header Asli & Role Mapping) -->
    <form id="mappingConfigForm" class="hidden bg-white border border-[#E2E8F0] rounded-2xl p-6 sm:p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-[#E2E8F0]">
            <div>
                <h2 class="text-base font-semibold text-[#1E293B]">Konfigurasi Kolom CSV Anda</h2>
                <p class="text-xs text-[#64748B] mt-0.5">Centang kolom yang ingin ditampilkan di tabel dashboard dan tentukan peran data utamanya.</p>
            </div>
            <span id="selectedFilenameBadge" class="text-xs font-medium px-3 py-1 rounded-lg bg-[#F1F5F9] text-[#334155]"></span>
        </div>

        <div>
            <label class="block text-sm font-medium text-[#334155] mb-1.5">Judul Laporan History</label>
            <input type="text" id="historyTitleInput" required
                   class="w-full rounded-xl border border-[#CBD5E1] px-3.5 py-2.5 text-sm text-[#1E293B]">
        </div>

        <!-- Checklist Header Asli dari CSV User -->
        <div>
            <label class="block text-sm font-medium text-[#334155] mb-2">Pilih Header Kolom yang Ingin Ditampilkan</label>
            <div id="dynamicHeaderCheckboxes" class="grid grid-cols-2 sm:grid-cols-3 gap-2.5"></div>
        </div>

        <!-- Column Role Mapping -->
        <div class="pt-4 border-t border-[#E2E8F0]">
            <label class="block text-sm font-medium text-[#334155] mb-3">Pemetaan Peran Kolom (Untuk Mesin Prediksi)</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Kolom Tanggal *</label>
                    <select id="mapDateSelect" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm"></select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Kolom Nominal *</label>
                    <select id="mapAmountSelect" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm"></select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Kolom Tipe (Masuk/Keluar)</label>
                    <select id="mapTypeSelect" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm"></select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Kolom Kategori</label>
                    <select id="mapCategorySelect" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm"></select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Kolom Deskripsi</label>
                    <select id="mapDescriptionSelect" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm"></select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-[#64748B] mb-1">Kolom Mata Uang (Opsional)</label>
                    <select id="mapCurrencySelect" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3 py-2 text-sm"></select>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between pt-4 border-t border-[#E2E8F0]">
            <label class="inline-flex items-center gap-2.5 text-sm text-[#334155] cursor-pointer">
                <input type="checkbox" id="filterOutliersCheckbox" class="rounded border-[#CBD5E1] text-[#334155]">
                <span>Saring transaksi outlier otomatis sebelum menghitung prediksi</span>
            </label>

            <button type="submit" id="submitAnalysisBtn"
                    class="rounded-xl bg-[#334155] hover:bg-[#1E293B] text-white text-sm font-medium px-6 py-2.5 transition">
                Proses & Rekomendasikan Model
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/csv-header-mapper.js') }}"></script>
@endpush
