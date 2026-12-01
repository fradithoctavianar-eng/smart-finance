@extends('layouts.app')
@section('title', 'Personal Finance Intelligence System — Decision Support')

@section('content')
@php
    $initials = collect(explode(' ', trim($user->name)))
        ->filter()
        ->map(fn($part) => strtoupper(substr($part, 0, 1)))
        ->take(2)
        ->implode('') ?: 'U';
@endphp

<!-- Top Navigation Bar -->
<header class="bg-white border-b border-slate-200 sticky top-0 z-30 no-print">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-sm">
                PF
            </div>
            <div>
                <span class="font-bold text-slate-900 text-base tracking-tight">Personal Finance Intelligence System</span>
                <span class="hidden md:inline-block ml-2 text-xs px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 font-medium">
                    Prediction • Optimization • Adaptability
                </span>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="button" onclick="openProfileModal()"
                    class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 transition">
                Mata Uang: <span id="navCurrencyLabel" class="text-slate-900">{{ $preferredCurrency }}</span>
            </button>

            <button type="button" onclick="openProfileModal()"
                    class="flex items-center gap-2.5 pl-1.5 pr-3 py-1 rounded-full hover:bg-slate-100 transition">
                @if($user->avatar_url)
                    <img src="{{ $user->avatar_url }}" alt="Avatar" class="w-8 h-8 rounded-full object-cover border border-slate-300">
                @else
                    <div class="w-8 h-8 rounded-full bg-slate-800 text-white text-xs font-bold flex items-center justify-center">
                        {{ $initials }}
                    </div>
                @endif
                <span class="text-sm font-medium text-slate-800">{{ $user->name }}</span>
            </button>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-sm font-medium text-slate-500 hover:text-slate-900 px-2 py-1 transition">
                    Keluar
                </button>
            </form>
        </div>
    </div>
</header>

