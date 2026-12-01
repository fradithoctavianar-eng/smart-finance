document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const canvas = document.getElementById('forecastChart');
    const payload = window.FORECAST_PAYLOAD;

    if (canvas && payload && payload.historical_dates) {
        const histDates = payload.historical_dates || [];
        const histVals = payload.historical_values || [];
        const fDates = payload.forecast_dates || [];
        const bestModel = payload.recommended_model;
        const fVals = payload.models?.[bestModel]?.predictions || [];

        const labels = [...histDates, ...fDates];
        const historicalSeries = [...histVals, ...Array(fDates.length).fill(null)];
        const forecastSeries = [
            ...Array(Math.max(0, histVals.length - 1)).fill(null),
            histVals[histVals.length - 1] ?? null,
            ...fVals
        ];

        // Palet warna kalem & nyaman di mata (Muted Slate Blue & Soft Sage Green — tanpa neon)
        new Chart(canvas, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Arus Kas Historis',
                        data: historicalSeries,
                        borderColor: '#334155',
                        backgroundColor: 'rgba(51, 65, 85, 0.08)',
                        borderWidth: 2,
                        tension: 0.25,
                        pointRadius: 2.5,
                        fill: true
                    },
                    {
                        label: `Proyeksi (${bestModel})`,
                        data: forecastSeries,
                        borderColor: '#15803D',
                        backgroundColor: 'rgba(21, 128, 61, 0.08)',
                        borderDash: [6, 4],
                        borderWidth: 2,
                        tension: 0.25,
                        pointRadius: 3,
                        fill: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: { color: '#334155', font: { size: 12 } }
                    }
                },
                scales: {
                    x: {
                        grid: { color: '#F1F5F9' },
                        ticks: { color: '#64748B', maxTicksLimit: 10 }
                    },
                    y: {
                        grid: { color: '#F1F5F9' },
                        ticks: { color: '#64748B' }
                    }
                }
            }
        });
    }

    const manualForm = document.getElementById('manualTransactionForm');
    manualForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const url = manualForm.getAttribute('data-url');
        const formData = new FormData(manualForm);

        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: formData
            });
            if (res.ok) {
                window.location.reload();
            } else {
                const data = await res.json();
                alert(data.message || 'Gagal menambah transaksi.');
            }
        } catch (err) {
            alert('Kesalahan jaringan saat menyimpan transaksi.');
        }
    });
});
