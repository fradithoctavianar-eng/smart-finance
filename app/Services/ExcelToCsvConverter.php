<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class ExcelToCsvConverter
{
    public static function parseUploadedFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if ($ext === 'xlsx') {
            return self::parseXlsxAllSheets($file->getRealPath());
        }

        return self::parseCsvFile($file->getRealPath());
    }

    public static function parseCsvFile(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('File CSV tidak dapat dibaca.');
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", trim($content));

        if (empty($lines)) {
            return ['headers' => [], 'rows' => [], 'sheets' => ['CSV']];
        }

        $firstLine = $lines[0];
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $parsed = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parsed[] = str_getcsv($line, $delimiter);
        }

        if (empty($parsed)) {
            return ['headers' => [], 'rows' => [], 'sheets' => ['CSV']];
        }

        $headers = array_map(fn($h) => trim((string) $h), array_shift($parsed));
        $rows = [];
        foreach ($parsed as $r) {
            $assoc = [];
            foreach ($headers as $idx => $h) {
                $key = $h !== '' ? $h : 'Kolom_' . ($idx + 1);
                $assoc[$key] = isset($r[$idx]) ? trim((string) $r[$idx]) : '';
            }
            $rows[] = $assoc;
        }

        return [
            'headers' => array_keys($rows[0] ?? array_flip($headers)),
            'rows' => $rows,
            'sheets' => ['CSV'],
        ];
    }

    public static function parseXlsxAllSheets(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Excel (.xlsx) tidak valid atau rusak.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $xml = new SimpleXMLElement($sharedXml);
            foreach ($xml->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } else {
                    $text = '';
                    foreach ($si->r as $run) {
                        $text .= (string) $run->t;
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        $dateStyleIndexes = self::extractDateStyleIndexes($zip->getFromName('xl/styles.xml'));
        $sheetList = self::resolveWorkbookSheets($zip);

        $masterHeaders = [];
        $allRows = [];
        $sheetNames = [];

        foreach ($sheetList as $sheetInfo) {
            $sheetXml = $zip->getFromName($sheetInfo['target']);
            if ($sheetXml === false) {
                continue;
            }

            $sheetName = $sheetInfo['name'];
            $sheetNames[] = $sheetName;

            $xml = new SimpleXMLElement($sheetXml);
            if (!isset($xml->sheetData->row)) {
                continue;
            }

            $rawTable = [];
            foreach ($xml->sheetData->row as $row) {
                $rowValues = [];
                $expectedColIndex = 0;

                foreach ($row->c as $cell) {
                    $cellRef = (string) $cell['r'];
                    $colLetters = preg_replace('/[0-9]/', '', $cellRef);
                    $colIndex = self::columnLettersToIndex($colLetters);

                    while ($expectedColIndex < $colIndex) {
                        $rowValues[] = '';
                        $expectedColIndex++;
                    }

                    $type = (string) $cell['t'];
                    $styleIdx = isset($cell['s']) ? (int) $cell['s'] : -1;
                    $value = '';

                    if ($type === 's') {
                        $idx = (int) $cell->v;
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = (string) ($cell->is->t ?? '');
                    } elseif (isset($cell->v)) {
                        $rawVal = (string) $cell->v;
                        if (is_numeric($rawVal) && in_array($styleIdx, $dateStyleIndexes, true) && (float) $rawVal > 25569) {
                            $unixTimestamp = (int) round(((float) $rawVal - 25569) * 86400);
                            $value = gmdate('Y-m-d', $unixTimestamp);
                        } else {
                            $value = $rawVal;
                        }
                    }

                    $rowValues[] = trim($value);
                    $expectedColIndex++;
                }

                if (implode('', $rowValues) !== '') {
                    $rawTable[] = $rowValues;
                }
            }

            if (count($rawTable) < 2) {
                continue;
            }

            // Lewati judul/blok info di atas tabel (mis. "Sistem Pembayaran", "Deal", dst.) bila header sebenarnya
            // baru muncul beberapa baris ke bawah.
            $headerRowIdx = self::detectHeaderRowIndex($rawTable);
            if ($headerRowIdx > 0) {
                $rawTable = array_slice($rawTable, $headerRowIdx);
            }
            if (count($rawTable) < 2) {
                continue;
            }

            $sheetHeaders = array_map(fn($h) => trim((string) $h), array_shift($rawTable));
            if (empty($masterHeaders)) {
                $masterHeaders = $sheetHeaders;
            }

            foreach ($rawTable as $r) {
                $assoc = [];
                foreach ($sheetHeaders as $idx => $h) {
                    $colName = $h !== '' ? $h : ($masterHeaders[$idx] ?? 'Kolom_' . ($idx + 1));
                    $assoc[$colName] = $r[$idx] ?? '';
                }
                $assoc['_sheet_name'] = $sheetName;
                $allRows[] = $assoc;
            }
        }

        $zip->close();

        if (!empty($masterHeaders) && !in_array('_sheet_name', $masterHeaders, true)) {
            $masterHeaders[] = '_sheet_name';
        }

        return [
            'headers' => $masterHeaders,
            'rows' => $allRows,
            'sheets' => $sheetNames ?: ['Sheet1'],
        ];
    }

    /**
     * Cari baris header tabel transaksi: baris (dalam 30 baris pertama) yang memuat kolom tanggal
     * sekaligus kolom nominal / debet / kredit. Jika tidak ada, pakai baris pertama seperti sebelumnya.
     */
    private static function detectHeaderRowIndex(array $table): int
    {
        $limit = min(count($table), 30);
        for ($i = 0; $i < $limit; $i++) {
            $hasDate = false;
            $hasAmount = false;
            foreach ($table[$i] as $cell) {
                $v = strtolower(trim((string) $cell));
                if ($v === '') {
                    continue;
                }
                if (in_array($v, ['date', 'tanggal', 'tgl', 'waktu', 'tanggal transaksi'], true)) {
                    $hasDate = true;
                }
                if (preg_match('/^(nominal|jumlah|amount|debet|debit|kredit|credit|uang masuk|uang keluar|pemasukan|pengeluaran)\b/', $v)) {
                    $hasAmount = true;
                }
            }
            if ($hasDate && $hasAmount) {
                return $i;
            }
        }

        return 0;
    }

    private static function resolveWorkbookSheets(ZipArchive $zip): array
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml === false || $relsXml === false) {
            return [['name' => 'Sheet1', 'target' => 'xl/worksheets/sheet1.xml']];
        }

        $rels = new SimpleXMLElement($relsXml);
        $relMap = [];
        foreach ($rels->Relationship as $rel) {
            $id = (string) $rel['Id'];
            $target = ltrim((string) $rel['Target'], '/');
            if (!str_starts_with($target, 'xl/')) {
                $target = 'xl/' . $target;
            }
            $relMap[$id] = $target;
        }

        $wb = new SimpleXMLElement($workbookXml);
        $sheets = [];

        if (isset($wb->sheets->sheet)) {
            foreach ($wb->sheets->sheet as $s) {
                $name = (string) $s['name'];
                $attrs = $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $rId = (string) ($attrs['id'] ?? '');
                if ($rId !== '' && isset($relMap[$rId])) {
                    $sheets[] = [
                        'name' => $name,
                        'target' => $relMap[$rId],
                    ];
                }
            }
        }

        return !empty($sheets) ? $sheets : [['name' => 'Sheet1', 'target' => 'xl/worksheets/sheet1.xml']];
    }

    private static function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord(strtoupper($letters[$i])) - 64);
        }
        return max(0, $index - 1);
    }

    private static function extractDateStyleIndexes(string|false $stylesXml): array
    {
        if ($stylesXml === false) {
            return [];
        }

        $xml = new SimpleXMLElement($stylesXml);
        $customDateNumFmts = [];

        if (isset($xml->numFmts->numFmt)) {
            foreach ($xml->numFmts->numFmt as $numFmt) {
                $id = (int) $numFmt['numFmtId'];
                $code = strtolower((string) $numFmt['formatCode']);
                if (preg_match('/[ymd]/', $code)) {
                    $customDateNumFmts[] = $id;
                }
            }
        }

        $builtInDateIds = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];
        $allDateIds = array_merge($builtInDateIds, $customDateNumFmts);

        $dateStyles = [];
        if (isset($xml->cellXfs->xf)) {
            $i = 0;
            foreach ($xml->cellXfs->xf as $xf) {
                $numFmtId = (int) $xf['numFmtId'];
                if (in_array($numFmtId, $allDateIds, true)) {
                    $dateStyles[] = $i;
                }
                $i++;
            }
        }

        return $dateStyles;
    }
}