<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    @if(session('status'))
        <div class="mb-6 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-900 no-print">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6 no-print">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Sistem Kecerdasan Bisnis Keuangan Pribadi</h1>
            <p class="text-sm text-slate-500 mt-1">
                Ubah data transaksi menjadi <strong>Prediksi</strong>, <strong>Optimasi Anggaran</strong>, dan <strong>Adaptasi Strategi</strong> (Optimistis, Normal, Pesimistis).
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" onclick="loadSampleTwoMonths()"
                    class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-medium shadow-xs transition">
                Coba Data Contoh (Kategori Rapih)
            </button>
            <button type="button" onclick="switchMainView('history')"
                    class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-sm font-medium transition">
                Riwayat File (<span id="historyCountBadge">{{ count($histories) }}</span>)
            </button>
        </div>
    </div>

    <!-- Stepper -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-6 no-print">
        <button type="button" id="stepPill1" onclick="goToStep(1)"
                class="flex items-center gap-3 px-4 py-3 rounded-xl border text-left transition bg-slate-900 text-white border-slate-900">
            <span class="w-6 h-6 rounded-full bg-white/20 text-xs font-bold flex items-center justify-center">1</span>
            <div>
                <div class="text-xs opacity-80">Langkah 1</div>
                <div class="text-sm font-semibold">Upload Excel / CSV</div>
            </div>
        </button>
        <button type="button" id="stepPill2" onclick="goToStep(2)"
                class="flex items-center gap-3 px-4 py-3 rounded-xl border text-left transition bg-white text-slate-600 border-slate-200">
            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-700 text-xs font-bold flex items-center justify-center">2</span>
            <div>
                <div class="text-xs text-slate-400">Langkah 2</div>
                <div class="text-sm font-semibold">Pemetaan Kolom & Filter</div>
            </div>
        </button>
        <button type="button" id="stepPill3" onclick="goToStep(3)"
                class="flex items-center gap-3 px-4 py-3 rounded-xl border text-left transition bg-white text-slate-600 border-slate-200">
            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-700 text-xs font-bold flex items-center justify-center">3</span>
            <div>
                <div class="text-xs text-slate-400">Langkah 3</div>
                <div class="text-sm font-semibold">Financial Decision Support</div>
            </div>
        </button>
    </div>

    <div id="globalAlert" class="hidden mb-6 p-4 rounded-xl border text-sm"></div>

    <!-- STEP 1: UPLOAD -->
    <section id="stepSection1" class="bg-white rounded-2xl border border-slate-200 p-8 sm:p-12 text-center shadow-xs">
        <div class="max-w-lg mx-auto">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 text-slate-700 flex items-center justify-center mb-4">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                </svg>
            </div>
            <h2 class="text-lg font-bold text-slate-900">Upload File Excel atau CSV</h2>
            <p class="text-sm text-slate-500 mt-1.5">
                Unggah file <strong>Data_Keuangan_Fradith_Rapih-v5.xlsx</strong> atau file transaksi lainnya (.xlsx, .xls, .csv) untuk menjalankan <strong>Prediction</strong>, <strong>Optimization</strong>, dan <strong>Adaptability</strong>.
            </p>

            <input type="file" id="spreadsheetFileInput"
                   accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                   class="hidden">

            <div class="mt-6 flex flex-col sm:flex-row items-center justify-center gap-3">
                <button type="button" onclick="document.getElementById('spreadsheetFileInput').click()"
                        class="w-full sm:w-auto px-6 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-sm transition shadow-xs">
                    Pilih File Excel / CSV
                </button>
            </div>
        </div>
    </section>

    <!-- STEP 2: MAPPING -->
    <section id="stepSection2" class="hidden bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-5 border-b border-slate-200">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Pemetaan Kolom & Pembersihan Data</h2>
                <p class="text-sm text-slate-500 mt-0.5">
                    File: <span id="mappingFilename" class="font-semibold text-slate-800">-</span>
                    (<span id="mappingRowCount">0</span> baris terdeteksi)
                </p>
            </div>
            <div id="detectedSheetsBadges" class="flex flex-wrap gap-1.5"></div>
        </div>

        <div id="splitColumnNotice" class="hidden mt-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
            Kolom terpisah <strong>Nominal Masuk</strong> & <strong>Nominal Keluar</strong> terdeteksi otomatis. Pemasukan dan pengeluaran akan dipisahkan sehingga tidak terjumlah ganda.
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-6">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Judul Laporan</label>
                <input type="text" id="reportTitleInput" placeholder="Contoh: Laporan Keuangan Fradith"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-slate-700">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Mata Uang Asal File</label>
                <select id="baseCurrencySelect" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm bg-white">
                    <option value="IDR" selected>IDR (Rupiah Indonesia)</option>
                    <option value="USD">USD (US Dollar)</option>
                    <option value="EUR">EUR (Euro)</option>
                    <option value="SGD">SGD (Singapore Dollar)</option>
                    <option value="MYR">MYR (Malaysian Ringgit)</option>
                    <option value="JPY">JPY (Japanese Yen)</option>
                </select>
            </div>
            <div class="flex items-end">
                <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50 w-full cursor-pointer">
                    <input type="checkbox" id="removeOutliersCheckbox" class="rounded border-slate-300 text-slate-900">
                    <div>
                        <div class="text-sm font-medium text-slate-800">Filter Outlier Otomatis</div>
                        <div class="text-xs text-slate-500">Singkirkan lonjakan ekstrem (IQR)</div>
                    </div>
                </label>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mt-6">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kolom Tanggal *</label>
                <select id="mapDate" class="mapping-select w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white"></select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kolom Nominal / Jumlah *</label>
                <select id="mapAmount" class="mapping-select w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white"></select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kolom Tipe Transaksi (Masuk / Keluar) *</label>
                <select id="mapType" class="mapping-select w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white"></select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kolom Keterangan / Deskripsi</label>
                <select id="mapDescription" class="mapping-select w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white"></select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kolom Kategori</label>
                <select id="mapCategory" class="mapping-select w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white"></select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kolom Kanal / Metode Bayar</label>
                <select id="mapChannel" class="mapping-select w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white"></select>
            </div>
        </div>

        <div class="mt-6">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Pratinjau 6 Baris Pertama</h3>
            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead id="previewTableHead" class="bg-slate-50 text-slate-600"></thead>
                    <tbody id="previewTableBody" class="divide-y divide-slate-100 bg-white"></tbody>
                </table>
            </div>
        </div>

        <div class="mt-6 flex items-center justify-between pt-4 border-t border-slate-200">
            <button type="button" onclick="goToStep(1)" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Ganti File
            </button>
            <button type="button" id="btnProcessDataset" onclick="submitMappingAndAnalyze()"
                    class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold transition">
                Jalankan Analisis & Decision Support
            </button>
        </div>
    </section>

    <!-- STEP 3: REPORT + PREDICTION + OPTIMIZATION + ADAPTABILITY -->
    <section id="stepSection3" class="hidden space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 id="activeReportTitle" class="text-lg font-bold text-slate-900">Laporan Keuangan</h2>
                        <span id="activeSheetsBadge" class="text-xs px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-medium"></span>
                    </div>
                    <p id="activeCleaningInfo" class="text-xs text-slate-500 mt-1"></p>
                </div>

                <div class="flex flex-wrap items-center gap-2 no-print">
                    <button type="button" onclick="exportCurrentReportCsv()"
                            class="px-3.5 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                        Export CSV Periode Ini
                    </button>
                    <button type="button" onclick="window.print()"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-xs font-semibold text-white transition">
                        Cetak / PDF Laporan
                    </button>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="mt-4 pt-4 border-t border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 no-print">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400 mr-1">Periode Bulan:</span>
                    <div id="periodFilterButtons" class="flex flex-wrap gap-1.5"></div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select id="channelFilterSelect" onchange="onFilterChanged()"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-medium text-slate-700 bg-white">
                        <option value="ALL">Semua Kanal / Metode</option>
                    </select>
                    <select id="categoryFilterSelect" onchange="onFilterChanged()"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-medium text-slate-700 bg-white">
                        <option value="ALL">Semua Kategori</option>
                    </select>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap gap-2 no-print">
                <button type="button" id="tabBtnReport" onclick="switchReportTab('report')"
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-slate-900 text-white transition">
                    1. Data Keuangan & Laporan
                </button>
                <button type="button" id="tabBtnForecast" onclick="switchReportTab('forecast')"
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                    2. Prediction, Optimization & Adaptability
                </button>
                <button type="button" id="tabBtnHistory" onclick="switchReportTab('history')"
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                    3. Riwayat File Tersimpan
                </button>
            </div>
        </div>

        <!-- TAB A: LAPORAN KEUANGAN -->
        <div id="panelReport" class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 print-shadow-none">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Pemasukan</div>
                    <div id="kpiIncome" class="mt-2 text-2xl font-bold text-emerald-800">Rp 0</div>
                    <div id="kpiIncomeSub" class="mt-1 text-xs text-slate-500">0 transaksi masuk</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-5 print-shadow-none">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Pengeluaran</div>
                    <div id="kpiExpense" class="mt-2 text-2xl font-bold text-rose-800">Rp 0</div>
                    <div id="kpiExpenseSub" class="mt-1 text-xs text-slate-500">Rata-rata Rp 0 / hari</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-5 print-shadow-none">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Arus Kas Bersih (Surplus/Defisit)</div>
                    <div id="kpiNet" class="mt-2 text-2xl font-bold text-slate-900">Rp 0</div>
                    <div id="kpiSavingsRate" class="mt-1 text-xs text-slate-500">Rasio Tabungan: 0%</div>
                </div>
                <div class="bg-white rounded-2xl border border-slate-200 p-5 print-shadow-none">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Pengeluaran Terbesar</div>
                    <div id="kpiTopCategory" class="mt-2 text-lg font-bold text-slate-900 truncate">-</div>
                    <div id="kpiTopCategoryAmount" class="mt-1 text-xs text-slate-500">Rp 0 (0%)</div>
                </div>
            </div>

            <!-- Skor Kesehatan Keuangan & Ringkasan Eksekutif (Laporan Lebih Informatif) -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 flex items-center justify-between gap-4 print-shadow-none">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            Financial Health Score
                        </span>
                        <div class="mt-2 flex items-baseline gap-2">
                            <span id="healthScoreValue" class="text-3xl font-extrabold text-slate-900">0</span>
                            <span class="text-xs font-semibold text-slate-400">/ 100</span>
                        </div>
                        <div id="healthScoreLabel" class="mt-1 text-xs font-semibold text-emerald-700">Menunggu Data</div>
                    </div>
                    <div class="w-20 h-20 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col items-center justify-center text-center p-2">
                        <span class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Burn Rate</span>
                        <span id="healthBurnRate" class="text-sm font-bold text-slate-900 mt-0.5">0%</span>
                        <span class="text-[10px] text-slate-500">dari masuk</span>
                    </div>
                </div>

                <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-5 flex flex-col justify-between print-shadow-none">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Ringkasan Eksekutif & Diagnosis Arus Kas Otomatis
                        </span>
                        <span id="healthEmergencyMonths" class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            Ketahanan Kas: 0 hari
                        </span>
                    </div>
                    <p id="executiveNarrativeText" class="mt-2 text-xs sm:text-sm text-slate-700 leading-relaxed">
                        Unggah atau pilih dataset transaksi untuk melihat analisis otomatis rasio tabungan, efisiensi belanja, dan ketahanan arus kas.
                    </p>
                </div>
            </div>

            <!-- Month-over-Month Comparison -->
            <div id="monthlyComparisonCard" class="hidden bg-white rounded-2xl border border-slate-200 p-6 print-shadow-none">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Perbandingan Kinerja Antar Bulan</h3>
                        <p class="text-xs text-slate-500">Ringkasan arus kas tiap bulan. Klik tombol nama bulan di atas untuk fokus ke bulan tertentu.</p>
                    </div>
                    <span id="momDeltaBadge" class="text-xs font-semibold px-3 py-1 rounded-full bg-slate-100 text-slate-700"></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Periode Bulan</th>
                                <th class="px-4 py-3 text-right font-semibold">Pemasukan</th>
                                <th class="px-4 py-3 text-right font-semibold">Pengeluaran</th>
                                <th class="px-4 py-3 text-right font-semibold">Arus Kas Bersih</th>
                                <th class="px-4 py-3 text-right font-semibold">Rasio Tabungan</th>
                                <th class="px-4 py-3 text-center font-semibold">Transaksi</th>
                            </tr>
                        </thead>
                        <tbody id="monthlyComparisonBody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <!-- Charts -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-6 print-shadow-none">
                    <div class="mb-4">
                        <h3 class="text-base font-bold text-slate-900">Grafik Arus Kas & Saldo Kumulatif</h3>
                        <p class="text-xs text-slate-500">Pemasukan, pengeluaran, dan pergerakan saldo bersih</p>
                    </div>
                    <div class="h-72">
                        <canvas id="cashflowChart"></canvas>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-6 print-shadow-none">
                    <div class="mb-4">
                        <h3 class="text-base font-bold text-slate-900">Komposisi Pengeluaran</h3>
                        <p class="text-xs text-slate-500">Distribusi biaya berdasarkan kategori</p>
                    </div>
                    <div class="h-72 flex items-center justify-center">
                        <canvas id="categoryDoughnutChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Category & Channel Tables -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-6 print-shadow-none">
                    <h3 class="text-base font-bold text-slate-900 mb-3">Ringkasan per Kategori</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th class="px-3 py-2.5 text-left font-semibold">Kategori</th>
                                    <th class="px-3 py-2.5 text-left font-semibold">Jenis</th>
                                    <th class="px-3 py-2.5 text-right font-semibold">Total</th>
                                    <th class="px-3 py-2.5 text-right font-semibold">Porsi</th>
                                </tr>
                            </thead>
                            <tbody id="categorySummaryBody" class="divide-y divide-slate-100"></tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-6 print-shadow-none">
                    <h3 class="text-base font-bold text-slate-900 mb-3">Ringkasan per Kanal / Metode Bayar</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th class="px-3 py-2.5 text-left font-semibold">Kanal</th>
                                    <th class="px-3 py-2.5 text-right font-semibold">Pemasukan</th>
                                    <th class="px-3 py-2.5 text-right font-semibold">Pengeluaran</th>
                                    <th class="px-3 py-2.5 text-right font-semibold">Saldo Bersih</th>
                                </tr>
                            </thead>
                            <tbody id="channelSummaryBody" class="divide-y divide-slate-100"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Detailed Ledger -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6 print-shadow-none">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Buku Besar Rincian Transaksi</h3>
                        <p class="text-xs text-slate-500">Menampilkan daftar transaksi bersih sesuai filter periode bulan, kanal, dan kategori.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 no-print">
                        <input type="text" id="ledgerSearchInput" oninput="renderLedgerTable()"
                               placeholder="Cari keterangan / kategori..."
                               class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs focus:outline-none focus:ring-2 focus:ring-slate-700">
                        <select id="ledgerTypeFilter" onchange="renderLedgerTable()"
                                class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs bg-white">
                            <option value="ALL">Semua Jenis</option>
                            <option value="income">Pemasukan Saja</option>
                            <option value="expense">Pengeluaran Saja</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto border border-slate-200 rounded-xl">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Tanggal</th>
                                <th class="px-4 py-3 text-left font-semibold">Bulan</th>
                                <th class="px-4 py-3 text-left font-semibold">Keterangan</th>
                                <th class="px-4 py-3 text-left font-semibold">Kategori</th>
                                <th class="px-4 py-3 text-left font-semibold">Kanal</th>
                                <th class="px-4 py-3 text-right font-semibold">Nominal</th>
                            </tr>
                        </thead>
                        <tbody id="ledgerTableBody" class="divide-y divide-slate-100 bg-white"></tbody>
                    </table>
                </div>
                <div id="ledgerFooterInfo" class="mt-3 text-xs text-slate-500 flex items-center justify-between"></div>
            </div>
        </div>

        <!-- TAB B: TIGA MODEL, SATU SISTEM KEPUTUSAN (SLIDE 11 - 18) -->
        <div id="panelForecast" class="hidden space-y-6">

            <!-- Alur Arsitektur Slide 18 -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-2 mb-4">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            Tiga Model, Satu Sistem Keputusan
                        </span>
                        <h3 class="text-base font-bold text-slate-900 mt-1">Alur Financial Decision Support System</h3>
                    </div>
                    <span class="text-xs text-slate-500">Ubah data menjadi keputusan yang dapat beradaptasi</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="font-bold text-slate-900">1. Data Keuangan</div>
                        <div class="text-slate-500 mt-1">Transaksi historis pemasukan, pengeluaran, & modal usaha.</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="font-bold text-slate-900">2. Prediction Model</div>
                        <div class="text-slate-500 mt-1">Memperkirakan pengeluaran, pemasukan, & potensi kekurangan dana.</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="font-bold text-slate-900">3. Optimization Model</div>
                        <div class="text-slate-500 mt-1">Mengalokasikan pendapatan sesuai tujuan & batasan anggaran.</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="font-bold text-slate-900">4. Adaptability Engine</div>
                        <div class="text-slate-500 mt-1">Menyesuaikan strategi pada kondisi Optimistis, Normal, atau Pesimistis.</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-900 text-white">
                        <div class="font-bold">5. Financial Decision Support</div>
                        <div class="text-slate-300 mt-1">Alternatif keputusan keuangan konkret yang siap diterapkan.</div>
                    </div>
                </div>
            </div>

            <!-- 1. PREDICTION ENGINE + DROPDOWN PILIH MODEL -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 pb-5 border-b border-slate-100">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                                Model 1: Prediction
                            </span>
                            <span id="forecastRecommendedBadge"
                                  class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200">
                                ★ Direkomendasikan untuk Data Anda
                            </span>
                        </div>
                        <h3 id="forecastRecommendedTitle" class="mt-2 text-lg font-bold text-slate-900">-</h3>
                        <p id="forecastRecommendedReason" class="mt-1 text-xs text-slate-600">-</p>
                    </div>

                    <!-- Dropdown Pemilih Model Prediksi -->
                    <div class="w-full lg:w-96 no-print">
                        <label for="forecastModelDropdown" class="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-1.5">
                            Pilih Model Prediksi
                        </label>
                        <select id="forecastModelDropdown" onchange="onForecastModelChanged()"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-slate-50 text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-700">
                        </select>
                    </div>
                </div>

                <!-- KPI Ringkas Prediksi -->
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div class="text-xs text-slate-500">Proyeksi Pemasukan (7 Hari)</div>
                        <div id="predTotalIncome" class="mt-1 text-lg font-bold text-emerald-800">Rp 0</div>
                    </div>
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div class="text-xs text-slate-500">Proyeksi Pengeluaran (7 Hari)</div>
                        <div id="predTotalExpense" class="mt-1 text-lg font-bold text-rose-800">Rp 0</div>
                    </div>
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div class="text-xs text-slate-500">Skor Kecocokan Model</div>
                        <div id="predSuitabilityScore" class="mt-1 text-lg font-bold text-slate-900">0%</div>
                    </div>
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div class="text-xs text-slate-500">Tingkat Error (RMSE / MAPE)</div>
                        <div id="predErrorMetric" class="mt-1 text-lg font-bold text-slate-900">-</div>
                    </div>
                </div>

                <div class="h-72">
                    <canvas id="forecastChart"></canvas>
                </div>

                <!-- Tabel Komparasi Semua Kandidat Model -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Metode Prediksi</th>
                                <th class="px-4 py-3 text-right font-semibold">Error (RMSE)</th>
                                <th class="px-4 py-3 text-right font-semibold">MAPE</th>
                                <th class="px-4 py-3 text-right font-semibold">Estimasi Hari +1</th>
                                <th class="px-4 py-3 text-right font-semibold">Total 7 Hari</th>
                                <th class="px-4 py-3 text-center font-semibold">Status Kecocokan</th>
                            </tr>
                        </thead>
                        <tbody id="forecastModelsBody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <!-- 2. OPTIMIZATION ENGINE (SIMULASI WHAT-IF, TARGET TABUNGAN, PATOKAN 50/30/20, GRAFIK SEBELUM VS SESUDAH) -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-4 border-b border-slate-100">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            Model 2: Optimization (Slide 16 &amp; 18)
                        </span>
                        <h3 class="mt-1.5 text-lg font-bold text-slate-900">Dashboard Optimasi Anggaran &amp; Simulasi What-If</h3>
                        <p class="text-xs text-slate-500">Simulasikan penghematan per kategori, percepatan target tabungan, batas belanja harian aman, dan patokan 50/30/20.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 no-print">
                        <select id="optStrategySelect" onchange="recalculateDecisionSupport()"
                                class="px-3 py-2 rounded-xl border border-slate-300 bg-slate-50 text-xs font-semibold text-slate-800">
                            <option value="balanced" selected>Strategi: Seimbang (Balanced)</option>
                            <option value="aggressive_saving">Strategi: Prioritas Tabungan (Pangkas Jajan)</option>
                            <option value="business_growth">Strategi: Pertumbuhan Modal Usaha (+12%)</option>
                        </select>
                        <span id="optStatusBadge" class="px-3 py-1.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                            Optimal
                        </span>
                    </div>
                </div>

                <!-- 4 KPI Utama Optimasi (Sesuai Referensi Dashboard Optimasi Anggaran) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                            <span>Potensi Penghematan</span>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px]">Efisiensi</span>
                        </div>
                        <div id="optEfficiencyGain" class="mt-2 text-2xl font-extrabold text-emerald-800">Rp 0</div>
                        <div id="optEfficiencySub" class="mt-1 text-xs text-slate-500">Dari pengeluaran Rp 0</div>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                            <span>Proyeksi Sisa Saldo</span>
                            <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 text-[10px]">Surplus</span>
                        </div>
                        <div id="optProjectedSurplus" class="mt-2 text-2xl font-extrabold text-slate-900">Rp 0</div>
                        <div id="optBaselineSurplusSub" class="mt-1 text-xs text-slate-500">Sebelum optimasi: Rp 0</div>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                            <span>Target Tercapai Lebih Cepat</span>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px]">Akselerasi</span>
                        </div>
                        <div id="optGoalFasterDays" class="mt-2 text-2xl font-extrabold text-emerald-800">0 hari</div>
                        <div id="optGoalFasterMonthsSub" class="mt-1 text-xs text-slate-500">- bulan → - bulan</div>
                    </div>

                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
                            <span>Batas Belanja Harian Aman</span>
                            <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px]">Guardrail</span>
                        </div>
                        <div id="optSafeDailyLimit" class="mt-2 text-2xl font-extrabold text-slate-900">Rp 0</div>
                        <div id="optSafeDailySub" class="mt-1 text-xs text-slate-500">Target tabungan: 20%</div>
                    </div>
                </div>

                <!-- Grid Simulasi What-If (Kiri) & Target Tabungan + Patokan 50/30/20 (Kanan) -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Kiri: Simulasi What-If Sliders per Kategori -->
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white flex flex-col justify-between space-y-4">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900">Simulasi What-If</h4>
                                    <p class="text-xs text-slate-500">Geser untuk mengurangi pengeluaran per kategori (0–50%)</p>
                                </div>
                                <button type="button" onclick="resetWhatIfSliders()"
                                        class="px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition no-print">
                                    Reset
                                </button>
                            </div>

                            <div class="mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-print">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-semibold text-slate-600">Target Rasio Tabungan Minimum</span>
                                    <span id="targetSavingsLabel" class="font-bold text-slate-900">20%</span>
                                </div>
                                <input type="range" id="targetSavingsRange" min="5" max="50" step="5" value="20"
                                       oninput="document.getElementById('targetSavingsLabel').textContent = this.value + '%'; document.getElementById('optSafeDailySub').textContent = 'Target tabungan: ' + this.value + '%';"
                                       onchange="recalculateDecisionSupport()"
                                       class="w-full accent-slate-900">
                            </div>

                            <div id="whatIfSlidersContainer" class="space-y-4 max-h-72 overflow-y-auto pr-1">
                                <p class="text-xs text-slate-400">Slider kategori akan muncul setelah data transaksi dimuat.</p>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                            <span class="text-slate-500">Pendapatan Proyeksi Aktif:</span>
                            <span id="optProjectedIncome" class="font-bold text-slate-900">Rp 0</span>
                        </div>
                    </div>

                    <!-- Kanan: Target Tabungan Nominal & Patokan 50/30/20 -->
                    <div class="p-5 rounded-2xl border border-slate-200 bg-white space-y-5">
                        <div>
                            <h4 class="text-sm font-bold text-slate-900">Target Tabungan</h4>
                            <p class="text-xs text-slate-500">Laju menabung dirata-ratakan per 30 hari</p>

                            <div class="mt-3 no-print">
                                <label for="targetGoalNominalInput" class="block text-xs font-semibold text-slate-600 mb-1">
                                    Target nominal (Rp)
                                </label>
                                <input type="number" id="targetGoalNominalInput" value="5000000" min="0" step="250000"
                                       onchange="recalculateDecisionSupport()"
                                       class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-800">
                            </div>

                            <div class="grid grid-cols-2 gap-3 mt-3">
                                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
                                    <div class="text-xs text-slate-500">Saat ini</div>
                                    <div id="goalMonthsCurrent" class="mt-1 text-lg font-extrabold text-slate-900">- bulan</div>
                                    <div id="goalRateCurrent" class="text-xs text-slate-500">Rp 0/bulan</div>
                                </div>
                                <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                                    <div class="text-xs font-semibold text-emerald-800">Dengan penghematan</div>
                                    <div id="goalMonthsOptimized" class="mt-1 text-lg font-extrabold text-emerald-900">- bulan</div>
                                    <div id="goalRateOptimized" class="text-xs text-emerald-700">Rp 0/bulan</div>
                                </div>
                            </div>
                        </div>

                        <!-- Patokan 50/30/20 -->
                        <div class="pt-4 border-t border-slate-100 space-y-3">
                            <div class="flex items-center justify-between">
                                <h5 class="text-xs font-bold uppercase tracking-wider text-slate-700">
                                    Kebutuhan vs Keinginan (% dari pemasukan, patokan 50/30/20)
                                </h5>
                            </div>

                            <!-- Bar Kebutuhan (Maks 50%) -->
                            <div>
                                <div class="flex justify-between text-xs mb-1">
                                    <span class="font-semibold text-slate-700">Kebutuhan</span>
                                    <span id="ruleNeedsText" class="font-bold text-slate-900">Rp 0 · 0%</span>
                                </div>
                                <div class="relative w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div id="ruleNeedsBar" class="h-full bg-rose-600 rounded-full transition-all" style="width: 0%"></div>
                                    <div class="absolute top-0 bottom-0 w-0.5 bg-slate-900" style="left: 50%" title="Patokan Maksimal 50%"></div>
                                </div>
                                <div id="ruleNeedsStatus" class="mt-1 text-[11px] text-slate-500">Patokan maksimal 50%</div>
                            </div>

                            <!-- Bar Keinginan (Maks 30%) -->
                            <div>
                                <div class="flex justify-between text-xs mb-1">
                                    <span class="font-semibold text-slate-700">Keinginan</span>
                                    <span id="ruleWantsText" class="font-bold text-slate-900">Rp 0 · 0%</span>
                                </div>
                                <div class="relative w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div id="ruleWantsBar" class="h-full bg-amber-500 rounded-full transition-all" style="width: 0%"></div>
                                    <div class="absolute top-0 bottom-0 w-0.5 bg-slate-900" style="left: 30%" title="Patokan Maksimal 30%"></div>
                                </div>
                                <div id="ruleWantsStatus" class="mt-1 text-[11px] text-slate-500">Patokan maksimal 30%</div>
                            </div>

                            <!-- Bar Tabungan (Min 20%) -->
                            <div>
                                <div class="flex justify-between text-xs mb-1">
                                    <span class="font-semibold text-slate-700">Tabungan</span>
                                    <span id="ruleSavingsText" class="font-bold text-slate-900">Rp 0 · 0%</span>
                                </div>
                                <div class="relative w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div id="ruleSavingsBar" class="h-full bg-emerald-600 rounded-full transition-all" style="width: 0%"></div>
                                    <div class="absolute top-0 bottom-0 w-0.5 bg-slate-900" style="left: 20%" title="Patokan Minimal 20%"></div>
                                </div>
                                <div id="ruleSavingsStatus" class="mt-1 text-[11px] text-slate-500">Patokan minimal 20%</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Grafik Sebelum vs Sesudah Optimasi + Tabel Rincian Alokasi -->
                <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 pt-2">
                    <div class="lg:col-span-2 p-4 rounded-2xl border border-slate-200 bg-slate-50/40">
                        <h4 class="text-sm font-bold text-slate-900">Sebelum vs Sesudah Optimasi</h4>
                        <p class="text-xs text-slate-500 mb-3">Perbandingan pengeluaran awal vs pagu optimal per kategori</p>
                        <div class="h-60">
                            <canvas id="optimizationCompareChart"></canvas>
                        </div>
                    </div>

                    <div class="lg:col-span-3 overflow-x-auto border border-slate-200 rounded-2xl">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th class="px-3 py-3 text-left font-semibold">Kategori</th>
                                    <th class="px-3 py-3 text-left font-semibold">Kelompok 50/30/20</th>
                                    <th class="px-3 py-3 text-right font-semibold">Baseline</th>
                                    <th class="px-3 py-3 text-right font-semibold">Optimal</th>
                                    <th class="px-3 py-3 text-right font-semibold">Penghematan</th>
                                </tr>
                            </thead>
                            <tbody id="optAllocationsBody" class="divide-y divide-slate-100 bg-white"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 3. ADAPTABILITY ENGINE: SIMULASI MASALAH DI KEMUDIAN HARI (SLIDE 17 & 18) -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-4 border-b border-slate-100">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            Model 3: Adaptability (Slide 17 &amp; 18)
                        </span>
                        <h3 class="mt-1.5 text-lg font-bold text-slate-900">Adaptability Engine &amp; Simulasi Masalah di Kemudian Hari</h3>
                        <p class="text-xs text-slate-500">Uji ketahanan anggaran terhadap guncangan masa depan (pendapatan turun, lonjakan harga, biaya darurat) serta penyesuaian Optimistis, Normal, dan Pesimistis.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-slate-500">Rezim Aktif:</span>
                        <span id="adaptScenarioBadge" class="px-3 py-1 rounded-full text-xs font-bold bg-slate-900 text-white">
                            Normal
                        </span>
                    </div>
                </div>

                <!-- Kontrol Skenario Kondisi & Simulasi Guncangan Masa Depan -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-200/80 no-print">
                    <div>
                        <label for="adaptScenarioSelect" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            1. Mode Respons Kondisi (Slide 17)
                        </label>
                        <select id="adaptScenarioSelect" onchange="recalculateDecisionSupport()"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-sm font-semibold text-slate-800">
                            <option value="auto" selected>Otomatis (Deteksi Pergeseran Data &amp; Guncangan)</option>
                            <option value="optimistic">Optimistis (Kondisi Membaik / Pemasukan +12%)</option>
                            <option value="normal">Normal (Pantau Anggaran &amp; Target Standar)</option>
                            <option value="pessimistic">Pesimistis (Pendapatan Turun / Biaya Meningkat)</option>
                        </select>
                    </div>

                    <div>
                        <label for="adaptShockSelect" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            2. Simulasi Masalah di Kemudian Hari (Stress Test)
                        </label>
                        <select id="adaptShockSelect" onchange="onShockTypeChanged()"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-sm font-semibold text-slate-800">
                            <option value="none" selected>Normal — Tidak Ada Gangguan Eksternal</option>
                            <option value="income_drop_25">Masalah 1: Pendapatan Turun -25% (Order / Omzet Sepi)</option>
                            <option value="inflation_spike_20">Masalah 2: Biaya Kebutuhan Naik +20% (Inflasi / Harga Naik)</option>
                            <option value="emergency_shock">Masalah 3: Biaya Darurat Mendadak (+Rp 1.500.000)</option>
                            <option value="stagflation_crisis">Masalah 4: Krisis Ganda (Pemasukan -20% &amp; Biaya +15%)</option>
                            <option value="custom">Simulasi Kustom (Atur % Pemasukan, Biaya &amp; Dana Darurat)</option>
                        </select>
                    </div>

                    <!-- Parameter Kustom (Muncul saat Simulasi Kustom dipilih) -->
                    <div id="customShockInputs" class="hidden lg:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3 border-t border-slate-200">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Perubahan Pemasukan (%)</label>
                            <input type="number" id="customIncDeltaInput" value="-15" min="-90" max="200" step="5"
                                   onchange="recalculateDecisionSupport()"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm font-semibold">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Kenaikan Pengeluaran (%)</label>
                            <input type="number" id="customExpDeltaInput" value="15" min="-90" max="200" step="5"
                                   onchange="recalculateDecisionSupport()"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm font-semibold">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Biaya Darurat Mendadak (Rp)</label>
                            <input type="number" id="customEmergencyCostInput" value="1000000" min="0" step="100000"
                                   onchange="recalculateDecisionSupport()"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-sm font-semibold">
                        </div>
                    </div>
                </div>

                <!-- Banner Analisis Dampak Masalah & Mitigasi Otomatis -->
                <div id="shockImpactBanner" class="p-4 rounded-2xl border border-slate-200 bg-slate-50 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span id="shockActiveTitle" class="text-sm font-bold text-slate-900">Normal (Tanpa Gangguan Eksternal)</span>
                            <span class="text-xs text-slate-500">• Concept Drift: <strong id="adaptDriftScore">0%</strong></span>
                            <span class="text-xs text-slate-500">• Peluruhan (λ): <strong id="adaptLambdaVal" class="font-mono">0.92</strong></span>
                        </div>
                        <p id="shockActiveDesc" class="text-xs text-slate-600">Arus kas berjalan sesuai tren historis tanpa guncangan tak terduga.</p>
                        <p class="text-xs text-slate-800 pt-1">
                            <span class="font-bold">Strategi Mitigasi Adaptif:</span>
                            <span id="shockMitigationText">-</span>
                        </p>
                    </div>
                    <div class="shrink-0 p-3 rounded-xl bg-white border border-slate-200 text-xs space-y-1 min-w-[210px]">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Pengali Pemasukan:</span>
                            <span id="adaptIncMultText" class="font-bold text-slate-900">1.00x</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Pengali Pengeluaran:</span>
                            <span id="adaptExpMultText" class="font-bold text-slate-900">1.00x</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Beban Darurat:</span>
                            <span id="adaptEmergencyText" class="font-bold text-rose-700">Rp 0</span>
                        </div>
                    </div>
                </div>

                <!-- Tabel Matriks Simulasi 3 Kondisi Slide 17 (Optimistis, Normal, Pesimistis) -->
                <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Skenario Kondisi (Slide 17)</th>
                                <th class="px-4 py-3 text-right font-semibold">Proyeksi Pemasukan</th>
                                <th class="px-4 py-3 text-right font-semibold">Proyeksi Pengeluaran</th>
                                <th class="px-4 py-3 text-right font-semibold">Sisa Saldo / Surplus</th>
                                <th class="px-4 py-3 text-right font-semibold">Rasio Tabungan</th>
                                <th class="px-4 py-3 text-center font-semibold">Status Ketahanan</th>
                            </tr>
                        </thead>
                        <tbody id="adaptScenarioMatrixBody" class="divide-y divide-slate-100 bg-white"></tbody>
                    </table>
                </div>
            </div>

            <!-- 4. OUTPUT AKHIR: FINANCIAL DECISION SUPPORT (SLIDE 18) -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6">
                <div class="mb-4">
                    <span class="text-xs font-semibold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-slate-900 text-white">
                        Output: Financial Decision Support
                    </span>
                    <h3 class="mt-1.5 text-base font-bold text-slate-900">Alternatif Keputusan Keuangan yang Dapat Diterapkan</h3>
                    <p class="text-xs text-slate-500">Rekomendasi otomatis hasil penggabungan model Prediction, Optimization, dan Adaptability.</p>
                </div>
                <div id="decisionCardsContainer" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
            </div>
        </div>

        <!-- TAB C: RIWAYAT -->
        <div id="panelHistory" class="hidden bg-white rounded-2xl border border-slate-200 p-6">
            <div class="mb-4">
                <h3 class="text-base font-bold text-slate-900">Riwayat Analisis Tersimpan</h3>
                <p class="text-xs text-slate-500">Buka kembali laporan sebelumnya atau hapus riwayat yang tidak diperlukan.</p>
            </div>
            <div id="historyListContainer" class="divide-y divide-slate-200"></div>
        </div>
    </section>
