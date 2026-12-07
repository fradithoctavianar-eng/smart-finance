# Paket Revisi: Penghapusan Fitur 1B (Scan Screenshot & Folder PDF Mutasi)

Paket ZIP ini berisi seluruh file pembaruan yang siap diekstrak dan ditimpa (*replace*) langsung ke folder root proyek `smart-finance-backend`.

## Ringkasan Perubahan

1. **Penghapusan Kartu & Preview 1B (`resources/views/dashboard.blade.php`)**
   - Menghapus kartu **1B. Scan Screenshot & Folder PDF Mutasi** serta kotak preview hasil ekstraksi dokumen pada Langkah 1, sehingga tampilan Langkah 1 fokus penuh pada unggah file **Excel (.xlsx/.xls)** dan **CSV (.csv)**.
2. **Penyesuaian Modal + Tambah Data (`dashboard.blade.php` & `public/js/dataset-append-manager.js`)**
   - Menghapus tab **Scan Screenshot / PDF Mutasi** di dalam modal **+ Tambah Data**, menyisakan **1. Input Manual Cepat** dan **2. Gabung File Excel / CSV** yang terhubung penuh ke fitur deduplikasi & filter outlier.
3. **Pembersihan Script & Route (`resources/views/layouts/app.blade.php`, `routes/web.php`, `routes/api.php`)**
   - Menghapus pemanggilan library eksternal `pdf.js`, `tesseract.js`, `document-mutation-importer.js`, serta endpoint `/datasets/extract-documents` agar halaman lebih ringan dan bersih.

## Cara Pemasangan

1. Ekstrak folder `smart-finance-backend/` dari ZIP ini dan timpa (*replace*) ke folder root proyek `smart-finance-backend` Anda.
2. *(Opsional)* Jika sebelumnya Anda sudah mengekstrak paket revisi OCR/PDF, Anda dapat menghapus 3 file lama berikut agar proyek tetap rapi:
   - `app/Http/Controllers/DocumentImportController.php`
   - `app/Services/DocumentMutationExtractorService.php`
   - `public/js/document-mutation-importer.js`
3. Jalankan `php artisan route:clear && php artisan view:clear` (opsional) lalu muat ulang halaman `/dashboard`.
