<!DOCTYPE html>
<html lang="ar-u-nu-latn" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $documentTitle ?? $title_ar ?? 'طباعة' }}</title>
    @vite(['resources/css/app.css'])
    @include('receipts.styles')
    <style>
        body.for-print { background: #ececec; }
        .toolbar { display: flex; justify-content: center; gap: 12px; padding: 16px; font-family: "Segoe UI", Tahoma, sans-serif; }
        .toolbar button { cursor: pointer; border: 1px solid #222; border-radius: 8px; background: #fff; color: #111; font: inherit; font-weight: 700; font-size: 16px; padding: 10px 18px; }
        .toolbar button:hover { background: #f3f3f3; }
        .page { max-width: 920px; margin: 0 auto 28px; padding: 0 16px 28px; }
        .sheet-wrap { background: #ffffff; padding: 22px 18px 16px; }
        @page { margin: 0; size: auto; }
        @media print {
            @page { margin: 0; size: auto; }
            html, body { margin: 0; padding: 0; background: #fff; }
            body.for-print { background: #fff; }
            .no-print { display: none !important; }
            .page { max-width: none; margin: 0; padding: 0; }
            .sheet-wrap { padding: 12mm; }
        }
    </style>
</head>
<body class="for-print">
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">طباعة</button>
    </div>
    <div class="page">
        <div class="sheet-wrap">
            @yield('sheet')
        </div>
    </div>
    @if (! empty($autoprint))
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    @endif
    <style>
        @page { margin: 0 !important; size: auto !important; }
        @media print {
            @page { margin: 0 !important; size: auto !important; }
            html, body { margin: 0 !important; padding: 0 !important; }
        }
    </style>
</body>
</html>