</main>

<!-- PROFILE & CURRENCY MODAL -->
<div id="profileModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 shadow-xl">
        <div class="flex items-center justify-between pb-3 border-b border-slate-200">
            <h3 class="text-base font-bold text-slate-900">Pengaturan Profil & Mata Uang</h3>
            <button type="button" onclick="closeProfileModal()" class="text-slate-400 hover:text-slate-700 text-lg font-bold">&times;</button>
        </div>

        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Nama Tampilan</label>
                <input type="text" name="name" value="{{ $user->name }}" required
                       class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Foto Profil (JPG / PNG / WebP)</label>
                <input type="file" name="avatar" accept="image/*"
                       class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-slate-100 file:text-slate-800 file:font-semibold">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Mata Uang Utama (Konversi Frankfurter API)</label>
                <select name="preferred_currency" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm bg-white">
                    @foreach(['IDR' => 'IDR — Rupiah Indonesia', 'USD' => 'USD — US Dollar', 'EUR' => 'EUR — Euro', 'SGD' => 'SGD — Singapore Dollar', 'MYR' => 'MYR — Malaysian Ringgit', 'JPY' => 'JPY — Japanese Yen'] as $code => $label)
                        <option value="{{ $code }}" {{ $preferredCurrency === $code ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-100">
                <button type="button" onclick="closeProfileModal()" class="px-4 py-2 rounded-xl border border-slate-300 text-sm text-slate-700">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 text-white text-sm font-semibold">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
let DISPLAY_CURRENCY = @json($preferredCurrency);
let DISPLAY_RATE_FROM_IDR = Number(@json($rateFromIdr)) || 1;
let INITIAL_HISTORIES = @json($histories);

let uploadedRawState = {
    filename: '',
    headers: [],
    sheets: [],
    rows: [],
    suggestedMapping: {}
};

let activeAnalysis = null;
let selectedPeriodKey = 'ALL';
let selectedChannelKey = 'ALL';
let selectedCategoryKey = 'ALL';
let selectedForecastModelKey = null;
let currentIntelligenceState = null;
let whatIfCutsState = {};

let cashflowChartInstance = null;
let categoryChartInstance = null;
let forecastChartInstance = null;
let optCompareChartInstance = null;

const PALETTE = {
    slate: '#1E293B',
    sage: '#2E7D6B',
    terracotta: '#C0564B',
    indigo: '#4F6D8A',
    amber: '#B7791F',
    stone: '#78716C',
    tealMuted: '#3B7A75',
    plumMuted: '#6D597A'
};
const CHART_SERIES_COLORS = [
    PALETTE.slate, PALETTE.sage, PALETTE.terracotta, PALETTE.indigo,
    PALETTE.amber, PALETTE.stone, PALETTE.tealMuted, PALETTE.plumMuted
];

function formatMoney(amountInBase, baseCurrency = 'IDR') {
    let val = Number(amountInBase) || 0;
    if (baseCurrency === 'IDR' && DISPLAY_CURRENCY !== 'IDR') {
        val = val * DISPLAY_RATE_FROM_IDR;
    }
    const decimals = (DISPLAY_CURRENCY === 'IDR' || DISPLAY_CURRENCY === 'JPY') ? 0 : 2;
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: DISPLAY_CURRENCY,
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
    }).format(val);
}

