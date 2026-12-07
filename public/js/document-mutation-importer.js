/**
 * DocumentMutationImporter
 * Modul frontend untuk memindai kumpulan Screenshot transaksi (JPG/PNG/WebP)
 * maupun satu Folder penuh berisi file PDF mutasi rekening / e-wallet,
 * mengonversinya menjadi format Excel (.xlsx) & CSV (.csv), serta menghubungkannya
 * langsung ke alur Pemetaan & Decision Support System.
 */
(function (window) {
    'use strict';

    const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    const MAX_BATCH_FILES = 30;

    const state = {
        rows: [],
        sheets: [],
        fileSummaries: [],
        extractionMode: '',
        duplicatesSkipped: 0,
        isProcessing: false
    };

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function escapeStr(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function filterSupportedFiles(fileList) {
        const valid = [];
        const ignored = [];
        Array.from(fileList || []).forEach(file => {
            if (!file || !file.name) return;
            if (file.name.startsWith('.')) return; // Abaikan file tersembunyi sistem (.DS_Store, dll.)
            const ext = file.name.split('.').pop().toLowerCase();
            if (ALLOWED_EXTENSIONS.includes(ext)) {
                valid.push(file);
            } else {
                ignored.push(file.name);
            }
        });
        return { valid: valid.slice(0, MAX_BATCH_FILES), ignoredCount: ignored.length, truncated: valid.length > MAX_BATCH_FILES };
    }

    function updateProgress(visible, text, pct = 0) {
        const wrap = document.getElementById('docScanProgressWrap');
        const label = document.getElementById('docScanProgressText');
        const bar = document.getElementById('docScanProgressBar');
        if (!wrap) return;
        if (!visible) {
            wrap.classList.add('hidden');
            return;
        }
        wrap.classList.remove('hidden');
        if (label) label.textContent = text;
        if (bar) bar.style.width = `${Math.min(100, Math.max(5, pct))}%`;
    }

    /**
     * Ekstraksi teks lokal di browser (PDF.js untuk PDF & Tesseract.js untuk gambar)
     * sebagai cadangan otomatis bila server belum dikonfigurasi GEMINI_API_KEY.
     */
    async function extractClientSideTexts(files) {
        const textMap = {};
        const total = files.length;

        if (typeof window.pdfjsLib !== 'undefined' && window.pdfjsLib.GlobalWorkerOptions) {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        }

        for (let i = 0; i < total; i++) {
            const file = files[i];
            const ext = file.name.split('.').pop().toLowerCase();
            const pct = Math.round(((i + 0.5) / total) * 70);
            updateProgress(true, `Membaca dokumen ${i + 1}/${total}: ${file.name}...`, pct);

            try {
                if (ext === 'pdf' && typeof window.pdfjsLib !== 'undefined') {
                    const buf = await file.arrayBuffer();
                    const pdfDoc = await window.pdfjsLib.getDocument({ data: buf }).promise;
                    let fullPdfText = '';
                    const maxPages = Math.min(pdfDoc.numPages, 15);
                    for (let p = 1; p <= maxPages; p++) {
                        const page = await pdfDoc.getPage(p);
                        const content = await page.getTextContent();
                        const pageLines = content.items.map(item => item.str).join(' ');
                        fullPdfText += pageLines + '\n';
                    }
                    if (fullPdfText.trim().length > 0) {
                        textMap[file.name] = fullPdfText.trim();
                    }
                } else if (['jpg', 'jpeg', 'png', 'webp'].includes(ext) && typeof window.Tesseract !== 'undefined') {
                    const ocrRes = await window.Tesseract.recognize(file, 'ind+eng');
                    const txt = ocrRes && ocrRes.data && ocrRes.data.text ? ocrRes.data.text.trim() : '';
                    if (txt.length > 0) {
                        textMap[file.name] = txt;
                    }
                }
            } catch (err) {
                console.warn('Client OCR skip untuk ' + file.name, err);
            }
        }

        return textMap;
    }

    async function handleSelectedFiles(rawFileList) {
        if (state.isProcessing) return;
        if (typeof window.hideAlert === 'function') window.hideAlert();

        const { valid, ignoredCount, truncated } = filterSupportedFiles(rawFileList);
        if (valid.length === 0) {
            if (typeof window.showAlert === 'function') {
                window.showAlert('Tidak ditemukan file PDF atau Screenshot (JPG, PNG, WebP) yang didukung pada pilihan tersebut.');
            }
            return;
        }

        state.isProcessing = true;
        setButtonsDisabled(true);

        try {
            const clientTexts = await extractClientSideTexts(valid);
            updateProgress(true, `Menganalisis & menyusun struktur transaksi dari ${valid.length} file...`, 85);

            const formData = new FormData();
            valid.forEach(f => formData.append('files[]', f, f.name));

            const channelInput = document.getElementById('docDefaultChannelInput');
            const dedupCheckbox = document.getElementById('docDeduplicateCheckbox');

            formData.append('default_channel', channelInput ? channelInput.value.trim() : '');
            formData.append('deduplicate', dedupCheckbox && dedupCheckbox.checked ? '1' : '0');
            formData.append('client_ocr_texts', JSON.stringify(clientTexts));

            const res = await fetch('/app-api/datasets/extract-documents', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json'
                },
                body: formData
            });

            const data = await res.json();
            if (!res.ok) {
                throw new Error(data.message || 'Gagal mengekstrak transaksi dari file.');
            }

            state.rows = Array.isArray(data.rows) ? data.rows : [];
            state.sheets = Array.isArray(data.sheets) ? data.sheets : ['Hasil Scan Mutasi'];
            state.fileSummaries = Array.isArray(data.file_summaries) ? data.file_summaries : [];
            state.extractionMode = data.extraction_mode || 'local_ocr_parser';
            state.duplicatesSkipped = Number(data.duplicates_skipped || 0);

            updateProgress(true, 'Selesai mengekstrak transaksi!', 100);
            setTimeout(() => updateProgress(false), 600);

            renderExtractionPreview(ignoredCount, truncated);

            if (state.rows.length === 0 && typeof window.showAlert === 'function') {
                window.showAlert('File berhasil dibaca, tetapi tidak ditemukan nominal transaksi yang jelas. Anda dapat menambahkan baris secara manual atau mengisi GEMINI_API_KEY di .env untuk pembacaan Vision AI penuh.');
            }
        } catch (err) {
            updateProgress(false);
            if (typeof window.showAlert === 'function') {
                window.showAlert('Gagal memproses dokumen/screenshot: ' + err.message);
            }
        } finally {
            state.isProcessing = false;
            setButtonsDisabled(false);
        }
    }

    function setButtonsDisabled(disabled) {
        ['btnSelectDocFiles', 'btnSelectDocFolder'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = disabled;
        });
    }

    function renderExtractionPreview(ignoredCount = 0, truncated = false) {
        const box = document.getElementById('docImporterPreviewBox');
        if (!box) return;
        box.classList.remove('hidden');

        // Mode & status badge
        const modeBadge = document.getElementById('docExtractionModeBadge');
        if (modeBadge) {
            const isAi = state.extractionMode === 'gemini_vision_ai';
            modeBadge.textContent = isAi ? 'Mode: Gemini Vision AI' : 'Mode: OCR & PDF Parser Lokal';
            modeBadge.className = isAi
                ? 'px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold'
                : 'px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 text-xs font-semibold';
        }

        // File summaries
        const summaryContainer = document.getElementById('docFileSummariesList');
        if (summaryContainer) {
            let html = state.fileSummaries.map(fs => {
                const ok = fs.transactions_found > 0;
                const badgeCls = ok
                    ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                    : 'bg-amber-50 border-amber-200 text-amber-800';
                return `
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs ${badgeCls}" title="${escapeStr(fs.warning || '')}">
                        <span class="font-semibold">${escapeStr(fs.type)}:</span>
                        <span class="truncate max-w-[160px]">${escapeStr(fs.filename)}</span>
                        <span class="font-bold">(${fs.transactions_found} trx)</span>
                    </span>
                `;
            }).join('');

            if (state.duplicatesSkipped > 0) {
                html += `<span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-xs font-medium">${state.duplicatesSkipped} duplikat dilewati</span>`;
            }
            if (ignoredCount > 0) {
                html += `<span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-500 text-xs">${ignoredCount} file non-PDF/gambar diabaikan</span>`;
            }
            if (truncated) {
                html += `<span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 text-xs">Maksimal ${MAX_BATCH_FILES} file per batch</span>`;
            }
            summaryContainer.innerHTML = html;
        }

        // Tampilkan tombol gabung jika sudah ada dataset Excel/CSV yang diunggah sebelumnya
        const mergeBtn = document.getElementById('btnMergeWithExistingUpload');
        if (mergeBtn) {
            const hasExisting = typeof window.uploadedRawState !== 'undefined'
                && window.uploadedRawState
                && Array.isArray(window.uploadedRawState.rows)
                && window.uploadedRawState.rows.length > 0;
            if (hasExisting) {
                mergeBtn.classList.remove('hidden');
            } else {
                mergeBtn.classList.add('hidden');
            }
        }

        recalculateSummaryAndRenderTable();
    }

    function recalculateSummaryAndRenderTable() {
        let totalIn = 0;
        let totalOut = 0;

        state.rows.forEach(r => {
            const amt = Math.abs(Number(r.Nominal || 0));
            const isIncome = String(r['Tipe Transaksi']).toLowerCase() === 'masuk';
            r.Nominal = amt;
            r['Nominal Masuk'] = isIncome ? amt : 0;
            r['Nominal Keluar'] = !isIncome ? amt : 0;
            if (isIncome) totalIn += amt;
            else totalOut += amt;
        });

        const fmtIdr = (num) => new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0
        }).format(num);

        const countEl = document.getElementById('docExtractedCount');
        const inEl = document.getElementById('docExtractedIncome');
        const outEl = document.getElementById('docExtractedExpense');
        if (countEl) countEl.textContent = `${state.rows.length} transaksi`;
        if (inEl) inEl.textContent = fmtIdr(totalIn);
        if (outEl) outEl.textContent = fmtIdr(totalOut);

        const tbody = document.getElementById('docExtractedTableBody');
        if (!tbody) return;

        if (state.rows.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="px-3 py-6 text-center text-xs text-slate-400">
                        Belum ada baris transaksi. Klik "+ Tambah Baris Manual" atau unggah screenshot/PDF lain.
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = state.rows.map((row, idx) => {
            const isIncome = String(row['Tipe Transaksi']).toLowerCase() === 'masuk';
            return `
                <tr class="hover:bg-slate-50/80">
                    <td class="px-2.5 py-2">
                        <input type="date" value="${escapeStr(row.Tanggal)}"
                               onchange="DocumentMutationImporter.updateRow(${idx}, 'Tanggal', this.value)"
                               class="px-2 py-1 rounded-lg border border-slate-200 text-xs text-slate-800 bg-white">
                    </td>
                    <td class="px-2.5 py-2">
                        <select onchange="DocumentMutationImporter.updateRow(${idx}, 'Tipe Transaksi', this.value)"
                                class="px-2 py-1 rounded-lg border border-slate-200 text-xs font-semibold ${isIncome ? 'text-emerald-700 bg-emerald-50/60' : 'text-rose-700 bg-rose-50/60'}">
                            <option value="Masuk" ${isIncome ? 'selected' : ''}>Masuk</option>
                            <option value="Keluar" ${!isIncome ? 'selected' : ''}>Keluar</option>
                        </select>
                    </td>
                    <td class="px-2.5 py-2">
                        <input type="text" value="${escapeStr(row.Kategori)}"
                               onchange="DocumentMutationImporter.updateRow(${idx}, 'Kategori', this.value)"
                               class="w-28 px-2 py-1 rounded-lg border border-slate-200 text-xs text-slate-800 bg-white">
                    </td>
                    <td class="px-2.5 py-2">
                        <input type="text" value="${escapeStr(row['Metode Bayar'])}"
                               onchange="DocumentMutationImporter.updateRow(${idx}, 'Metode Bayar', this.value)"
                               class="w-28 px-2 py-1 rounded-lg border border-slate-200 text-xs text-slate-800 bg-white">
                    </td>
                    <td class="px-2.5 py-2">
                        <input type="text" value="${escapeStr(row.Keterangan)}"
                               onchange="DocumentMutationImporter.updateRow(${idx}, 'Keterangan', this.value)"
                               class="w-48 px-2 py-1 rounded-lg border border-slate-200 text-xs text-slate-800 bg-white">
                    </td>
                    <td class="px-2.5 py-2">
                        <input type="number" min="0" step="100" value="${Number(row.Nominal || 0)}"
                               onchange="DocumentMutationImporter.updateRow(${idx}, 'Nominal', Number(this.value))"
                               class="w-28 px-2 py-1 rounded-lg border border-slate-200 text-xs font-semibold text-right text-slate-900 bg-white">
                    </td>
                    <td class="px-2.5 py-2 text-xs text-slate-500 max-w-[130px] truncate" title="${escapeStr(row['Sumber File'] || '')}">
                        ${escapeStr(row['Sumber File'] || '-')}
                    </td>
                    <td class="px-2.5 py-2 text-right">
                        <button type="button" onclick="DocumentMutationImporter.removeRow(${idx})"
                                class="px-2 py-1 rounded-md text-xs text-rose-600 hover:bg-rose-50 font-medium">
                            Hapus
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function updateRow(idx, field, value) {
        if (!state.rows[idx]) return;
        state.rows[idx][field] = value;
        if (field === 'Tanggal' && typeof value === 'string' && value.length >= 7) {
            const monthNames = {
                '01': 'Januari', '02': 'Februari', '03': 'Maret', '04': 'April',
                '05': 'Mei', '06': 'Juni', '07': 'Juli', '08': 'Agustus',
                '09': 'September', '10': 'Oktober', '11': 'November', '12': 'Desember'
            };
            const [y, m] = value.split('-');
            if (monthNames[m]) {
                state.rows[idx]._sheet_name = `${monthNames[m]} ${y}`;
            }
        }
        recalculateSummaryAndRenderTable();
    }

    function removeRow(idx) {
        state.rows.splice(idx, 1);
        recalculateSummaryAndRenderTable();
    }

    function addManualRow() {
        const today = new Date().toISOString().slice(0, 10);
        const channelInput = document.getElementById('docDefaultChannelInput');
        const defaultChan = channelInput && channelInput.value.trim() !== '' ? channelInput.value.trim() : 'E-Wallet';
        state.rows.push({
            Tanggal: today,
            'Tipe Transaksi': 'Keluar',
            Kategori: 'Kebutuhan',
            'Metode Bayar': defaultChan,
            Keterangan: 'Transaksi Manual',
            Nominal: 0,
            'Nominal Masuk': 0,
            'Nominal Keluar': 0,
            'Sumber File': 'Input Manual',
            _sheet_name: 'Hasil Scan Mutasi'
        });
        const box = document.getElementById('docImporterPreviewBox');
        if (box) box.classList.remove('hidden');
        recalculateSummaryAndRenderTable();
    }

    function buildCleanExportRows() {
        return state.rows
            .filter(r => Number(r.Nominal || 0) > 0)
            .map(r => {
                const amt = Math.abs(Number(r.Nominal || 0));
                const isInc = String(r['Tipe Transaksi']).toLowerCase() === 'masuk';
                return {
                    'Tanggal': r.Tanggal,
                    'Tipe Transaksi': isInc ? 'Masuk' : 'Keluar',
                    'Kategori': r.Kategori || (isInc ? 'Penghasilan' : 'Kebutuhan'),
                    'Metode Bayar': r['Metode Bayar'] || 'E-Wallet',
                    'Keterangan': r.Keterangan || 'Transaksi',
                    'Nominal': amt,
                    'Nominal Masuk': isInc ? amt : 0,
                    'Nominal Keluar': !isInc ? amt : 0,
                    'Sumber File': r['Sumber File'] || ''
                };
            });
    }

    function exportToExcel() {
        const cleanRows = buildCleanExportRows();
        if (cleanRows.length === 0) {
            if (typeof window.showAlert === 'function') window.showAlert('Tidak ada transaksi valid untuk diekspor ke Excel.');
            return;
        }
        if (typeof XLSX === 'undefined') {
            exportToCsv();
            return;
        }

        const wb = XLSX.utils.book_new();
        // Sheet utama gabungan
        const wsAll = XLSX.utils.json_to_sheet(cleanRows);
        XLSX.utils.book_append_sheet(wb, wsAll, 'Semua Transaksi');

        // Kelompokkan per bulan seperti Data_Keuangan_Fradith_Rapih-v5.xlsx
        const byMonth = {};
        state.rows.forEach((r, idx) => {
            if (Number(r.Nominal || 0) <= 0) return;
            const sheetLabel = (r._sheet_name || 'Mutasi').slice(0, 31);
            if (!byMonth[sheetLabel]) byMonth[sheetLabel] = [];
            const amt = Math.abs(Number(r.Nominal || 0));
            const isInc = String(r['Tipe Transaksi']).toLowerCase() === 'masuk';
            byMonth[sheetLabel].push({
                'Tanggal': r.Tanggal,
                'Tipe Transaksi': isInc ? 'Masuk' : 'Keluar',
                'Kategori': r.Kategori,
                'Metode Bayar': r['Metode Bayar'],
                'Keterangan': r.Keterangan,
                'Nominal': amt,
                'Nominal Masuk': isInc ? amt : 0,
                'Nominal Keluar': !isInc ? amt : 0,
                'Sumber File': r['Sumber File'] || ''
            });
        });

        Object.entries(byMonth).forEach(([sheetName, rows]) => {
            if (sheetName !== 'Semua Transaksi') {
                const ws = XLSX.utils.json_to_sheet(rows);
                XLSX.utils.book_append_sheet(wb, ws, sheetName);
            }
        });

        const stamp = new Date().toISOString().slice(0, 10);
        XLSX.writeFile(wb, `Hasil_Scan_Mutasi_${stamp}.xlsx`);
    }

    function exportToCsv() {
        const cleanRows = buildCleanExportRows();
        if (cleanRows.length === 0) {
            if (typeof window.showAlert === 'function') window.showAlert('Tidak ada transaksi valid untuk diekspor ke CSV.');
            return;
        }

        const headers = ['Tanggal', 'Tipe Transaksi', 'Kategori', 'Metode Bayar', 'Keterangan', 'Nominal', 'Nominal Masuk', 'Nominal Keluar', 'Sumber File'];
        const lines = [headers.join(',')];

        cleanRows.forEach(r => {
            lines.push(headers.map(h => {
                const val = r[h] ?? '';
                if (typeof val === 'number') return val;
                return `"${String(val).replace(/"/g, '""')}"`;
            }).join(','));
        });

        const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Hasil_Scan_Mutasi_${new Date().toISOString().slice(0, 10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    }

    function proceedToMappingStep() {
        const validRows = state.rows.filter(r => Number(r.Nominal || 0) > 0);
        if (validRows.length === 0) {
            if (typeof window.showAlert === 'function') window.showAlert('Tambahkan atau pindai minimal 1 transaksi valid sebelum melanjutkan.');
            return;
        }

        const headers = ['Tanggal', 'Tipe Transaksi', 'Kategori', 'Metode Bayar', 'Keterangan', 'Nominal', 'Nominal Masuk', 'Nominal Keluar', 'Sumber File', '_sheet_name'];
        const uniqueSheets = Array.from(new Set(validRows.map(r => r._sheet_name || 'Hasil Scan Mutasi')));

        window.uploadedRawState = {
            filename: `Hasil_Scan_Mutasi_${new Date().toISOString().slice(0, 10)}.xlsx`,
            headers: headers,
            sheets: uniqueSheets,
            rows: validRows,
            suggestedMapping: typeof window.autoGuessMapping === 'function'
                ? window.autoGuessMapping(headers)
                : {
                    date: 'Tanggal',
                    amount: 'Nominal',
                    type: 'Tipe Transaksi',
                    description: 'Keterangan',
                    category: 'Kategori',
                    channel: 'Metode Bayar'
                }
        };

        if (typeof window.populateMappingStep === 'function') window.populateMappingStep();
        if (typeof window.goToStep === 'function') window.goToStep(2);
    }

    function mergeIntoExistingUpload() {
        const validRows = state.rows.filter(r => Number(r.Nominal || 0) > 0);
        if (validRows.length === 0) return;

        if (!window.uploadedRawState || !Array.isArray(window.uploadedRawState.rows)) {
            proceedToMappingStep();
            return;
        }

        window.uploadedRawState.rows = window.uploadedRawState.rows.concat(validRows);
        const extraSheets = Array.from(new Set(validRows.map(r => r._sheet_name || 'Hasil Scan Mutasi')));
        extraSheets.forEach(s => {
            if (!window.uploadedRawState.sheets.includes(s)) {
                window.uploadedRawState.sheets.push(s);
            }
        });

        if (typeof window.populateMappingStep === 'function') window.populateMappingStep();
        if (typeof window.goToStep === 'function') window.goToStep(2);
        if (typeof window.showAlert === 'function') {
            window.showAlert(`Berhasil menggabungkan ${validRows.length} transaksi hasil scan ke dataset utama.`, false);
        }
    }

    function init() {
        const filesInput = document.getElementById('docFilesInput');
        const folderInput = document.getElementById('docFolderInput');
        const dropzone = document.getElementById('docDropzoneArea');

        if (filesInput) {
            filesInput.addEventListener('change', (e) => {
                handleSelectedFiles(e.target.files);
                e.target.value = '';
            });
        }

        if (folderInput) {
            folderInput.addEventListener('change', (e) => {
                handleSelectedFiles(e.target.files);
                e.target.value = '';
            });
        }

        if (dropzone) {
            ['dragenter', 'dragover'].forEach(evtName => {
                dropzone.addEventListener(evtName, (e) => {
                    e.preventDefault();
                    dropzone.classList.add('border-slate-900', 'bg-slate-50');
                });
            });
            ['dragleave', 'drop'].forEach(evtName => {
                dropzone.addEventListener(evtName, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('border-slate-900', 'bg-slate-50');
                });
            });
            dropzone.addEventListener('drop', (e) => {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    handleSelectedFiles(e.dataTransfer.files);
                }
            });
        }
    }

    window.DocumentMutationImporter = {
        init,
        handleSelectedFiles,
        updateRow,
        removeRow,
        addManualRow,
        exportToExcel,
        exportToCsv,
        proceedToMappingStep,
        mergeIntoExistingUpload
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window);
