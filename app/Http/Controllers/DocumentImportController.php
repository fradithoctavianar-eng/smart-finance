<?php

namespace App\Http\Controllers;

use App\Services\DocumentMutationExtractorService;
use App\Services\FinancialReportAndForecastService;
use Illuminate\Http\Request;
use Throwable;

class DocumentImportController extends Controller
{
    /**
     * Menerima batch screenshot transaksi (JPG/PNG/WebP) dan/atau folder/kumpulan file PDF mutasi,
     * mengekstrak seluruh transaksi menjadi format tabel Excel/CSV standar Smart Finance.
     */
    public function extractBatch(
        Request $request,
        DocumentMutationExtractorService $extractor,
        FinancialReportAndForecastService $reportService
    ) {
        $request->validate([
            'files' => 'required|array|min:1|max:30',
            'files.*' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:20480',
            'default_channel' => 'nullable|string|max:80',
            'deduplicate' => 'nullable',
            'client_ocr_texts' => 'nullable|string',
        ]);

        try {
            $files = $request->file('files', []);
            $defaultChannel = trim((string) $request->input('default_channel', ''));
            $deduplicate = filter_var($request->input('deduplicate', true), FILTER_VALIDATE_BOOLEAN);

            $clientOcrTexts = [];
            $rawOcrJson = (string) $request->input('client_ocr_texts', '');
            if ($rawOcrJson !== '') {
                $decoded = json_decode($rawOcrJson, true);
                if (is_array($decoded)) {
                    $clientOcrTexts = $decoded;
                }
            }

            $result = $extractor->extractFromFiles(
                files: $files,
                clientOcrTexts: $clientOcrTexts,
                defaultChannel: $defaultChannel,
                deduplicate: $deduplicate
            );

            $result['suggested_mapping'] = $reportService->autoDetectMapping($result['headers']);

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Gagal mengekstrak dokumen/screenshot: ' . $e->getMessage(),
            ], 422);
        }
    }
}