function showAlert(msg, isError = true) {
    const el = document.getElementById('globalAlert');
    el.textContent = msg;
    el.className = isError
        ? 'mb-6 p-4 rounded-xl border text-sm bg-rose-50 border-rose-200 text-rose-900'
        : 'mb-6 p-4 rounded-xl border text-sm bg-emerald-50 border-emerald-200 text-emerald-900';
    el.classList.remove('hidden');
}

function hideAlert() {
    document.getElementById('globalAlert').classList.add('hidden');
}

function goToStep(stepNum) {
    [1, 2, 3].forEach(n => {
        const sec = document.getElementById('stepSection' + n);
        const pill = document.getElementById('stepPill' + n);
        if (n === stepNum) {
            sec.classList.remove('hidden');
            pill.className = 'flex items-center gap-3 px-4 py-3 rounded-xl border text-left transition bg-slate-900 text-white border-slate-900';
        } else {
            sec.classList.add('hidden');
            pill.className = 'flex items-center gap-3 px-4 py-3 rounded-xl border text-left transition bg-white text-slate-600 border-slate-200';
        }
    });
}

function switchMainView(tabName) {
    if (!activeAnalysis && tabName === 'history') {
        goToStep(3);
        switchReportTab('history');
        renderHistoryList(INITIAL_HISTORIES);
        return;
    }
    if (activeAnalysis) {
        goToStep(3);
        switchReportTab(tabName);
    }
}

function switchReportTab(tabName) {
    const tabs = {
        report: ['tabBtnReport', 'panelReport'],
        forecast: ['tabBtnForecast', 'panelForecast'],
        history: ['tabBtnHistory', 'panelHistory']
    };
    Object.entries(tabs).forEach(([key, [btnId, panelId]]) => {
        const btn = document.getElementById(btnId);
        const panel = document.getElementById(panelId);
        if (key === tabName) {
            btn.className = 'px-4 py-2 rounded-xl text-sm font-semibold bg-slate-900 text-white transition';
            panel.classList.remove('hidden');
        } else {
            btn.className = 'px-4 py-2 rounded-xl text-sm font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition';
            panel.classList.add('hidden');
        }
    });
    if (tabName === 'history') {
        fetchHistories();
    }
}

document.getElementById('spreadsheetFileInput').addEventListener('change', async function (e) {
    const file = e.target.files[0];
    if (!file) return;
    hideAlert();

    const lowerName = file.name.toLowerCase();
    const isExcel = lowerName.endsWith('.xlsx') || lowerName.endsWith('.xls');

    try {
        if (isExcel && typeof XLSX !== 'undefined') {
            const buffer = await file.arrayBuffer();
            const workbook = XLSX.read(buffer, { type: 'array', cellDates: false });
            let combinedRows = [];
            let masterHeaders = [];
            const allSheetNames = workbook.SheetNames || [];
            let parsedSheetNames = [];

            const headerKeywords = ['tanggal', 'tgl', 'date', 'nominal', 'jumlah', 'amount', 'tipe', 'type', 'kategori', 'category', 'keterangan', 'nama transaksi', 'metode'];

            const detectHeaderRowIndex = (matrix) => {
                let bestIdx = -1;
                let bestScore = 0;
                const limit = Math.min(matrix.length, 25);
                for (let i = 0; i < limit; i++) {
                    const row = matrix[i] || [];
                    let score = 0;
                    let hasDateCol = false;
                    let hasAmountCol = false;
                    row.forEach(cell => {
                        const val = String(cell ?? '').toLowerCase().trim();
                        if (!val) return;
                        if (headerKeywords.some(k => val === k || val.includes(k))) {
                            score++;
                        }
                        if (/^(tanggal|tgl|date|waktu)$/.test(val)) hasDateCol = true;
                        if (/(nominal|jumlah|amount|total)/.test(val) && !val.includes('saldo')) hasAmountCol = true;
                    });
                    if (hasDateCol && hasAmountCol && score > bestScore) {
                        bestScore = score;
                        bestIdx = i;
                    }
                }
                return bestScore >= 2 ? bestIdx : -1;
            };

            const normalizeColName = (col) => {
                const l = String(col ?? '').toLowerCase().trim();
                if (/^(tanggal|tgl|date|waktu)$/.test(l)) return 'Tanggal';
                if (/^(nama transaksi|keterangan|deskripsi|uraian|catatan)$/.test(l)) return 'Keterangan';
                if (/^(kategori|category)$/.test(l)) return 'Kategori';
                if (/^(tipe transaksi|tipe|type|jenis transaksi|jenis)$/.test(l)) return 'Tipe Transaksi';
                if (/^(metode bayar|metode pembayaran|metode|kanal|channel)$/.test(l)) return 'Metode Bayar';
                if (/^(nominal|jumlah|amount)$/.test(l)) return 'Nominal';
                return String(col ?? '').trim();
            };

            allSheetNames.forEach(sheetName => {
                const lowerSheet = sheetName.toLowerCase();
                // Lewati sheet khusus model peramalan/ringkasan statistik agar tidak merusak data transaksi mentah
                if (allSheetNames.length > 1 && /(model|regresi|moving average|exponential|ringkasan|reakap|rekapan 3|pengluaran & pemasukan)/.test(lowerSheet)) {
                    return;
                }

                const ws = workbook.Sheets[sheetName];
                const matrix = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '', raw: true });
                if (!matrix || matrix.length < 2) return;

                const headerIdx = detectHeaderRowIndex(matrix);
                if (headerIdx === -1) return;

                const rawHeaderRow = matrix[headerIdx];
                // Ambil hanya blok kolom tabel transaksi utama (berhenti saat ketemu kolom kosong pemisah tabel ringkasan kanan)
                const activeColIndices = [];
                const colMap = {};
                for (let c = 0; c < rawHeaderRow.length; c++) {
                    const cellText = String(rawHeaderRow[c] ?? '').trim();
                    if (cellText === '') {
                        if (activeColIndices.length >= 3) break;
                        continue;
                    }
                    const normName = normalizeColName(cellText);
                    if (!Object.values(colMap).includes(normName)) {
                        activeColIndices.push(c);
                        colMap[c] = normName;
                        if (!masterHeaders.includes(normName)) {
                            masterHeaders.push(normName);
                        }
                    }
                }

                if (activeColIndices.length < 3) return;

                let sheetAddedCount = 0;
                for (let r = headerIdx + 1; r < matrix.length; r++) {
                    const rowArr = matrix[r] || [];
                    const obj = {};
                    let hasAnyVal = false;
                    activeColIndices.forEach(c => {
                        let rawCell = rowArr[c];
                        let val = '';
                        if (rawCell !== undefined && rawCell !== null && rawCell !== '') {
                            if (colMap[c] === 'Tanggal' && typeof rawCell === 'number' && rawCell > 25569 && rawCell < 60000 && XLSX.SSF && XLSX.SSF.parse_date_code) {
                                const dt = XLSX.SSF.parse_date_code(rawCell);
                                if (dt && dt.y && dt.m && dt.d) {
                                    val = `${dt.y}-${String(dt.m).padStart(2, '0')}-${String(dt.d).padStart(2, '0')}`;
                                } else {
                                    val = String(rawCell).trim();
                                }
                            } else {
                                val = String(rawCell).trim();
                            }
                        }
                        obj[colMap[c]] = val;
                        if (val !== '') hasAnyVal = true;
                    });
                    if (!hasAnyVal) continue;
                    obj._sheet_name = sheetName;
                    combinedRows.push(obj);
                    sheetAddedCount++;
                }

                if (sheetAddedCount > 0) {
                    parsedSheetNames.push(sheetName);
                }
            });

            if (combinedRows.length === 0) {
                showAlert('File Excel kosong atau tidak ditemukan tabel transaksi (Tanggal, Tipe, Nominal) pada sheet mana pun.');
                return;
            }

            if (!masterHeaders.includes('_sheet_name')) {
                masterHeaders.push('_sheet_name');
            }

            uploadedRawState = {
                filename: file.name,
                headers: masterHeaders,
                sheets: parsedSheetNames.length ? parsedSheetNames : allSheetNames,
                rows: combinedRows,
                suggestedMapping: autoGuessMapping(masterHeaders)
            };
            populateMappingStep();
            goToStep(2);
        } else {
            const formData = new FormData();
            formData.append('file', file);

            const res = await fetch('/app-api/datasets/preview', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
                body: formData
            });
            const data = await res.json();
            if (!res.ok) {
                showAlert(data.message || 'Gagal membaca file.');
                return;
            }

            uploadedRawState = {
                filename: data.filename,
                headers: data.headers,
                sheets: data.sheets || ['CSV'],
                rows: data.all_rows,
                suggestedMapping: data.suggested_mapping || autoGuessMapping(data.headers)
            };
            populateMappingStep();
            goToStep(2);
        }
    } catch (err) {
        showAlert('Terjadi kesalahan saat membaca file: ' + err.message);
    } finally {
        e.target.value = '';
    }
});

function autoGuessMapping(headers) {
    const map = { date: '', description: '', category: '', type: '', amount: '', channel: '' };
    const usable = headers.filter(h => h !== '_sheet_name');

    const findExact = (candidates) => {
        for (const c of candidates) {
            const hit = usable.find(h => h.toLowerCase().trim() === c);
            if (hit) return hit;
        }
        return '';
    };

    map.date = findExact(['tanggal', 'date', 'tgl', 'waktu']);
    map.type = findExact(['tipe transaksi', 'tipe', 'type', 'jenis', 'jenis transaksi', 'arus']);
    map.amount = findExact(['nominal', 'jumlah', 'amount', 'total', 'nilai']);
    map.category = findExact(['kategori', 'category', 'sub kategori']);
    map.channel = findExact(['metode bayar', 'kanal', 'channel', 'metode', 'pembayaran', 'akun', 'dompet']);
    map.description = findExact(['keterangan', 'deskripsi', 'description', 'uraian', 'catatan']);

    usable.forEach(h => {
        const l = h.toLowerCase().trim();
        if (!map.date && /(tanggal|tgl|date|waktu)/.test(l)) map.date = h;
        else if (!map.type && /(tipe|type|jenis|arus|status)/.test(l)) map.type = h;
        else if (!map.amount && !l.includes('saldo') && /(nominal|jumlah|amount|total|harga|nilai|rp)/.test(l)) map.amount = h;
        else if (!map.category && /(kategori|category|pos|grup)/.test(l)) map.category = h;
        else if (!map.channel && /(kanal|channel|metode|wallet|dompet|akun|bank)/.test(l)) map.channel = h;
        else if (!map.description && /(keterangan|deskripsi|desc|uraian|catatan|item|transaksi)/.test(l)) map.description = h;
    });

    if (!map.date && usable[0]) map.date = usable[0];
    if (!map.description && usable[1]) map.description = usable[1];
    if (!map.amount && usable.length) map.amount = usable[usable.length - 1];
    return map;
}

