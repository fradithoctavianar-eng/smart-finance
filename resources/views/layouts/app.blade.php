<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Personal Finance Intelligence System')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <style>
        body {
            background-color: #F8FAFC;
            color: #1E293B;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        .scroll-box { max-height: 420px; overflow: auto; overscroll-behavior: contain; }
        .scroll-box thead th { position: sticky; top: 0; z-index: 1; background: #F8FAFC; box-shadow: 0 1px 0 #E2E8F0; }
        .scroll-box tfoot td, .scroll-box tfoot th { position: sticky; bottom: 0; background: #F8FAFC; box-shadow: 0 -1px 0 #E2E8F0; }
        @media print {
            .scroll-box { max-height: none !important; overflow: visible !important; }
            .no-print { display: none !important; }
            body { background: #FFFFFF !important; }
            .print-shadow-none { box-shadow: none !important; border: 1px solid #CBD5E1 !important; }
        }
    </style>
</head>
<body class="min-h-screen antialiased">
    @yield('content')
    <script src="{{ asset('js/bca-statement-parser.js') }}" defer></script>
    <script src="{{ asset('js/dataset-append-manager.js') }}" defer></script>
</body>
</html>
