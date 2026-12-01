document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fileInput = document.getElementById('csvFileInput');
    const statusText = document.getElementById('inspectStatusText');
    const mappingForm = document.getElementById('mappingConfigForm');
    const checkboxContainer = document.getElementById('dynamicHeaderCheckboxes');
    const loadSampleBtn = document.getElementById('loadSampleBtn');

    let selectedFile = null;

    loadSampleBtn?.addEventListener('click', async () => {
        loadSampleBtn.disabled = true;
        loadSampleBtn.textContent = 'Memuat Data Contoh...';
        try {
            const res = await fetch('/web-api/csv/histories/sample', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (res.ok && data.history?.id) {
                window.location.href = `/dashboard/history/${data.history.id}`;
            } else {
                alert(data.message || 'Gagal memuat dataset contoh.');
            }
        } catch (err) {
            alert('Terjadi kesalahan jaringan.');
        } finally {
            loadSampleBtn.disabled = false;
            loadSampleBtn.textContent = 'Coba Data Contoh';
        }
    });

    fileInput?.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;

        selectedFile = file;
        statusText.textContent = 'Membaca struktur header CSV Anda...';

        const formData = new FormData();
        formData.append('csv_file', file);

        try {
            const res = await fetch('/web-api/csv/inspect', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: formData
            });

            const data = await res.json();
            if (!res.ok) {
                statusText.textContent = data.message || 'Gagal membaca header CSV.';
                return;
            }

            renderPostUploadHeaderPicker(file.name, data.headers, data.suggested_mapping || {});
            statusText.textContent = '';
        } catch (err) {
            statusText.textContent = 'Gagal terhubung ke server.';
        }
    });

    function renderPostUploadHeaderPicker(filename, headers, suggested) {
        document.getElementById('selectedFilenameBadge').textContent = filename;
        document.getElementById('historyTitleInput').value = filename.replace(/\.csv$/i, '');

        // Update indikator langkah ke-2
        const step2 = document.getElementById('stepBadge2');
        step2.classList.remove('border-[#E2E8F0]', 'bg-[#F8FAFC]', 'text-[#64748B]');
        step2.classList.add('border-[#334155]', 'bg-white', 'text-[#1E293B]');

        // Render checklist kolom asli milik CSV user
        checkboxContainer.innerHTML = '';
        headers.forEach((header) => {
            const label = document.createElement('label');
            label.className = 'flex items-center gap-2.5 p-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] text-sm text-[#1E293B] cursor-pointer';
            label.innerHTML = `
                <input type="checkbox" name="visible_col" value="${header}" checked class="rounded border-[#CBD5E1] text-[#334155]">
                <span class="truncate">${header}</span>
            `;
            checkboxContainer.appendChild(label);
        });

        populateSelect('mapDateSelect', headers, suggested.date, false);
        populateSelect('mapAmountSelect', headers, suggested.amount, false);
        populateSelect('mapTypeSelect', headers, suggested.type, true);
        populateSelect('mapCategorySelect', headers, suggested.category, true);
        populateSelect('mapDescriptionSelect', headers, suggested.description, true);
        populateSelect('mapCurrencySelect', headers, suggested.currency, true);

        mappingForm.classList.remove('hidden');
    }

    function populateSelect(selectId, headers, selectedVal, allowEmpty) {
        const select = document.getElementById(selectId);
        select.innerHTML = allowEmpty ? '<option value="">-- Tidak Ada / Otomatis --</option>' : '';
        headers.forEach((h) => {
            const opt = document.createElement('option');
            opt.value = h;
            opt.textContent = h;
            if (selectedVal && selectedVal === h) {
                opt.selected = true;
            }
            select.appendChild(opt);
        });
    }

    mappingForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!selectedFile) return;

        const checkedCols = Array.from(document.querySelectorAll('input[name="visible_col"]:checked'))
            .map(el => el.value);

        if (checkedCols.length === 0) {
            alert('Pilih minimal satu kolom untuk ditampilkan.');
            return;
        }

        const columnMapping = {
            date: document.getElementById('mapDateSelect').value,
            amount: document.getElementById('mapAmountSelect').value,
            type: document.getElementById('mapTypeSelect').value || null,
            category: document.getElementById('mapCategorySelect').value || null,
            description: document.getElementById('mapDescriptionSelect').value || null,
            currency: document.getElementById('mapCurrencySelect').value || null,
        };

        const submitBtn = document.getElementById('submitAnalysisBtn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Memproses Model Prediksi...';

        const formData = new FormData();
        formData.append('csv_file', selectedFile);
        formData.append('title', document.getElementById('historyTitleInput').value);
        formData.append('visible_columns', JSON.stringify(checkedCols));
        formData.append('column_mapping', JSON.stringify(columnMapping));
        formData.append('filter_outliers', document.getElementById('filterOutliersCheckbox').checked ? '1' : '0');

        try {
            const res = await fetch('/web-api/csv/histories', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: formData
            });

            const data = await res.json();
            if (res.ok && data.history?.id) {
                window.location.href = `/dashboard/history/${data.history.id}`;
            } else {
                alert(data.message || 'Gagal memproses file CSV.');
            }
        } catch (err) {
            alert('Terjadi kesalahan saat mengirim data.');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Proses & Rekomendasikan Model';
        }
    });
});