function populateMappingStep() {
    document.getElementById('mappingFilename').textContent = uploadedRawState.filename;
    document.getElementById('mappingRowCount').textContent = uploadedRawState.rows.length;
    document.getElementById('reportTitleInput').value = uploadedRawState.filename.replace(/\.(xlsx|xls|csv)$/i, '');

    const lowerHeaders = uploadedRawState.headers.map(h => h.toLowerCase().trim());
    const hasSplitCols = lowerHeaders.includes('nominal masuk') && lowerHeaders.includes('nominal keluar');
    const noticeEl = document.getElementById('splitColumnNotice');
    if (hasSplitCols) noticeEl.classList.remove('hidden');
    else noticeEl.classList.add('hidden');

    const badgesEl = document.getElementById('detectedSheetsBadges');
    badgesEl.innerHTML = uploadedRawState.sheets.map(s =>
        `<span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">Sheet: ${escapeHtml(s)}</span>`
    ).join('');

    const selectIds = [
        ['mapDate', 'date'],
        ['mapAmount', 'amount'],
        ['mapType', 'type'],
        ['mapDescription', 'description'],
        ['mapCategory', 'category'],
        ['mapChannel', 'channel']
    ];

    selectIds.forEach(([elId, key]) => {
        const sel = document.getElementById(elId);
        let opts = '<option value="">-- Abaikan / Otomatis --</option>';
        uploadedRawState.headers.forEach(h => {
            const label = h === '_sheet_name' ? 'Nama Sheet Excel (_sheet_name)' : h;
            const selected = uploadedRawState.suggestedMapping[key] === h ? 'selected' : '';
            opts += `<option value="${escapeHtml(h)}" ${selected}>${escapeHtml(label)}</option>`;
        });
        sel.innerHTML = opts;
    });

    const displayHeaders = uploadedRawState.headers.slice(0, 8);
    document.getElementById('previewTableHead').innerHTML =
        '<tr>' + displayHeaders.map(h => `<th class="px-3 py-2 text-left font-semibold">${escapeHtml(h === '_sheet_name' ? 'Sheet' : h)}</th>`).join('') + '</tr>';

    const sampleSlice = uploadedRawState.rows.slice(0, 6);
    document.getElementById('previewTableBody').innerHTML = sampleSlice.map(row =>
        '<tr>' + displayHeaders.map(h => `<td class="px-3 py-2 text-slate-700 whitespace-nowrap">${escapeHtml(String(row[h] ?? ''))}</td>`).join('') + '</tr>'
    ).join('');
}

