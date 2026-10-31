<!DOCTYPE html>
<html lang="ar-u-nu-latn" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تقرير الربح</title>
    @vite(['resources/css/app.css'])
    <style>
        body.for-print {
            background: #ececec;
            color: #000000;
            font-family: "Cairo", Tahoma, "Segoe UI", sans-serif;
            font-size: 12pt;
            overflow-x: auto;
        }
        .toolbar { display: flex; justify-content: center; gap: 12px; padding: 16px; font-family: "Cairo", "Segoe UI", Tahoma, sans-serif; }
        .toolbar button { cursor: pointer; border: 1px solid #222; border-radius: 8px; background: #fff; color: #111; font: inherit; font-weight: 700; font-size: 16px; padding: 10px 18px; }
        .toolbar button:hover { background: #f3f3f3; }
        .page { max-width: 920px; margin: 0 auto 28px; padding: 0 16px 28px; }
        .sheet-wrap { background: #ffffff; padding: 22px 18px 16px; }
        table { border-collapse: collapse; border-spacing: 0; }
        td { vertical-align: middle; color: #000000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        table.mast { width: 100%; margin: 0 0 2mm; }
        table.mast td { border: none; background: #ffffff; text-align: center; padding: 0; }
        td.brand { font-size: 15pt; font-weight: 700; padding-bottom: 2mm; }
        td.title { font-size: 22pt; font-weight: 700; padding-bottom: 2mm; }
        td.range-wrap { padding-bottom: 3mm; border-bottom: 1px solid #000000; }
        table.range { width: auto; margin: 0 auto; }
        table.range td { border: none; background: #ffffff; font-size: 13pt; font-weight: 700; padding: 0 1.2mm; text-align: center; }

        table.gap { width: 100%; }
        table.gap td { height: 7mm; border: none; padding: 0; font-size: 1pt; line-height: 1pt; background: #ffffff; }

        table.section { width: 100%; page-break-inside: avoid; }
        td.bar {
            background: #e6e6e6;
            border: 1px solid #000000;
            font-size: 13.5pt;
            font-weight: 700;
            text-align: right;
            padding: 2.8mm 3.2mm;
        }
        td.bar-total { background: #d4d4d4; font-size: 15pt; }
        td.label {
            border: 1px solid #000000;
            background: #ffffff;
            text-align: right;
            font-size: 12pt;
            font-weight: 700;
            padding: 2.3mm 3.2mm;
        }
        td.amount {
            width: 58mm;
            border: 1px solid #000000;
            background: #ffffff;
            text-align: right;
            direction: ltr;
            font-size: 12pt;
            font-weight: 700;
            padding: 2.3mm 3.2mm;
            white-space: nowrap;
        }
        td.detail {
            font-weight: 500;
            font-size: 11.5pt;
            padding-top: 1.8mm;
            padding-bottom: 1.8mm;
            padding-left: 3.2mm;
            padding-right: 9mm;
        }
        td.amount.detail { padding-right: 3.2mm; font-weight: 500; }
        table.bits { width: 100%; }
        table.bits td { border: none; background: transparent; padding: 0; font-weight: 500; font-size: 11.5pt; }
        td.bit-date { width: 26mm; text-align: right; white-space: nowrap; direction: ltr; }
        td.bit-sep { width: 6mm; text-align: center; }
        td.bit-title { text-align: right; }

        tr.net td {
            border-top: 2px solid #000000;
            font-weight: 700;
            font-size: 13pt;
            padding-top: 2.8mm;
            padding-bottom: 2.8mm;
        }
        tr.net td.amount { font-size: 15pt; }
        tr.grand td { font-size: 14pt; }
        tr.grand td.amount { font-size: 20pt; }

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
            @include('profit.sheet')
        </div>
    </div>
    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
    <style>
        @page { margin: 0 !important; size: auto !important; }
        @media print {
            @page { margin: 0 !important; size: auto !important; }
            html, body { margin: 0 !important; padding: 0 !important; }
        }
    </style>
</body>
</html>
