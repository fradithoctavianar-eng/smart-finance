/**
 * DatasetAppendManager
 * Modul mandiri untuk menambahkan transaksi baru (Input Manual Multi-Baris
 * atau Gabung File Excel/CSV Tambahan) ke dalam laporan keuangan yang sudah
 * tersimpan di Riwayat File.
 */
const DatasetAppendManager = (() => {
    let targetDataset = null;
    let activeTab = 'manual';
    let manualRows = [];
    let fileRows = [];
    let fileSummaryText = '';
    let filePayloadMapping = null;
    let fileOpeningBalance = null;
    let fileMonthOpenings = null;
    let fileCheck = null;
    let knownCategories = ['Makanan & Minuman', 'Transportasi', 'Belanja Harian', 'Tagihan & Utilitas', 'Hiburan', 'Gaji / Pemasukan', 'Penjualan / Bisnis', 'Lainnya'];
    let knownChannels = ['CASH', 'QRIS', 'Transfer Bank', 'SeaBank', 'BCA', 'GoPay', 'DANA', 'OVO'];

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function todayIso() {
        const d = new Date();
        const yyyy = d.getFullYear();
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}`;
    }

    function parseFlexibleNominal(val) {
        if (typeof val === 'number') return Number.isFinite(val) ? Math.abs(val) : 0;
        let s = String(val ?? '').trim();
        if (!s) return 0;
        s = s.replace(/^(rp|idr|usd|sgd|myr|eur|jpy)\s*/i, '').replace(/[^\d.,-]/g, '');
        if (!s) return 0;
        if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) {
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) {
            s = s.replace(/,/g, '');
        } else if (s.includes(',') && !s.includes('.')) {
            const parts = s.split(',');
            s = (parts[1] && parts[1].length === 3) ? s.replace(/,/g, '') : s.replace(',', '.');
        } else if (s.includes('.') && !s.includes(',')) {
            const parts = s.split('.');
            if (parts.length > 2 || (parts[1] && parts[1].length === 3)) {
                s = s.replace(/\./g, '');
            }
        }
        const num = parseFloat(s);
        return Number.isFinite(num) ? Math.abs(num) : 0;
    }

    function createBlankManualRow(seed = {}) {
        return {
            Tanggal: seed.Tanggal || todayIso(),
            'Tipe Transaksi': seed['Tipe Transaksi'] || 'Keluar',
            Kategori: seed.Kategori || '',
            'Metode Bayar': seed['Metode Bayar'] || 'QRIS',
            Keterangan: seed.Keterangan || '',
            Nominal: seed.Nominal || ''
        };
    }

    async function openModal(datasetId, preloadedDataset = null) {
        const modal = document.getElementById('appendDatasetModal');
        if (!modal) return;

        hideModalAlert();
        manualRows = [createBlankManualRow()];
        fileRows = [];
        fileSummaryText = '';

        // Gunakan data aktif jika ID cocok, atau ambil detail dari server untuk mengisi saran kategori/kanal
        if (preloadedDataset && Number(preloadedDataset.id) === Number(datasetId)) {
            targetDataset = preloadedDataset;
        } else if (typeof activeAnalysis !== 'undefined' && activeAnalysis && Number(activeAnalysis.id) === Number(datasetId)) {
            targetDataset = activeAnalysis;
        } else {
            const histMatch = (typeof INITIAL_HISTORIES !== 'undefined' ? INITIAL_HISTORIES : [])
                .find(h => Number(h.id) === Number(datasetId));
            targetDataset = histMatch || { id: datasetId, title: 'Laporan Tersimpan', base_currency: 'IDR' };

            try {
                const res = await fetch(`/app-api/datasets/${datasetId}`, { headers: { 'Accept': 'application/json' } });
                if (res.ok) {
                    targetDataset = await res.json();
                }
            } catch (e) {}
        }

        // Kumpulkan saran kategori & metode bayar dari riwayat file ini
        const existingRows = Array.isArray(targetDataset.cleaned_rows) ? targetDataset.cleaned_rows : [];
        if (existingRows.length > 0) {
            const cats = [...new Set(existingRows.map(r => r.category).filter(Boolean))];
            const chs = [...new Set(existingRows.map(r => r.channel).filter(Boolean))];
            if (cats.length) knownCategories = [...new Set([...cats, ...knownCategories])];
            if (chs.length) knownChannels = [...new Set([...chs, ...knownChannels])];
        }

        renderDatalists();

        document.getElementById('appendModalTargetTitle').textContent = targetDataset.title || 'Laporan Tersimpan';
        const existingCount = (targetDataset.cleaning_stats && targetDataset.cleaning_stats.valid_count) || existingRows.length || 0;
        const monthsText = (targetDataset.available_months || []).map(m => m.label).join(', ');
        document.getElementById('appendModalTargetMeta').textContent =
            `File: ${targetDataset.original_filename || '-'} • Saat ini: ${existingCount} transaksi` +
            (monthsText ? ` (${monthsText})` : '');

        const fileInput = document.getElementById('appendSpreadsheetInput');
        if (fileInput) fileInput.value = '';
        document.getElementById('appendFileStatusBox').classList.add('hidden');

        switchTab('manual');
        renderManualTable();
        updateModalFooterSummary();

        modal.classList.remove('hidden');
    }

    function closeModal() {
        const modal = document.getElementById('appendDatasetModal');
        if (modal) modal.classList.add('hidden');
    }

    function showModalAlert(msg, isError = true) {
        const el = document.getElementById('appendModalAlert');
        if (!el) return;
        el.textContent = msg;
        el.className = isError
            ? 'p-3 rounded-xl border text-xs bg-rose-50 border-rose-200 text-rose-900'
            : 'p-3 rounded-xl border text-xs bg-emerald-50 border-emerald-200 text-emerald-900';
        el.classList.remove('hidden');
    }

    function hideModalAlert() {
        const el = document.getElementById('appendModalAlert');
        if (el) el.classList.add('hidden');
    }

    function renderDatalists() {
        const catList = document.getElementById('appendCategoryDatalist');
        if (catList) {
            catList.innerHTML = knownCategories.map(c => `<option value="${escapeHtml(c)}"></option>`).join('');
        }
        const chList = document.getElementById('appendChannelDatalist');
        if (chList) {
            chList.innerHTML = knownChannels.map(c => `<option value="${escapeHtml(c)}"></option>`).join('');
        }
    }

    function switchTab(tab) {
        activeTab = tab;
        hideModalAlert();
        const tabs = {
            manual: ['appendTabBtnManual', 'appendTabPanelManual'],
            file: ['appendTabBtnFile', 'appendTabPanelFile']
        };
        Object.entries(tabs).forEach(([key, [btnId, panelId]]) => {
            const btn = document.getElementById(btnId);
            const panel = document.getElementById(panelId);
            if (!btn || !panel) return;
            if (key === tab) {
                btn.className = 'px-3.5 py-2 rounded-xl text-xs font-semibold bg-slate-900 text-white transition';
                panel.classList.remove('hidden');
            } else {
                btn.className = 'px-3.5 py-2 rounded-xl text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition';
                panel.classList.add('hidden');
            }
        });
        updateModalFooterSummary();
    }

    // --- TAB 1: INPUT MANUAL MULTI-BARIS ---
    function addManualRow(duplicateLast = false) {
        const last = manualRows[manualRows.length - 1];
        if (duplicateLast && last) {
            manualRows.push(createBlankManualRow({
                Tanggal: last.Tanggal,
                'Tipe Transaksi': last['Tipe Transaksi'],
                Kategori: last.Kategori,
                'Metode Bayar': last['Metode Bayar'],
                Keterangan: '',
                Nominal: ''
            }));
        } else {
            manualRows.push(createBlankManualRow({
                Tanggal: last ? last.Tanggal : todayIso(),
                'Metode Bayar': last ? last['Metode Bayar'] : 'QRIS'
            }));
        }
        renderManualTable();
        updateModalFooterSummary();
    }

    function removeManualRow(idx) {
        if (manualRows.length <= 1) {
            manualRows[0] = createBlankManualRow();
        } else {
            manualRows.splice(idx, 1);
        }
        renderManualTable();
        updateModalFooterSummary();
    }

    function updateManualField(idx, field, val) {
        if (!manualRows[idx]) return;
        manualRows[idx][field] = val;
        updateModalFooterSummary();
    }

    function renderManualTable() {
        const tbody = document.getElementById('appendManualTableBody');
        if (!tbody) return;
        tbody.innerHTML = manualRows.map((row, idx) => `
            <tr class="hover:bg-slate-50/70">
                <td class="px-2 py-2">
                    <input type="date" value="${escapeHtml(row.Tanggal)}"
                           onchange="DatasetAppendManager.updateManualField(${idx}, 'Tanggal', this.value)"
                           class="px-2 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-800 bg-white">
                </td>
                <td class="px-2 py-2">
                    <select onchange="DatasetAppendManager.updateManualField(${idx}, 'Tipe Transaksi', this.value)"
                            class="px-2 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold ${row['Tipe Transaksi'] === 'Masuk' ? 'text-emerald-800 bg-emerald-50/60' : 'text-rose-800 bg-rose-50/60'}">
                        <option value="Keluar" ${row['Tipe Transaksi'] === 'Keluar' ? 'selected' : ''}>Keluar</option>
                        <option value="Masuk" ${row['Tipe Transaksi'] === 'Masuk' ? 'selected' : ''}>Masuk</option>
                    </select>
                </td>
                <td class="px-2 py-2">
                    <input type="text" list="appendCategoryDatalist" value="${escapeHtml(row.Kategori)}" placeholder="Misal: Makanan"
                           oninput="DatasetAppendManager.updateManualField(${idx}, 'Kategori', this.value)"
                           class="w-32 px-2 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-800">
                </td>
                <td class="px-2 py-2">
                    <input type="text" list="appendChannelDatalist" value="${escapeHtml(row['Metode Bayar'])}" placeholder="QRIS / CASH"
                           oninput="DatasetAppendManager.updateManualField(${idx}, 'Metode Bayar', this.value)"
                           class="w-28 px-2 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-800">
                </td>
                <td class="px-2 py-2">
                    <input type="text" value="${escapeHtml(row.Keterangan)}" placeholder="Deskripsi transaksi..."
                           oninput="DatasetAppendManager.updateManualField(${idx}, 'Keterangan', this.value)"
                           class="w-44 px-2 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-800">
                </td>
                <td class="px-2 py-2">
                    <input type="text" inputmode="numeric" value="${escapeHtml(row.Nominal)}" placeholder="15000"
                           oninput="DatasetAppendManager.updateManualField(${idx}, 'Nominal', this.value)"
                           class="w-28 px-2 py-1.5 rounded-lg border border-slate-200 text-xs text-right font-semibold text-slate-900">
                </td>
                <td class="px-2 py-2 text-right">
                    <button type="button" onclick="DatasetAppendManager.removeManualRow(${idx})"
                            class="px-2 py-1 rounded-lg text-slate-400 hover:text-rose-700 hover:bg-rose-50 text-xs font-bold" title="Hapus baris">
                        &times;
                    </button>
                </td>
            </tr>
        `).join('');
    }

    // --- TAB 2: GABUNG FILE EXCEL / CSV TAMBAHAN ---
    async function handleSpreadsheetSelected(file) {
        if (!file) return;
        hideModalAlert();
        fileRows = [];
        fileSummaryText = '';
        filePayloadMapping = null;
        fileOpeningBalance = null;
        fileMonthOpenings = null;
        fileCheck = null;

        const statusBox = document.getElementById('appendFileStatusBox');
        const statusTitle = document.getElementById('appendFileStatusTitle');
        const statusSub = document.getElementById('appendFileStatusSub');
        const previewBody = document.getElementById('appendFilePreviewBody');

        const lowerName = file.name.toLowerCase();
        const isPdf = lowerName.endsWith('.pdf');
        // Excel/CSV dibaca server (ExcelToCsvConverter) supaya header & tanggal terbaca sama persis seperti unggahan awal.
        const isExcel = false;

        try {
            if (isPdf) {
                if (typeof BcaStatementParser === 'undefined') {
                    showModalAlert('Modul pembaca PDF belum termuat. Muat ulang halaman (Ctrl+F5) lalu coba lagi.');
                    return;
                }
                const parsedPdf = await BcaStatementParser.parseFile(file, buildPdfContext());
                if (!parsedPdf.rows.length) {
                    showModalAlert('Tidak ada transaksi yang terbaca dari PDF. Pastikan ini PDF mutasi rekening BCA (bukan hasil scan/foto).');
                    return;
                }
                fileRows = parsedPdf.rows;
                fileCheck = parsedPdf.check;
                filePayloadMapping = {
                    date: 'Tanggal',
                    description: 'Keterangan',
                    category: 'Proyek',
                    type: 'Tipe Transaksi',
                    amount: 'Nominal',
                    channel: 'Metode Bayar'
                };
                const per = parsedPdf.period ? parsedPdf.period.label : 'periode tidak terbaca';
                fileSummaryText = `PDF mutasi BCA (${per}) — ${fileRows.length} transaksi terbaca.`;

                // Saldo awal bulan ini = "SALDO AWAL" resmi di PDF bank, dipakai apa adanya untuk bulan tersebut.
                if (parsedPdf.period && parsedPdf.summary && parsedPdf.summary.opening !== null && parsedPdf.summary.opening !== undefined) {
                    const mk = parsedPdf.period.year + '-' + String(parsedPdf.period.month).padStart(2, '0');
                    fileMonthOpenings = { [mk]: parsedPdf.summary.opening };
                }

                // Jika PDF lebih lama dari isi laporan, saldo awal PDF menjadi saldo awal laporan.
                const pdfOpening = parsedPdf.summary ? parsedPdf.summary.opening : null;
                const existingRows = targetDataset && Array.isArray(targetDataset.cleaned_rows) ? targetDataset.cleaned_rows : null;
                if (pdfOpening !== null && existingRows) {
                    const newMin = fileRows.map(r => r.Tanggal).sort()[0];
                    const oldMin = existingRows.map(r => r.date).filter(Boolean).sort()[0];
                    if (!oldMin || newMin < oldMin) {
                        fileOpeningBalance = pdfOpening;
                        fileSummaryText += ` Saldo awal laporan disesuaikan ke ${Number(pdfOpening).toLocaleString('id-ID')}.`;
                    }
                }
            } else if (isExcel && typeof XLSX !== 'undefined') {
                const buffer = await file.arrayBuffer();
                const workbook = XLSX.read(buffer, { type: 'array', cellDates: false });
                const allSheets = workbook.SheetNames || [];
                const headerKeywords = ['tanggal', 'tgl', 'date', 'nominal', 'jumlah', 'amount', 'tipe', 'type', 'kategori', 'category', 'keterangan', 'nama transaksi', 'metode'];

                const detectHeaderIdx = (matrix) => {
                    let bestIdx = -1;
                    let bestScore = 0;
                    const limit = Math.min(matrix.length, 25);
                    for (let i = 0; i < limit; i++) {
                        const row = matrix[i] || [];
                        let score = 0, hasDate = false, hasAmt = false;
                        row.forEach(cell => {
                            const val = String(cell ?? '').toLowerCase().trim();
                            if (!val) return;
                            if (headerKeywords.some(k => val === k || val.includes(k))) score++;
                            if (/^(tanggal|tgl|date|waktu)$/.test(val)) hasDate = true;
                            if (/(nominal|jumlah|amount|total)/.test(val) && !val.includes('saldo')) hasAmt = true;
                        });
                        if (hasDate && hasAmt && score > bestScore) {
                            bestScore = score;
                            bestIdx = i;
                        }
                    }
                    return bestScore >= 2 ? bestIdx : -1;
                };

                let parsedSheets = [];
                allSheets.forEach(sheetName => {
                    const sheet = workbook.Sheets[sheetName];
                    if (!sheet) return;
                    const matrix = XLSX.utils.sheet_to_json(sheet, { header: 1, raw: false, defval: '' });
                    if (!matrix || matrix.length < 2) return;
                    const hIdx = detectHeaderIdx(matrix);
                    if (hIdx === -1) return;

                    const rawHeaders = matrix[hIdx].map((h, i) => String(h ?? '').trim() || `Kolom_${i + 1}`);
                    let addedSheet = 0;
                    for (let r = hIdx + 1; r < matrix.length; r++) {
                        const arr = matrix[r] || [];
                        if (!arr.some(v => String(v ?? '').trim() !== '')) continue;
                        const obj = { _sheet_name: sheetName };
                        rawHeaders.forEach((h, cIdx) => {
                            obj[h] = arr[cIdx] !== undefined ? arr[cIdx] : '';
                        });
                        fileRows.push(obj);
                        addedSheet++;
                    }
                    if (addedSheet > 0) parsedSheets.push(sheetName);
                });

                if (!fileRows.length) {
                    showModalAlert('Tidak ditemukan tabel transaksi yang valid pada file Excel tersebut.');
                    return;
                }
                fileSummaryText = `File "${file.name}" (${parsedSheets.length} sheet: ${parsedSheets.join(', ')}) — ${fileRows.length} baris mentah siap diproses.`;
            } else {
                const formData = new FormData();
                formData.append('file', file);
                const res = await fetch('/app-api/datasets/preview', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': getCsrfToken(), 'Accept': 'application/json' },
                    body: formData
                });
                const data = await res.json();
                if (!res.ok) {
                    showModalAlert(data.message || 'Gagal membaca file CSV/Excel.');
                    return;
                }
                fileRows = Array.isArray(data.all_rows) ? data.all_rows : [];
                fileSummaryText = `File "${data.filename}" — ${fileRows.length} baris mentah siap diproses.`;
            }

            statusBox.classList.remove('hidden');
            statusTitle.textContent = file.name;
            statusSub.textContent = fileSummaryText;

            const checkEl = document.getElementById('appendFileCheckNote');
            if (checkEl) {
                if (fileCheck) {
                    checkEl.textContent = fileCheck.message;
                    checkEl.className = 'mt-2 text-xs rounded-lg px-3 py-2 ' + (fileCheck.ok
                        ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
                        : 'bg-amber-50 text-amber-900 border border-amber-200');
                } else {
                    checkEl.className = 'hidden';
                }
            }

            const sample = fileRows.slice(0, 5);
            const keys = Object.keys(sample[0] || {}).filter(k => k !== '_sheet_name').slice(0, 5);
            previewBody.innerHTML = sample.map(r =>
                `<tr class="border-t border-slate-100">` +
                keys.map(k => `<td class="px-2.5 py-1.5 text-slate-700 whitespace-nowrap">${escapeHtml(String(r[k] ?? ''))}</td>`).join('') +
                `</tr>`
            ).join('');

            updateModalFooterSummary();
        } catch (err) {
            showModalAlert('Gagal membaca file tambahan: ' + err.message);
        }
    }

    // Daftar proyek & kebiasaan pemetaan keterangan -> proyek dari laporan yang sedang dibuka,
    // dipakai parser PDF supaya penamaan proyek konsisten dengan data sebelumnya.
    function buildPdfContext() {
        const existing = (targetDataset && Array.isArray(targetDataset.cleaned_rows)) ? targetDataset.cleaned_rows : [];
        const generic = /^(pemasukan umum|pengeluaran umum)$/i;
        const projects = new Set();
        const counts = {};
        existing.forEach(r => {
            const cat = String(r.category || '').trim();
            const desc = String(r.description || '').trim().toLowerCase();
            if (!cat || generic.test(cat)) return;
            projects.add(cat);
            if (desc) {
                counts[desc] = counts[desc] || {};
                counts[desc][cat] = (counts[desc][cat] || 0) + 1;
            }
        });
        const memoProject = {};
        Object.entries(counts).forEach(([desc, byCat]) => {
            memoProject[desc] = Object.entries(byCat).sort((a, b) => b[1] - a[1])[0][0];
        });
        return { knownProjects: [...projects], memoProject, channel: 'BCA' };
    }

    function getActivePayloadRows() {
        if (activeTab === 'manual') {
            return manualRows
                .filter(r => parseFlexibleNominal(r.Nominal) > 0 && String(r.Tanggal || '').trim() !== '')
                .map(r => ({
                    Tanggal: r.Tanggal,
                    'Tipe Transaksi': r['Tipe Transaksi'],
                    Kategori: String(r.Kategori || '').trim() || (r['Tipe Transaksi'] === 'Masuk' ? 'Pemasukan Umum' : 'Pengeluaran Umum'),
                    'Metode Bayar': String(r['Metode Bayar'] || '').trim() || 'Utama',
                    Keterangan: String(r.Keterangan || '').trim() || 'Input Manual',
                    Nominal: parseFlexibleNominal(r.Nominal),
                    _sheet_name: 'Input Manual'
                }));
        }
        return fileRows;
    }

    function updateModalFooterSummary() {
        const badge = document.getElementById('appendReadyCountBadge');
        if (!badge) return;
        const rows = getActivePayloadRows();
        badge.textContent = `${rows.length} baris siap digabung`;
    }

    async function submitAppend() {
        if (!targetDataset || !targetDataset.id) return;
        hideModalAlert();

        const rows = getActivePayloadRows();
        if (!rows.length) {
            showModalAlert('Belum ada baris transaksi valid dengan nominal > 0 untuk ditambahkan.');
            return;
        }

        const btn = document.getElementById('btnConfirmAppendDataset');
        const originalText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Menggabungkan & Menghitung Ulang...';

        const deduplicate = document.getElementById('appendDeduplicateCheckbox')?.checked ?? true;
        const removeOutliers = document.getElementById('appendOutliersCheckbox')?.checked ?? false;

        try {
            const res = await fetch(`/app-api/datasets/${targetDataset.id}/append`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    rows,
                    mapping: (activeTab === 'file' && filePayloadMapping) ? filePayloadMapping : undefined,
                    opening_balance: (activeTab === 'file' && fileOpeningBalance !== null) ? fileOpeningBalance : undefined,
                    month_openings: (activeTab === 'file' && fileMonthOpenings) ? fileMonthOpenings : undefined,
                    deduplicate,
                    remove_outliers: removeOutliers,
                    source_label: activeTab
                })
            });

            const data = await res.json();
            if (!res.ok) {
                showModalAlert(data.message || 'Gagal menggabungkan transaksi tambahan.');
                return;
            }

            closeModal();

            if (typeof fetchHistories === 'function') {
                fetchHistories();
            }
            if (data.dataset && typeof activateAnalysisResult === 'function') {
                activateAnalysisResult(data.dataset);
            }
            if (typeof showAlert === 'function') {
                const dupInfo = data.skipped_duplicates > 0 ? ` (${data.skipped_duplicates} duplikat identik dilewati)` : '';
                showAlert(`${data.message}${dupInfo}`, false);
            }
        } catch (err) {
            showModalAlert('Terjadi kesalahan jaringan: ' + err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = originalText;
        }
    }

    return {
        openModal,
        closeModal,
        switchTab,
        addManualRow,
        removeManualRow,
        updateManualField,
        handleSpreadsheetSelected,
        submitAppend
    };
})();