async function submitMappingAndAnalyze() {
    hideAlert();
    const btn = document.getElementById('btnProcessDataset');
    btn.disabled = true;
    btn.textContent = 'Memproses Decision Support...';

    const payload = {
        title: document.getElementById('reportTitleInput').value,
        original_filename: uploadedRawState.filename,
        base_currency: document.getElementById('baseCurrencySelect').value,
        sheets: uploadedRawState.sheets,
        remove_outliers: document.getElementById('removeOutliersCheckbox').checked,
        mapping: {
            date: document.getElementById('mapDate').value,
            amount: document.getElementById('mapAmount').value,
            type: document.getElementById('mapType').value,
            description: document.getElementById('mapDescription').value,
            category: document.getElementById('mapCategory').value,
            channel: document.getElementById('mapChannel').value
        },
        rows: uploadedRawState.rows
    };

    try {
        const res = await fetch('/app-api/datasets/analyze', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!res.ok) {
            showAlert(data.message || 'Gagal menganalisis data.');
            return;
        }

        activateAnalysisResult(data);
        fetchHistories();
    } catch (err) {
        showAlert('Terjadi kesalahan jaringan: ' + err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Jalankan Analisis & Decision Support';
    }
}

async function loadSampleTwoMonths() {
    hideAlert();
    const sampleRows = [
        { Tanggal: '2026-10-01', 'Tipe Transaksi': 'Masuk', Kategori: 'Uang Mingguan', 'Metode Bayar': 'E-Wallet', Keterangan: 'Uang Sisa', Nominal: 40000, 'Nominal Masuk': 40000, 'Nominal Keluar': 0, _sheet_name: 'Oktober 2026' },
        { Tanggal: '2026-10-04', 'Tipe Transaksi': 'Masuk', Kategori: 'Uang Mingguan', 'Metode Bayar': 'CASH', Keterangan: 'Uang Mingguan + Kondangan', Nominal: 150000, 'Nominal Masuk': 150000, 'Nominal Keluar': 0, _sheet_name: 'Oktober 2026' },
        { Tanggal: '2026-10-04', 'Tipe Transaksi': 'Keluar', Kategori: 'Kebutuhan', 'Metode Bayar': 'CASH', Keterangan: 'Amplop Kondangan', Nominal: 50000, 'Nominal Masuk': 0, 'Nominal Keluar': 50000, _sheet_name: 'Oktober 2026' },
        { Tanggal: '2026-10-05', 'Tipe Transaksi': 'Keluar', Kategori: 'Jajan', 'Metode Bayar': 'E-Wallet', Keterangan: 'Nasi Padang', Nominal: 15000, 'Nominal Masuk': 0, 'Nominal Keluar': 15000, _sheet_name: 'Oktober 2026' },
        { Tanggal: '2026-10-11', 'Tipe Transaksi': 'Masuk', Kategori: 'Penghasilan', 'Metode Bayar': 'E-Wallet', Keterangan: 'Jual Item Game', Nominal: 55000, 'Nominal Masuk': 55000, 'Nominal Keluar': 0, _sheet_name: 'Oktober 2026' },
        { Tanggal: '2026-10-12', 'Tipe Transaksi': 'Masuk', Kategori: 'Uang Mingguan', 'Metode Bayar': 'CASH', Keterangan: 'Uang Mingguan', Nominal: 100000, 'Nominal Masuk': 100000, 'Nominal Keluar': 0, _sheet_name: 'Oktober 2026' },
        { Tanggal: '2026-10-31', 'Tipe Transaksi': 'Keluar', Kategori: 'Kebutuhan', 'Metode Bayar': 'CASH', Keterangan: 'Bensin', Nominal: 40000, 'Nominal Masuk': 0, 'Nominal Keluar': 40000, _sheet_name: 'Oktober 2026' },

        { Tanggal: '2026-11-02', 'Tipe Transaksi': 'Masuk', Kategori: 'Uang Mingguan', 'Metode Bayar': 'CASH', Keterangan: 'Uang Mingguan', Nominal: 100000, 'Nominal Masuk': 100000, 'Nominal Keluar': 0, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-11', 'Tipe Transaksi': 'Masuk', Kategori: 'Penghasilan', 'Metode Bayar': 'SeaBank', Keterangan: 'Menjual Item Game', Nominal: 467000, 'Nominal Masuk': 467000, 'Nominal Keluar': 0, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-11', 'Tipe Transaksi': 'Keluar', Kategori: 'Modal Usaha', 'Metode Bayar': 'SeaBank', Keterangan: 'Membeli Item Game', Nominal: 445500, 'Nominal Masuk': 0, 'Nominal Keluar': 445500, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-12', 'Tipe Transaksi': 'Masuk', Kategori: 'Penghasilan', 'Metode Bayar': 'SeaBank', Keterangan: 'Menjual Item Game', Nominal: 910000, 'Nominal Masuk': 910000, 'Nominal Keluar': 0, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-12', 'Tipe Transaksi': 'Keluar', Kategori: 'Modal Usaha', 'Metode Bayar': 'SeaBank', Keterangan: 'Membeli Item Game', Nominal: 850500, 'Nominal Masuk': 0, 'Nominal Keluar': 850500, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-13', 'Tipe Transaksi': 'Masuk', Kategori: 'Penghasilan', 'Metode Bayar': 'SeaBank', Keterangan: 'Menjual Item Game', Nominal: 1000000, 'Nominal Masuk': 1000000, 'Nominal Keluar': 0, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-14', 'Tipe Transaksi': 'Keluar', Kategori: 'Jajan', 'Metode Bayar': 'QRIS', Keterangan: 'Ayam DKriuk', Nominal: 20000, 'Nominal Masuk': 0, 'Nominal Keluar': 20000, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-17', 'Tipe Transaksi': 'Masuk', Kategori: 'Penghasilan', 'Metode Bayar': 'SeaBank', Keterangan: 'Menjual Item Game', Nominal: 900000, 'Nominal Masuk': 900000, 'Nominal Keluar': 0, _sheet_name: 'November 2026' },
        { Tanggal: '2026-11-17', 'Tipe Transaksi': 'Keluar', Kategori: 'Modal Usaha', 'Metode Bayar': 'SeaBank', Keterangan: 'Membeli Item Game', Nominal: 650000, 'Nominal Masuk': 0, 'Nominal Keluar': 650000, _sheet_name: 'November 2026' }
    ];

    uploadedRawState = {
        filename: 'Data_Keuangan_Fradith_Rapih-v5.xlsx',
        headers: ['Tanggal', 'Tipe Transaksi', 'Kategori', 'Metode Bayar', 'Keterangan', 'Nominal', 'Nominal Masuk', 'Nominal Keluar', '_sheet_name'],
        sheets: ['Oktober 2026', 'November 2026'],
        rows: sampleRows,
        suggestedMapping: autoGuessMapping(['Tanggal', 'Tipe Transaksi', 'Kategori', 'Metode Bayar', 'Keterangan', 'Nominal', 'Nominal Masuk', 'Nominal Keluar'])
    };

    populateMappingStep();
    await submitMappingAndAnalyze();
}

function activateAnalysisResult(data) {
    activeAnalysis = data;
    selectedPeriodKey = 'ALL';
    selectedChannelKey = 'ALL';
    selectedCategoryKey = 'ALL';
    selectedForecastModelKey = null;
    currentIntelligenceState = null;

    document.getElementById('activeReportTitle').textContent = data.title || 'Laporan Keuangan';
    const sheets = data.sheets_detected || [];
    document.getElementById('activeSheetsBadge').textContent =
        sheets.length > 1 ? `${sheets.length} Sheet: ${sheets.join(', ')}` : (sheets[0] || '1 Sheet');

    const stats = data.cleaning_stats || {};
    document.getElementById('activeCleaningInfo').textContent =
        `Total ${stats.valid_count || 0} transaksi valid diproses (dari ${stats.raw_count || 0} baris mentah` +
        (stats.removed_outliers ? `, ${stats.removed_outliers} outlier disaring` : '') + ').';

    const months = data.available_months || [];
    const periodContainer = document.getElementById('periodFilterButtons');
    let periodHtml = `
        <button type="button" data-period="ALL" onclick="selectPeriodFilter('ALL')"
                class="period-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white transition">
            Semua Bulan (Gabungan)
        </button>
    `;
    months.forEach(m => {
        periodHtml += `
            <button type="button" data-period="${escapeHtml(m.key)}" onclick="selectPeriodFilter('${escapeHtml(m.key)}')"
                    class="period-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition">
                ${escapeHtml(m.label)} (${m.count})
            </button>
        `;
    });
    periodContainer.innerHTML = periodHtml;

    const rows = data.cleaned_rows || [];
    const uniqueChannels = [...new Set(rows.map(r => r.channel).filter(Boolean))];
    document.getElementById('channelFilterSelect').innerHTML =
        '<option value="ALL">Semua Kanal / Metode</option>' +
        uniqueChannels.map(ch => `<option value="${escapeHtml(ch)}">${escapeHtml(ch)}</option>`).join('');

    const uniqueCategories = [...new Set(rows.map(r => r.category).filter(Boolean))];
    document.getElementById('categoryFilterSelect').innerHTML =
        '<option value="ALL">Semua Kategori</option>' +
        uniqueCategories.map(cat => `<option value="${escapeHtml(cat)}">${escapeHtml(cat)}</option>`).join('');

    goToStep(3);
    switchReportTab('report');
    refreshReportAndForecastView();
}

function selectPeriodFilter(periodKey) {
    selectedPeriodKey = periodKey;
    selectedForecastModelKey = null;
    currentIntelligenceState = null;
    document.querySelectorAll('.period-btn').forEach(btn => {
        if (btn.getAttribute('data-period') === periodKey) {
            btn.className = 'period-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white transition';
        } else {
            btn.className = 'period-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition';
        }
    });
    refreshReportAndForecastView();
}

function onFilterChanged() {
    selectedChannelKey = document.getElementById('channelFilterSelect').value;
    selectedCategoryKey = document.getElementById('categoryFilterSelect').value;
    refreshReportAndForecastView();
}

function getFilteredRows() {
    if (!activeAnalysis) return [];
    return (activeAnalysis.cleaned_rows || []).filter(r => {
        const matchMonth = selectedPeriodKey === 'ALL' || r.month_key === selectedPeriodKey;
        const matchChannel = selectedChannelKey === 'ALL' || r.channel === selectedChannelKey;
        const matchCategory = selectedCategoryKey === 'ALL' || r.category === selectedCategoryKey;
        return matchMonth && matchChannel && matchCategory;
    });
}

function refreshReportAndForecastView() {
    if (!activeAnalysis) return;
    const baseCurrency = activeAnalysis.base_currency || 'IDR';
    const filteredRows = getFilteredRows();

    let totalIncome = 0, totalExpense = 0, incomeCount = 0, expenseCount = 0;
    const dailyMap = {};
    const categoryMap = {};
    const channelMap = {};

    filteredRows.forEach(r => {
        const amt = Number(r.amount) || 0;
        const isInc = r.type === 'income';
        if (isInc) { totalIncome += amt; incomeCount++; }
        else { totalExpense += amt; expenseCount++; }

        if (!dailyMap[r.date]) dailyMap[r.date] = { date: r.date, income: 0, expense: 0, net: 0 };
        if (isInc) dailyMap[r.date].income += amt;
        else dailyMap[r.date].expense += amt;
        dailyMap[r.date].net = dailyMap[r.date].income - dailyMap[r.date].expense;

        const cKey = r.type + '::' + r.category;
        if (!categoryMap[cKey]) categoryMap[cKey] = { category: r.category, type: r.type, total: 0, count: 0 };
        categoryMap[cKey].total += amt;
        categoryMap[cKey].count++;

        if (!channelMap[r.channel]) channelMap[r.channel] = { channel: r.channel, income: 0, expense: 0, net: 0 };
        if (isInc) channelMap[r.channel].income += amt;
        else channelMap[r.channel].expense += amt;
        channelMap[r.channel].net = channelMap[r.channel].income - channelMap[r.channel].expense;
    });

    const netCash = totalIncome - totalExpense;
    const savingsRate = totalIncome > 0 ? ((netCash / totalIncome) * 100).toFixed(1) : '0.0';
    const dailyList = Object.values(dailyMap).sort((a, b) => a.date.localeCompare(b.date));
    let running = 0;
    dailyList.forEach(d => { running += d.net; d.cumulative = running; });

    const avgDailyExpense = dailyList.length > 0 ? (totalExpense / dailyList.length) : 0;

    const expenseCats = Object.values(categoryMap).filter(c => c.type === 'expense').sort((a, b) => b.total - a.total);
    const allCatsSorted = Object.values(categoryMap).sort((a, b) => b.total - a.total);

    document.getElementById('kpiIncome').textContent = formatMoney(totalIncome, baseCurrency);
    document.getElementById('kpiIncomeSub').textContent = `${incomeCount} transaksi pemasukan`;

    document.getElementById('kpiExpense').textContent = formatMoney(totalExpense, baseCurrency);
    document.getElementById('kpiExpenseSub').textContent = `Rata-rata ${formatMoney(avgDailyExpense, baseCurrency)} / hari aktif`;

    const netEl = document.getElementById('kpiNet');
    netEl.textContent = formatMoney(netCash, baseCurrency);
    netEl.className = netCash >= 0
        ? 'mt-2 text-2xl font-bold text-emerald-800'
        : 'mt-2 text-2xl font-bold text-rose-800';
    document.getElementById('kpiSavingsRate').textContent = `Rasio Tabungan (Savings Rate): ${savingsRate}%`;

    const topCat = expenseCats[0];
    document.getElementById('kpiTopCategory').textContent = topCat ? topCat.category : '-';
    const topPct = (topCat && totalExpense > 0) ? ((topCat.total / totalExpense) * 100).toFixed(1) : '0.0';
    document.getElementById('kpiTopCategoryAmount').textContent = topCat
        ? `${formatMoney(topCat.total, baseCurrency)} (${topPct}% dari pengeluaran)`
        : 'Belum ada pengeluaran';

    renderMonthComparisonCard(baseCurrency);
    renderCashflowChart(dailyList, baseCurrency);
    renderCategoryDoughnut(expenseCats, baseCurrency);

    document.getElementById('categorySummaryBody').innerHTML = allCatsSorted.length
        ? allCatsSorted.map(c => {
            const denom = c.type === 'income' ? totalIncome : totalExpense;
            const pct = denom > 0 ? ((c.total / denom) * 100).toFixed(1) : '0.0';
            const badge = c.type === 'income'
                ? '<span class="px-2 py-0.5 rounded-md text-xs font-medium bg-emerald-50 text-emerald-800">Pemasukan</span>'
                : '<span class="px-2 py-0.5 rounded-md text-xs font-medium bg-rose-50 text-rose-800">Pengeluaran</span>';
            return `
                <tr>
                    <td class="px-3 py-2.5 font-medium text-slate-800">${escapeHtml(c.category)}</td>
                    <td class="px-3 py-2.5">${badge}</td>
                    <td class="px-3 py-2.5 text-right font-semibold text-slate-900">${formatMoney(c.total, baseCurrency)}</td>
                    <td class="px-3 py-2.5 text-right text-slate-500">${pct}%</td>
                </tr>
            `;
        }).join('')
        : '<tr><td colspan="4" class="px-3 py-4 text-center text-slate-400">Tidak ada data kategori.</td></tr>';

    const channelList = Object.values(channelMap);
    document.getElementById('channelSummaryBody').innerHTML = channelList.length
        ? channelList.map(ch => `
            <tr>
                <td class="px-3 py-2.5 font-medium text-slate-800">${escapeHtml(ch.channel)}</td>
                <td class="px-3 py-2.5 text-right text-emerald-800 font-medium">${formatMoney(ch.income, baseCurrency)}</td>
                <td class="px-3 py-2.5 text-right text-rose-800 font-medium">${formatMoney(ch.expense, baseCurrency)}</td>
                <td class="px-3 py-2.5 text-right font-bold text-slate-900">${formatMoney(ch.net, baseCurrency)}</td>
            </tr>
        `).join('')
        : '<tr><td colspan="4" class="px-3 py-4 text-center text-slate-400">Tidak ada data kanal.</td></tr>';

    renderLedgerTable();

    // Update Financial Health Score & Executive Summary in Tab A
    const burnRate = totalIncome > 0 ? Math.min(999, Math.round((totalExpense / totalIncome) * 100)) : 100;
    const rawHealth = totalIncome > 0
        ? Math.max(0, Math.min(100, Math.round((Number(savingsRate) * 2.2) + (netCash > 0 ? 35 : 5) - Math.max(0, burnRate - 80))))
        : 0;
    const healthLabel = rawHealth >= 75 ? 'Sangat Sehat (Surplus Kuat)' : (rawHealth >= 50 ? 'Cukup Sehat (Perlu Optimasi)' : 'Waspada (Defisit / Tipis)');
    const healthColor = rawHealth >= 75 ? 'text-emerald-700' : (rawHealth >= 50 ? 'text-amber-700' : 'text-rose-700');

    const hsValEl = document.getElementById('healthScoreValue');
    const hsLblEl = document.getElementById('healthScoreLabel');
    const hsBurnEl = document.getElementById('healthBurnRate');
    const hsDaysEl = document.getElementById('healthEmergencyMonths');
    const execTextEl = document.getElementById('executiveNarrativeText');

    if (hsValEl) {
        hsValEl.textContent = rawHealth;
        hsLblEl.textContent = healthLabel;
        hsLblEl.className = `mt-1 text-xs font-semibold ${healthColor}`;
        hsBurnEl.textContent = `${burnRate}%`;
        const avgDaily = dailyList.length > 0 ? (totalExpense / dailyList.length) : 0;
        const runwayDays = (avgDaily > 0 && netCash > 0) ? Math.round(netCash / avgDaily) : 0;
        hsDaysEl.textContent = `Ketahanan Kas: ${runwayDays} hari`;

        const topCatName = expenseCats[0]?.category || '-';
        const topCatPct = totalExpense > 0 && expenseCats[0] ? Math.round((expenseCats[0].total / totalExpense) * 100) : 0;
        execTextEl.textContent = netCash >= 0
            ? `Pada periode ini Anda membukukan surplus bersih ${formatMoney(netCash, baseCurrency)} (rasio tabungan ${savingsRate}%). Pos pengeluaran terbesar berada pada kategori "${topCatName}" (${topCatPct}% dari total pengeluaran). Gunakan tab "Prediksi, Optimasi & Adaptif" untuk mensimulasikan percepatan target tabungan dan uji ketahanan krisis.`
            : `Perhatian: Pengeluaran melampaui pemasukan sebesar ${formatMoney(Math.abs(netCash), baseCurrency)} (burn rate ${burnRate}%). Pos terbesar adalah "${topCatName}" (${topCatPct}%). Segera aktifkan simulasi What-If di tab berikutnya untuk menekan pengeluaran elastis.`;
    }

    const forecastMap = activeAnalysis.forecast_by_period || {};
    const initialFc = currentIntelligenceState || forecastMap[selectedPeriodKey] || forecastMap['ALL'];
    if (initialFc) {
        currentIntelligenceState = initialFc;
        renderDecisionSupportPanel(initialFc, baseCurrency);
    }
}

function renderMonthComparisonCard(baseCurrency) {
    const months = activeAnalysis.available_months || [];
    const card = document.getElementById('monthlyComparisonCard');
    if (months.length < 2) {
        card.classList.add('hidden');
        return;
    }

    card.classList.remove('hidden');
    const allRows = (activeAnalysis.cleaned_rows || []).filter(r => {
        const matchChannel = selectedChannelKey === 'ALL' || r.channel === selectedChannelKey;
        const matchCategory = selectedCategoryKey === 'ALL' || r.category === selectedCategoryKey;
        return matchChannel && matchCategory;
    });

    const monthStats = months.map(m => {
        const sub = allRows.filter(r => r.month_key === m.key);
        let inc = 0, exp = 0;
        sub.forEach(r => {
            if (r.type === 'income') inc += Number(r.amount) || 0;
            else exp += Number(r.amount) || 0;
        });
        const net = inc - exp;
        const rate = inc > 0 ? ((net / inc) * 100).toFixed(1) : '0.0';
        return { key: m.key, label: m.label, inc, exp, net, rate, count: sub.length };
    });

    const prev = monthStats[monthStats.length - 2];
    const curr = monthStats[monthStats.length - 1];
    const deltaNet = curr.net - prev.net;
    const badgeEl = document.getElementById('momDeltaBadge');
    badgeEl.textContent = `Selisih Arus Kas (${curr.label} vs ${prev.label}): ${deltaNet >= 0 ? '+' : ''}${formatMoney(deltaNet, baseCurrency)}`;

    document.getElementById('monthlyComparisonBody').innerHTML = monthStats.map(ms => {
        const highlight = selectedPeriodKey === ms.key ? 'bg-slate-50 font-semibold' : '';
        return `
            <tr class="${highlight}">
                <td class="px-4 py-3 text-slate-900 font-medium">${escapeHtml(ms.label)}</td>
                <td class="px-4 py-3 text-right text-emerald-800">${formatMoney(ms.inc, baseCurrency)}</td>
                <td class="px-4 py-3 text-right text-rose-800">${formatMoney(ms.exp, baseCurrency)}</td>
                <td class="px-4 py-3 text-right font-bold ${ms.net >= 0 ? 'text-slate-900' : 'text-rose-800'}">${formatMoney(ms.net, baseCurrency)}</td>
                <td class="px-4 py-3 text-right text-slate-600">${ms.rate}%</td>
                <td class="px-4 py-3 text-center text-slate-600">${ms.count}</td>
            </tr>
        `;
    }).join('');
}

function renderCashflowChart(dailyList, baseCurrency) {
    const ctx = document.getElementById('cashflowChart').getContext('2d');
    if (cashflowChartInstance) cashflowChartInstance.destroy();

    const labels = dailyList.map(d => d.date);
    const rate = (baseCurrency === 'IDR' && DISPLAY_CURRENCY !== 'IDR') ? DISPLAY_RATE_FROM_IDR : 1;

    cashflowChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Pemasukan',
                    data: dailyList.map(d => d.income * rate),
                    backgroundColor: PALETTE.sage,
                    borderRadius: 4,
                    order: 2
                },
                {
                    label: 'Pengeluaran',
                    data: dailyList.map(d => d.expense * rate),
                    backgroundColor: PALETTE.terracotta,
                    borderRadius: 4,
                    order: 2
                },
                {
                    type: 'line',
                    label: 'Saldo Kumulatif',
                    data: dailyList.map(d => d.cumulative * rate),
                    borderColor: PALETTE.slate,
                    backgroundColor: PALETTE.slate,
                    borderWidth: 2,
                    pointRadius: 3,
                    tension: 0.25,
                    order: 1
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { size: 12 } } } },
            scales: {
                y: { beginAtZero: true, grid: { color: '#F1F5F9' } },
                x: { grid: { display: false } }
            }
        }
    });
}

function renderCategoryDoughnut(expenseCats, baseCurrency) {
    const ctx = document.getElementById('categoryDoughnutChart').getContext('2d');
    if (categoryChartInstance) categoryChartInstance.destroy();

    const rate = (baseCurrency === 'IDR' && DISPLAY_CURRENCY !== 'IDR') ? DISPLAY_RATE_FROM_IDR : 1;
    const labels = expenseCats.length ? expenseCats.map(c => c.category) : ['Belum ada data'];
    const values = expenseCats.length ? expenseCats.map(c => c.total * rate) : [1];
    const colors = expenseCats.length ? CHART_SERIES_COLORS : ['#E2E8F0'];

    categoryChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels,
            datasets: [{
                data: values,
                backgroundColor: colors,
                borderWidth: 2,
                borderColor: '#FFFFFF'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 11 } } } }
        }
    });
}

