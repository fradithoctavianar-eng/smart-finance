/**
 * BcaStatementParser
 * Mengubah teks berposisi dari PDF "Rekening Giro / Tabungan BCA" (hasil pdf.js)
 * menjadi baris transaksi siap gabung ke dashboard.
 *
 * Input  : pages = [{ items: [{ str, x, y }] }]
 *          x = posisi horizontal sebagai pecahan lebar halaman (0..1)
 *          y = posisi vertikal dari atas halaman (satuan bebas, satu halaman konsisten)
 * Output : { rows, summary, check, period }
 *
 * Aturan inti:
 *  - Nominal berakhiran "DB" = Keluar, tanpa "DB" (kredit) = Masuk.
 *  - Baris pertama mutasi berisi tanggal; baris di bawahnya (tanpa tanggal) adalah lanjutan keterangan.
 *  - Mutasi dicocokkan ke ringkasan bank di halaman terakhir (total CR/DB + jumlah transaksi).
 */
(function (root) {
    'use strict';

    const MONTHS = {
        januari: 1, februari: 2, maret: 3, april: 4, mei: 5, juni: 6,
        juli: 7, agustus: 8, september: 9, oktober: 10, november: 11, desember: 12,
        january: 1, february: 2, march: 3, may: 5, june: 6, july: 7, august: 8, october: 10, december: 12
    };

    // Batas kolom (pecahan lebar halaman)
    const COL = {
        date: [0, 0.13],
        type: [0.13, 0.31],
        detail: [0.31, 0.52],
        cbg: [0.52, 0.60],
        mutasi: [0.60, 0.80],
        saldo: [0.80, 1.05]
    };

    const inCol = (x, [a, b]) => x >= a && x < b;

    function groupRows(items, tol) {
        const sorted = items.slice().sort((p, q) => p.y - q.y || p.x - q.x);
        const rows = [];
        sorted.forEach(it => {
            const last = rows[rows.length - 1];
            if (last && Math.abs(last.y - it.y) <= tol) {
                last.items.push(it);
            } else {
                rows.push({ y: it.y, items: [it] });
            }
        });
        rows.forEach(r => r.items.sort((p, q) => p.x - q.x));
        return rows;
    }

    function cell(row, range) {
        return row.items
            .filter(it => inCol(it.x, range))
            .map(it => it.str.trim())
            .filter(Boolean)
            .join(' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function rowText(row) {
        return row.items.map(it => it.str.trim()).filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
    }

    function parseAmount(str) {
        const m = String(str || '').match(/\d[\d,]*\.\d{2}|\d[\d,]*/);
        if (!m) return 0;
        const n = parseFloat(m[0].replace(/,/g, ''));
        return Number.isFinite(n) ? n : 0;
    }

    function norm(s) {
        return String(s || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function titleCase(s) {
        return String(s || '').toLowerCase().replace(/(^|[\s\-\/])([a-z])/g, (_, a, b) => a + b.toUpperCase());
    }

    function stripTypeSuffix(t) {
        return String(t || '').replace(/\s+(DB|CR)$/i, '').trim();
    }

    function detectPeriod(rows) {
        for (const r of rows) {
            const m = rowText(r).match(/PERIODE\s*:?\s*([A-Za-z]+)\s+(\d{4})/i);
            if (m && MONTHS[m[1].toLowerCase()]) {
                return { month: MONTHS[m[1].toLowerCase()], year: parseInt(m[2], 10), label: titleCase(m[1]) + ' ' + m[2] };
            }
        }
        return null;
    }

    function isoDate(dd, mm, period) {
        const now = new Date();
        let year = period ? period.year : now.getFullYear();
        const month = parseInt(mm, 10);
        if (period && period.month === 1 && month === 12) year -= 1;
        return year + '-' + String(month).padStart(2, '0') + '-' + String(parseInt(dd, 10)).padStart(2, '0');
    }

    /** Kumpulkan transaksi mentah (tanpa interpretasi keterangan). */
    function collectRaw(pages, opts) {
        const tol = (opts && opts.rowTolerance) || 3;
        let period = null;
        const txs = [];
        const summaryTexts = [];
        let current = null;

        pages.forEach(page => {
            const rows = groupRows(page.items || [], tol);
            if (!period) period = detectPeriod(rows);

            const headerIdx = rows.findIndex(r => {
                const t = rowText(r).toUpperCase();
                return t.includes('TANGGAL') && t.includes('KETERANGAN') && t.includes('SALDO');
            });
            if (headerIdx === -1) return;

            for (let i = headerIdx + 1; i < rows.length; i++) {
                const row = rows[i];
                const full = rowText(row);
                if (!full) continue;
                if (/^Bersambung/i.test(full)) break;

                const dateCell = cell(row, COL.date);
                const isDate = /^\d{2}\/\d{2}$/.test(dateCell);

                if (!isDate && /^(SALDO AWAL|MUTASI CR|MUTASI DB|SALDO AKHIR)\s*:/i.test(full)) {
                    summaryTexts.push(full);
                    continue;
                }

                if (isDate) {
                    current = {
                        dd: dateCell.slice(0, 2),
                        mm: dateCell.slice(3, 5),
                        typeText: cell(row, COL.type),
                        details: [],
                        mutasi: cell(row, COL.mutasi),
                        saldo: cell(row, COL.saldo)
                    };
                    const d = cell(row, COL.detail);
                    if (d) current.details.push(d);
                    txs.push(current);
                } else if (current) {
                    const t = cell(row, COL.type);
                    if (t && !/^TANGGAL\s*:/i.test(t)) current.typeText += ' ' + t;
                    const d = cell(row, COL.detail);
                    if (d) current.details.push(d);
                    const mu = cell(row, COL.mutasi);
                    if (mu && !current.mutasi) current.mutasi = mu;
                    const sa = cell(row, COL.saldo);
                    if (sa && !current.saldo) current.saldo = sa;
                }
            }
        });

        return { txs, period, summaryTexts };
    }

    const REF_RE = /^\d{4}\/FT[A-Z]+\/WS\d+$/;
    const NOISE_RES = [
        /^[-.]+$/,
        /^[\d.,]+$/,                       // nominal ulang / nomor rekening
        /^\d{2}\/\d{2}\s+\S+$/,            // "15/10 95051"
        /^\d{2}\/\d{2}\s+WSID\S+$/,        // "16/10 WSID0950500"
        /^BIF (TRANSFER|BIAYA TXN) (DR|KE)$/i,
        /^DR\s*\d+$/i,
        /^KBB$/i
    ];

    function cleanDetails(details) {
        return details
            .map(s => s.trim())
            .filter(s => s && !REF_RE.test(s) && !NOISE_RES.some(re => re.test(s)));
    }

    /** Tebak nama proyek dari teks bebas berdasar daftar proyek yang dikenal. */
    function findKnownProject(text, projectMap) {
        const n = norm(text);
        if (!n) return '';
        let best = '';
        Object.keys(projectMap).forEach(k => {
            if (k.length >= 3 && n.includes(k) && k.length > norm(best).length) best = projectMap[k];
        });
        return best;
    }

    // Samakan penulisan proyek yang sama (beda huruf besar/kecil atau urutan daftar "A, B, C").
    function canonKey(p) {
        return String(p).toLowerCase().split(',').map(t => t.trim().replace(/\s+/g, ' ')).filter(Boolean).sort().join(',');
    }

    function parse(pages, ctx) {
        ctx = ctx || {};
        const canonMap = {};
        (ctx.knownProjects || []).forEach(p => { if (p) canonMap[canonKey(p)] = p; });
        const canon = (p) => {
            if (!p) return p;
            const k = canonKey(p);
            if (!canonMap[k]) canonMap[k] = p;
            return canonMap[k];
        };
        const { txs, period, summaryTexts } = collectRaw(pages, ctx);

        // Daftar proyek dikenal: dari dataset yang sudah ada + dipelajari dari PDF ini
        const projectMap = {};
        (ctx.knownProjects || []).forEach(p => { if (p && norm(p).length >= 3) projectMap[norm(p)] = p; });

        // Lewat pertama: pelajari proyek dari transaksi transfer keluar berformat [memo, proyek, penerima]
        txs.forEach(tx => {
            tx._clean = cleanDetails(tx.details);
            tx._isTrsf = /^TRSF E-BANKING/i.test(tx.typeText) && tx.details.some(d => REF_RE.test(d));
            tx._isDb = /\bDB\b/.test(tx.mutasi) || (!/\bCR\b/.test(tx.mutasi) && /\bDB\b/.test(tx.typeText));
            if (tx._isTrsf && tx._isDb && tx._clean.length >= 3) {
                const proj = tx._clean[tx._clean.length - 2];
                if (norm(proj).length >= 3 && !projectMap[norm(proj)]) projectMap[norm(proj)] = proj;
            }
        });

        const memoProject = {};
        Object.entries(ctx.memoProject || {}).forEach(([k, v]) => { memoProject[norm(k)] = v; });

        const sheetName = period ? period.label : (ctx.filename || 'PDF');
        const channel = ctx.channel || 'BCA';
        const rows = [];
        let opening = null;
        let creditTotal = 0, debitTotal = 0, creditCount = 0, debitCount = 0;

        txs.forEach(tx => {
            const amount = parseAmount(tx.mutasi);
            if (/^SALDO AWAL/i.test(tx.typeText)) {
                opening = parseAmount(tx.saldo);
                return;
            }
            if (!(amount > 0)) return;

            const c = tx._clean;
            const isDb = tx._isDb;
            let description = '';
            let project = '';

            if (tx._isTrsf) {
                const cp = c.length ? c[c.length - 1] : '';
                if (isDb) {
                    if (c.length === 1 && /SHOPEE|DANA|GOPAY|OVO|LINKAJA/i.test(c[0])) {
                        const w = c[0].match(/SHOPEEPAY|SHOPEE|DANA|GOPAY|OVO|LINKAJA/i)[0];
                        description = 'Transfer ' + titleCase(w);
                    } else if (c.length === 1) {
                        description = 'Transfer ke ' + cp;
                    } else if (c.length === 2) {
                        if (projectMap[norm(c[0])]) {
                            project = projectMap[norm(c[0])];
                            description = 'Transfer ke ' + cp;
                        } else {
                            description = c[0];
                        }
                    } else {
                        description = c.slice(0, c.length - 2).join(' ');
                        project = c[c.length - 2];
                    }
                } else {
                    const memo = c.slice(0, -1).join(' ');
                    description = 'Uang Masuk' + (memo ? ': ' + memo : '') + (cp ? ' (' + cp + ')' : '');
                    project = findKnownProject(memo, projectMap);
                }
            } else {
                const label = titleCase(stripTypeSuffix(tx.typeText));
                if (/^BIAYA ADM/i.test(tx.typeText)) {
                    description = 'Biaya Admin Bank';
                } else {
                    description = (isDb ? '' : 'Uang Masuk ') + label + (c.length ? ': ' + c.join(' ') : '');
                    if (!isDb) description = description.replace(/^Uang Masuk (.*)$/, 'Uang Masuk ($1)');
                }
            }

            description = description.replace(/\s+/g, ' ').trim() || (isDb ? 'Pengeluaran' : 'Pemasukan');
            project = canon(project);

            if (!project) {
                const hit = memoProject[norm(description)];
                if (hit) project = hit;
            }

            if (isDb) { debitTotal += amount; debitCount++; } else { creditTotal += amount; creditCount++; }

            rows.push({
                'Tanggal': isoDate(tx.dd, tx.mm, period),
                'Keterangan': description,
                'Proyek': project,
                'Tipe Transaksi': isDb ? 'Keluar' : 'Masuk',
                'Nominal': amount,
                'Metode Bayar': channel,
                '_sheet_name': sheetName
            });
        });

        // Ringkasan bank (halaman terakhir) untuk verifikasi
        const declared = { opening: null, closing: null, creditTotal: null, creditCount: null, debitTotal: null, debitCount: null };
        summaryTexts.forEach(t => {
            let m;
            if ((m = t.match(/^SALDO AWAL\s*:\s*([\d,]+\.\d{2})/i))) declared.opening = parseAmount(m[1]);
            if ((m = t.match(/^SALDO AKHIR\s*:\s*([\d,]+\.\d{2})/i))) declared.closing = parseAmount(m[1]);
            if ((m = t.match(/^MUTASI CR\s*:\s*([\d,]+\.\d{2})\s+(\d+)/i))) { declared.creditTotal = parseAmount(m[1]); declared.creditCount = parseInt(m[2], 10); }
            if ((m = t.match(/^MUTASI DB\s*:\s*([\d,]+\.\d{2})\s+(\d+)/i))) { declared.debitTotal = parseAmount(m[1]); declared.debitCount = parseInt(m[2], 10); }
        });

        const near = (a, b) => a !== null && Math.abs(a - b) < 0.5;
        const hasDeclared = declared.creditTotal !== null && declared.debitTotal !== null;
        const ok = hasDeclared &&
            near(declared.creditTotal, creditTotal) && near(declared.debitTotal, debitTotal) &&
            declared.creditCount === creditCount && declared.debitCount === debitCount;

        return {
            rows,
            period,
            summary: { opening, creditTotal, creditCount, debitTotal, debitCount },
            declared,
            check: {
                available: hasDeclared,
                ok,
                message: !hasDeclared
                    ? 'Ringkasan bank tidak ditemukan di PDF, total tidak dapat diverifikasi.'
                    : ok
                        ? 'Total & jumlah transaksi cocok dengan ringkasan bank (' + creditCount + ' masuk, ' + debitCount + ' keluar).'
                        : 'Tidak cocok dengan ringkasan bank: terbaca ' + creditCount + ' masuk / ' + debitCount + ' keluar, bank mencatat ' +
                          declared.creditCount + ' / ' + declared.debitCount + '. Periksa hasilnya sebelum digabung.'
            }
        };
    }

    /** Baca PDF dengan pdf.js lalu parse. Memerlukan window.pdfjsLib. */
    async function parseFile(file, ctx) {
        const lib = root.pdfjsLib;
        if (!lib) throw new Error('Library pdf.js belum termuat. Muat ulang halaman lalu coba lagi.');
        if (lib.GlobalWorkerOptions && !lib.GlobalWorkerOptions.workerSrc) {
            lib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        }
        const buf = await file.arrayBuffer();
        const pdf = await lib.getDocument({ data: buf }).promise;
        const pages = [];
        for (let p = 1; p <= pdf.numPages; p++) {
            const page = await pdf.getPage(p);
            const vp = page.getViewport({ scale: 1 });
            const tc = await page.getTextContent();
            const items = tc.items
                .filter(it => typeof it.str === 'string' && it.str.trim() !== '')
                .map(it => ({ str: it.str, x: it.transform[4] / vp.width, y: vp.height - it.transform[5] }));
            pages.push({ items });
        }
        return parse(pages, Object.assign({ filename: file.name }, ctx || {}));
    }

    /** Apakah teks halaman pertama terlihat seperti mutasi BCA? */
    function looksLikeBca(pages) {
        const first = (pages[0] && pages[0].items) || [];
        const t = first.map(i => i.str).join(' ').toUpperCase();
        return t.includes('MUTASI') && t.includes('SALDO') && t.includes('KETERANGAN');
    }

    const api = { parse, parseFile, looksLikeBca };
    root.BcaStatementParser = api;
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