function renderLedgerTable() {
    if (!activeAnalysis) return;
    const baseCurrency = activeAnalysis.base_currency || 'IDR';
    const search = (document.getElementById('ledgerSearchInput').value || '').toLowerCase();
    const typeFilter = document.getElementById('ledgerTypeFilter').value;

    const rows = getFilteredRows().filter(r => {
        const matchType = typeFilter === 'ALL' || r.type === typeFilter;
        const matchSearch = !search ||
            r.description.toLowerCase().includes(search) ||
            r.category.toLowerCase().includes(search) ||
            r.channel.toLowerCase().includes(search);
        return matchType && matchSearch;
    });

    const tbody = document.getElementById('ledgerTableBody');
    tbody.innerHTML = rows.length
        ? rows.map(r => {
            const isInc = r.type === 'income';
            const amountClass = isInc ? 'text-emerald-800 font-semibold' : 'text-rose-800 font-semibold';
            const sign = isInc ? '+' : '-';
            return `
                <tr class="hover:bg-slate-50/80">
                    <td class="px-4 py-3 whitespace-nowrap text-slate-600">${escapeHtml(r.date)}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-xs font-medium">
                            ${escapeHtml(r.month_label)}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-slate-900 font-medium">${escapeHtml(r.description)}</td>
                    <td class="px-4 py-3 text-slate-600">${escapeHtml(r.category)}</td>
                    <td class="px-4 py-3 text-slate-600">${escapeHtml(r.channel)}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap ${amountClass}">${sign}${formatMoney(r.amount, baseCurrency)}</td>
                </tr>
            `;
        }).join('')
        : '<tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Tidak ada transaksi yang cocok dengan filter.</td></tr>';

    document.getElementById('ledgerFooterInfo').textContent = `Menampilkan ${rows.length} transaksi.`;
}

function onForecastModelChanged() {
    selectedForecastModelKey = document.getElementById('forecastModelDropdown').value;
    if (currentIntelligenceState) {
        renderDecisionSupportPanel(currentIntelligenceState, activeAnalysis?.base_currency || 'IDR');
        recalculateDecisionSupport();
    }
}

function resetWhatIfSliders() {
    whatIfCutsState = {};
    recalculateDecisionSupport();
}

function onWhatIfSliderChanged(category, val) {
    whatIfCutsState[category] = Number(val);
    recalculateDecisionSupport();
}

function onShockTypeChanged() {
    const shock = document.getElementById('adaptShockSelect').value;
    const customBox = document.getElementById('customShockInputs');
    if (shock === 'custom') {
        customBox.classList.remove('hidden');
    } else {
        customBox.classList.add('hidden');
    }
    recalculateDecisionSupport();
}

async function recalculateDecisionSupport() {
    if (!activeAnalysis) return;
    const periodRows = (activeAnalysis.cleaned_rows || []).filter(r =>
        selectedPeriodKey === 'ALL' || r.month_key === selectedPeriodKey
    );
    if (!periodRows.length) return;

    const adaptScenario = document.getElementById('adaptScenarioSelect').value;
    const shockType = document.getElementById('adaptShockSelect').value;
    const customIncDelta = Number(document.getElementById('customIncDeltaInput')?.value || 0);
    const customExpDelta = Number(document.getElementById('customExpDeltaInput')?.value || 0);
    const emergencyCost = Number(document.getElementById('customEmergencyCostInput')?.value || 0);
    const optStrategy = document.getElementById('optStrategySelect').value;
    const targetSavingsPct = Number(document.getElementById('targetSavingsRange').value) || 20;
    const targetGoalNominal = Number(document.getElementById('targetGoalNominalInput')?.value || 5000000);

    try {
        const res = await fetch('/app-api/datasets/simulate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                rows: periodRows,
                adapt_scenario: adaptScenario,
                shock_type: shockType,
                custom_inc_delta: customIncDelta,
                custom_exp_delta: customExpDelta,
                emergency_cost: emergencyCost,
                opt_strategy: optStrategy,
                target_savings_pct: targetSavingsPct,
                target_goal_nominal: targetGoalNominal,
                what_if_cuts: whatIfCutsState,
                selected_model_key: selectedForecastModelKey
            })
        });
        if (res.ok) {
            const updated = await res.json();
            currentIntelligenceState = updated;
            renderDecisionSupportPanel(updated, activeAnalysis.base_currency || 'IDR');
        }
    } catch (e) {}
}

function renderDecisionSupportPanel(fc, baseCurrency) {
    if (!fc) return;
    const modelsObj = fc.models || {};
    const recKey = fc.recommended_key || Object.keys(modelsObj)[0];
    if (!selectedForecastModelKey || !modelsObj[selectedForecastModelKey]) {
        selectedForecastModelKey = recKey;
    }

    const dropdown = document.getElementById('forecastModelDropdown');
    dropdown.innerHTML = Object.entries(modelsObj).map(([k, m]) => {
        const isRec = (k === recKey);
        const recSuffix = isRec ? ' ★ (Direkomendasikan untuk Data Anda)' : '';
        const selectedAttr = (k === selectedForecastModelKey) ? 'selected' : '';
        return `<option value="${escapeHtml(k)}" ${selectedAttr}>${escapeHtml(m.label)}${recSuffix}</option>`;
    }).join('');

    const activeModel = modelsObj[selectedForecastModelKey] || modelsObj[recKey];
    const isRecommended = (selectedForecastModelKey === recKey);

    const recBadge = document.getElementById('forecastRecommendedBadge');
    if (isRecommended) {
        recBadge.textContent = '★ Direkomendasikan untuk Data Anda';
        recBadge.className = 'text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200';
    } else {
        recBadge.textContent = 'Model Alternatif Dipilih';
        recBadge.className = 'text-xs font-semibold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200';
    }

    document.getElementById('forecastRecommendedTitle').textContent = activeModel ? activeModel.label : '-';
    document.getElementById('forecastRecommendedReason').textContent = isRecommended
        ? (fc.reason || '-')
        : (activeModel?.short_desc || 'Model alternatif dipilih manual dari dropdown.');

    const expPreds = activeModel?.predictions || [];
    const incPreds = activeModel?.income_predictions || [];
    const sumExp = expPreds.reduce((a, b) => a + Number(b || 0), 0);
    const sumInc = incPreds.reduce((a, b) => a + Number(b || 0), 0);

    document.getElementById('predTotalIncome').textContent = formatMoney(sumInc, baseCurrency);
    document.getElementById('predTotalExpense').textContent = formatMoney(sumExp, baseCurrency);
    document.getElementById('predSuitabilityScore').textContent = `${activeModel?.suitability_score ?? 90}%`;
    document.getElementById('predErrorMetric').textContent =
        `${formatMoney(activeModel?.rmse ?? 0, baseCurrency)} / ${activeModel?.mape ?? 0}%`;

    const rate = (baseCurrency === 'IDR' && DISPLAY_CURRENCY !== 'IDR') ? DISPLAY_RATE_FROM_IDR : 1;
    const histDates = fc.historical_dates || [];
    const histExp = (fc.historical_values || []).map(v => v * rate);
    const futureDates = fc.future_dates || [];
    const allLabels = [...histDates, ...futureDates];

    const predExpVals = expPreds.map(v => v * rate);
    const predIncVals = incPreds.map(v => v * rate);

    const histSeries = [...histExp, ...Array(futureDates.length).fill(null)];
    const predExpSeries = [...Array(Math.max(0, histExp.length - 1)).fill(null), histExp[histExp.length - 1] ?? null, ...predExpVals];
    const predIncSeries = [...Array(histExp.length).fill(null), ...predIncVals];

    const ctx = document.getElementById('forecastChart').getContext('2d');
    if (forecastChartInstance) forecastChartInstance.destroy();

    forecastChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: allLabels,
            datasets: [
                {
                    label: 'Pengeluaran Historis',
                    data: histSeries,
                    borderColor: PALETTE.slate,
                    backgroundColor: PALETTE.slate,
                    borderWidth: 2,
                    pointRadius: 3,
                    tension: 0.2
                },
                {
                    label: `Proyeksi Pengeluaran (${activeModel?.label || ''})`,
                    data: predExpSeries,
                    borderColor: PALETTE.terracotta,
                    backgroundColor: PALETTE.terracotta,
                    borderDash: [6, 4],
                    borderWidth: 2.5,
                    pointRadius: 3,
                    tension: 0.2
                },
                {
                    label: 'Proyeksi Pemasukan',
                    data: predIncSeries,
                    borderColor: PALETTE.sage,
                    backgroundColor: PALETTE.sage,
                    borderDash: [4, 4],
                    borderWidth: 2,
                    pointRadius: 3,
                    tension: 0.2
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: {
                y: { beginAtZero: true, grid: { color: '#F1F5F9' } },
                x: { grid: { display: false } }
            }
        }
    });

    document.getElementById('forecastModelsBody').innerHTML = Object.entries(modelsObj).map(([k, m]) => {
        const isBest = k === recKey;
        const isSelected = k === selectedForecastModelKey;
        const preds = m.predictions || [];
        const next1 = preds[0] ?? 0;
        const total7 = preds.reduce((a, b) => a + b, 0);
        return `
            <tr class="${isSelected ? 'bg-slate-50 font-semibold' : ''}">
                <td class="px-4 py-3 text-slate-900">${escapeHtml(m.label)}</td>
                <td class="px-4 py-3 text-right text-slate-600">${formatMoney(m.rmse, baseCurrency)}</td>
                <td class="px-4 py-3 text-right text-slate-600">${m.mape ?? 0}%</td>
                <td class="px-4 py-3 text-right text-slate-800">${formatMoney(next1, baseCurrency)}</td>
                <td class="px-4 py-3 text-right text-slate-800">${formatMoney(total7, baseCurrency)}</td>
                <td class="px-4 py-3 text-center">
                    ${isBest
                        ? '<span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">★ Direkomendasikan</span>'
                        : '<span class="text-xs text-slate-400">Alternatif</span>'}
                </td>
            </tr>
        `;
    }).join('');

    renderOptimizationAndAdaptability(fc, baseCurrency);
}

function renderOptimizationAndAdaptability(fc, baseCurrency) {
    const adapt = fc.adaptability || {};
    const opt = fc.optimization || {};

    // 1. Render Optimization KPIs
    const optBadge = document.getElementById('optStatusBadge');
    optBadge.textContent = opt.status_label || 'Optimal';
    optBadge.className = opt.is_feasible
        ? 'px-3 py-1.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200'
        : 'px-3 py-1.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200';

    document.getElementById('optEfficiencyGain').textContent = formatMoney(opt.total_efficiency_gain || 0, baseCurrency);
    document.getElementById('optEfficiencySub').textContent = `Dari pengeluaran ${formatMoney(opt.baseline_total_spend || 0, baseCurrency)}`;

    const surplusVal = Number(opt.projected_surplus || 0);
    const surplusEl = document.getElementById('optProjectedSurplus');
    surplusEl.textContent = formatMoney(surplusVal, baseCurrency);
    surplusEl.className = `mt-2 text-2xl font-extrabold ${surplusVal >= 0 ? 'text-slate-900' : 'text-rose-700'}`;
    document.getElementById('optBaselineSurplusSub').textContent = `Aktual/Baseline: ${formatMoney(opt.baseline_surplus || 0, baseCurrency)}`;

    const goal = opt.goal_simulation || {};
    document.getElementById('optGoalFasterDays').textContent = `${goal.days_faster ?? 0} hari`;
    const mCurrLabel = goal.months_current ? `${goal.months_current} bulan` : '∞';
    const mOptLabel = goal.months_optimized ? `${goal.months_optimized} bulan` : '∞';
    document.getElementById('optGoalFasterMonthsSub').textContent = `${mCurrLabel} → ${mOptLabel}`;

    document.getElementById('optSafeDailyLimit').textContent = formatMoney(opt.safe_daily_spend_limit || 0, baseCurrency);
    document.getElementById('optSafeDailySub').textContent = `Target tabungan: ${opt.target_savings_pct ?? 20}%`;
    document.getElementById('optProjectedIncome').textContent = formatMoney(opt.projected_income || 0, baseCurrency);

    // Goal Simulation Cards
    document.getElementById('goalMonthsCurrent').textContent = mCurrLabel;
    document.getElementById('goalRateCurrent').textContent = `${formatMoney(goal.monthly_saving_current || 0, baseCurrency)}/bulan`;
    document.getElementById('goalMonthsOptimized').textContent = mOptLabel;
    document.getElementById('goalRateOptimized').textContent = `${formatMoney(goal.monthly_saving_optimized || 0, baseCurrency)}/bulan`;

    // Patokan 50/30/20 Bars
    const r50 = opt.rule_50_30_20 || {};
    const needsPct = Number(r50.needs_pct || 0);
    const wantsPct = Number(r50.wants_pct || 0);
    const savingsPct = Number(r50.savings_pct || 0);

    document.getElementById('ruleNeedsText').textContent = `${formatMoney(r50.needs_amount || 0, baseCurrency)} · ${needsPct}%`;
    const needsBar = document.getElementById('ruleNeedsBar');
    needsBar.style.width = `${Math.min(100, needsPct)}%`;
    needsBar.className = `h-full rounded-full transition-all ${needsPct <= 50 ? 'bg-emerald-600' : 'bg-rose-600'}`;
    document.getElementById('ruleNeedsStatus').textContent = needsPct <= 50
        ? '✓ Sesuai patokan maksimal 50%'
        : '▲ Di luar patokan maksimal 50%';

    document.getElementById('ruleWantsText').textContent = `${formatMoney(r50.wants_amount || 0, baseCurrency)} · ${wantsPct}%`;
    const wantsBar = document.getElementById('ruleWantsBar');
    wantsBar.style.width = `${Math.min(100, wantsPct)}%`;
    wantsBar.className = `h-full rounded-full transition-all ${wantsPct <= 30 ? 'bg-emerald-600' : 'bg-amber-500'}`;
    document.getElementById('ruleWantsStatus').textContent = wantsPct <= 30
        ? '✓ Sesuai patokan maksimal 30%'
        : '▲ Melebihi patokan maksimal 30%';

    document.getElementById('ruleSavingsText').textContent = `${formatMoney(r50.savings_amount || 0, baseCurrency)} · ${savingsPct}%`;
    const savingsBar = document.getElementById('ruleSavingsBar');
    savingsBar.style.width = `${Math.min(100, Math.max(0, savingsPct))}%`;
    savingsBar.className = `h-full rounded-full transition-all ${savingsPct >= (opt.target_savings_pct ?? 20) ? 'bg-emerald-600' : 'bg-amber-500'}`;
    document.getElementById('ruleSavingsStatus').textContent = savingsPct >= (opt.target_savings_pct ?? 20)
        ? `✓ Memenuhi patokan minimal ${opt.target_savings_pct ?? 20}%`
        : `▲ Di bawah patokan minimal ${opt.target_savings_pct ?? 20}%`;

    // What-If Sliders per Category
    const allocs = opt.allocations || [];
    const slidersContainer = document.getElementById('whatIfSlidersContainer');
    slidersContainer.innerHTML = allocs.length
        ? allocs.map(a => {
            const cutVal = whatIfCutsState[a.category] !== undefined ? whatIfCutsState[a.category] : Math.round(a.cut_pct || 0);
            const savedNominal = Math.max(0, Number(a.scenario_baseline) - Number(a.optimal_spend));
            const bucketBadge = a.bucket === 'wants'
                ? '<span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px] font-semibold">Keinginan</span>'
                : (a.bucket === 'productive'
                    ? '<span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 text-[10px] font-semibold">Produktif</span>'
                    : '<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold">Kebutuhan</span>');
            return `
                <div class="p-3 rounded-xl bg-slate-50/70 border border-slate-200/70">
                    <div class="flex items-center justify-between text-xs mb-1.5">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-slate-900">${escapeHtml(a.category)}</span>
                            ${bucketBadge}
                        </div>
                        <span class="font-bold text-slate-800">-${cutVal}%</span>
                    </div>
                    <input type="range" min="0" max="50" step="5" value="${cutVal}"
                           onchange="onWhatIfSliderChanged('${escapeHtml(a.category)}', this.value)"
                           class="w-full accent-slate-800">
                    <div class="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                        <span>${formatMoney(a.scenario_baseline, baseCurrency)} → <strong class="text-slate-800">${formatMoney(a.optimal_spend, baseCurrency)}</strong></span>
                        <span class="text-emerald-700 font-semibold">hemat ${formatMoney(savedNominal, baseCurrency)}</span>
                    </div>
                </div>
            `;
        }).join('')
        : '<p class="text-xs text-slate-400">Belum ada kategori pengeluaran untuk disimulasikan.</p>';

    // Optimization Allocations Table
    document.getElementById('optAllocationsBody').innerHTML = allocs.length
        ? allocs.map(a => {
            const diff = Number(a.adjustment) || 0;
            const diffClass = diff <= 0 ? 'text-emerald-800 font-semibold' : 'text-amber-800 font-semibold';
            const sign = diff > 0 ? '+' : '';
            return `
                <tr>
                    <td class="px-3 py-2.5 font-medium text-slate-900">${escapeHtml(a.category)}</td>
                    <td class="px-3 py-2.5 text-xs text-slate-500">${escapeHtml(a.priority)}</td>
                    <td class="px-3 py-2.5 text-right text-slate-600">${formatMoney(a.scenario_baseline, baseCurrency)}</td>
                    <td class="px-3 py-2.5 text-right font-bold text-slate-900">${formatMoney(a.optimal_spend, baseCurrency)}</td>
                    <td class="px-3 py-2.5 text-right ${diffClass}">${sign}${formatMoney(diff, baseCurrency)}</td>
                </tr>
            `;
        }).join('')
        : '<tr><td colspan="5" class="px-3 py-4 text-center text-slate-400">Belum ada kategori pengeluaran.</td></tr>';

    // Before vs After Optimization Bar Chart
    const optCanvas = document.getElementById('optimizationCompareChart');
    if (optCanvas) {
        const optCtx = optCanvas.getContext('2d');
        if (optCompareChartInstance) optCompareChartInstance.destroy();
        const rate = (baseCurrency === 'IDR' && DISPLAY_CURRENCY !== 'IDR') ? DISPLAY_RATE_FROM_IDR : 1;
        optCompareChartInstance = new Chart(optCtx, {
            type: 'bar',
            data: {
                labels: allocs.map(a => a.category),
                datasets: [
                    {
                        label: 'Sebelum Optimasi',
                        data: allocs.map(a => a.scenario_baseline * rate),
                        backgroundColor: PALETTE.slate,
                        borderRadius: 5
                    },
                    {
                        label: 'Sesudah Optimasi',
                        data: allocs.map(a => a.optimal_spend * rate),
                        backgroundColor: PALETTE.sage,
                        borderRadius: 5
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 11 } } } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#F1F5F9' } },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    // 2. Render Adaptability Engine & Future Shock Simulation
    const scenarioLabel = adapt.scenario_label || 'Normal';
    const resolved = adapt.resolved_scenario || 'normal';
    const badge = document.getElementById('adaptScenarioBadge');
    badge.textContent = scenarioLabel;
    badge.className = resolved === 'optimistic'
        ? 'px-3 py-1 rounded-full text-xs font-bold bg-emerald-700 text-white'
        : (resolved === 'pessimistic'
            ? 'px-3 py-1 rounded-full text-xs font-bold bg-rose-700 text-white'
            : 'px-3 py-1 rounded-full text-xs font-bold bg-slate-900 text-white');

    document.getElementById('adaptDriftScore').textContent = `${adapt.drift_score ?? 0}% (${adapt.drift_level || 'Stabil'})`;
    document.getElementById('adaptLambdaVal').textContent = adapt.decay_lambda ?? 0.92;
    document.getElementById('shockActiveTitle').textContent = adapt.shock_label || 'Normal';
    document.getElementById('shockActiveDesc').textContent = adapt.shock_description || '-';
    document.getElementById('shockMitigationText').textContent = adapt.shock_mitigation || adapt.action_rule || '-';

    document.getElementById('adaptIncMultText').textContent = `${adapt.income_multiplier ?? 1.0}x`;
    document.getElementById('adaptExpMultText').textContent = `${adapt.expense_multiplier ?? 1.0}x`;
    document.getElementById('adaptEmergencyText').textContent = formatMoney(adapt.emergency_cost || 0, baseCurrency);

    const bannerEl = document.getElementById('shockImpactBanner');
    if (adapt.shock_severity === 'critical' || adapt.shock_severity === 'high') {
        bannerEl.className = 'p-4 rounded-2xl border border-rose-200 bg-rose-50/60 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4';
    } else if (adapt.shock_severity === 'medium') {
        bannerEl.className = 'p-4 rounded-2xl border border-amber-200 bg-amber-50/60 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4';
    } else {
        bannerEl.className = 'p-4 rounded-2xl border border-slate-200 bg-slate-50 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4';
    }

    const matrix = adapt.scenario_matrix || [];
    document.getElementById('adaptScenarioMatrixBody').innerHTML = matrix.map(row => {
        const isActive = row.key === resolved;
        const netCls = Number(row.projected_net) >= 0 ? 'text-emerald-800 font-bold' : 'text-rose-700 font-bold';
        return `
            <tr class="${isActive ? 'bg-slate-100/80 font-semibold' : ''}">
                <td class="px-4 py-3 text-slate-900">
                    ${escapeHtml(row.label)}
                    ${isActive ? '<span class="ml-2 px-2 py-0.5 rounded-full text-[10px] bg-slate-900 text-white">Aktif</span>' : ''}
                </td>
                <td class="px-4 py-3 text-right text-slate-700">${formatMoney(row.projected_income, baseCurrency)}</td>
                <td class="px-4 py-3 text-right text-slate-700">${formatMoney(row.projected_expense, baseCurrency)}</td>
                <td class="px-4 py-3 text-right ${netCls}">${formatMoney(row.projected_net, baseCurrency)}</td>
                <td class="px-4 py-3 text-right text-slate-600">${row.savings_rate_pct}%</td>
                <td class="px-4 py-3 text-center">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold ${Number(row.projected_net) >= 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800'}">
                        ${escapeHtml(row.status)}
                    </span>
                </td>
            </tr>
        `;
    }).join('');

    // 3. Decision Support Cards (Slide 18 Output)
    const decisions = opt.decisions || [];
    document.getElementById('decisionCardsContainer').innerHTML = decisions.length
        ? decisions.map(d => {
            const borderCls = d.type === 'warning'
                ? 'border-amber-200 bg-amber-50/50'
                : (d.type === 'positive' ? 'border-emerald-200 bg-emerald-50/50' : 'border-slate-200 bg-slate-50');
            return `
                <div class="p-4 rounded-xl border ${borderCls}">
                    <div class="text-sm font-bold text-slate-900">${escapeHtml(d.title)}</div>
                    <p class="text-xs text-slate-600 mt-1 leading-relaxed">${escapeHtml(d.detail)}</p>
                </div>
            `;
        }).join('')
        : '<div class="text-xs text-slate-400">Unggah data transaksi untuk melihat alternatif keputusan keuangan.</div>';
}

function exportCurrentReportCsv() {
    if (!activeAnalysis) return;
    const rows = getFilteredRows();
    const header = ['Tanggal', 'Bulan', 'Sheet', 'Keterangan', 'Kategori', 'Tipe', 'Nominal', 'Kanal'];
    const lines = [header.join(',')];
    rows.forEach(r => {
        lines.push([
            r.date,
            `"${r.month_label}"`,
            `"${r.sheet_name || ''}"`,
            `"${String(r.description).replace(/"/g, '""')}"`,
            `"${String(r.category).replace(/"/g, '""')}"`,
            r.type === 'income' ? 'Pemasukan' : 'Pengeluaran',
            r.amount,
            `"${String(r.channel).replace(/"/g, '""')}"`
        ].join(','));
    });
    const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `laporan_keuangan_${selectedPeriodKey.toLowerCase()}.csv`;
    a.click();
    URL.revokeObjectURL(url);
}

async function fetchHistories() {
    try {
        const res = await fetch('/app-api/datasets', { headers: { 'Accept': 'application/json' } });
        if (res.ok) {
            const list = await res.json();
            INITIAL_HISTORIES = list;
            document.getElementById('historyCountBadge').textContent = list.length;
            renderHistoryList(list);
        }
    } catch (e) {}
}

function renderHistoryList(list) {
    const container = document.getElementById('historyListContainer');
    if (!list || list.length === 0) {
        container.innerHTML = '<p class="py-6 text-sm text-slate-400 text-center">Belum ada riwayat file tersimpan.</p>';
        return;
    }
    container.innerHTML = list.map(item => {
        const months = (item.available_months || []).map(m => m.label).join(', ');
        return `
            <div class="py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="font-semibold text-slate-900 text-sm">${escapeHtml(item.title)}</div>
                    <div class="text-xs text-slate-500 mt-0.5">
                        File: ${escapeHtml(item.original_filename)} ${months ? '• Periode: ' + escapeHtml(months) : ''}
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="reopenHistory(${item.id})"
                            class="px-3.5 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">
                        Buka Laporan
                    </button>
                    <button type="button" onclick="deleteHistory(${item.id})"
                            class="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-700 text-xs font-medium hover:bg-rose-50">
                        Hapus
                    </button>
                </div>
            </div>
        `;
    }).join('');
}

async function reopenHistory(id) {
    try {
        const res = await fetch(`/app-api/datasets/${id}`, { headers: { 'Accept': 'application/json' } });
        if (res.ok) {
            const data = await res.json();
            activateAnalysisResult(data);
        }
    } catch (e) {
        showAlert('Gagal membuka riwayat.');
    }
}

async function deleteHistory(id) {
    if (!confirm('Hapus riwayat laporan ini?')) return;
    try {
        const res = await fetch(`/app-api/datasets/${id}`, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' }
        });
        if (res.ok) {
            fetchHistories();
        }
    } catch (e) {}
}

function openProfileModal() {
    document.getElementById('profileModal').classList.remove('hidden');
}

function closeProfileModal() {
    document.getElementById('profileModal').classList.add('hidden');
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
</script>
@endsection
