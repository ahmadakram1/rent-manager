<!DOCTYPE html>
<html lang="ar-u-nu-latn" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>تقرير الربح</title>
    <style>
        @page { margin: 12mm; }
        body {
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #000000;
            font-family: xbriyaz, sans-serif;
            font-size: 12pt;
        }
        table { border-collapse: collapse; border-spacing: 0; }
        td { vertical-align: middle; color: #000000; }

        table.mast { width: 100%; margin: 0 0 2mm; }
        table.mast td { border: none; background: #ffffff; text-align: center; padding: 0; }
        td.brand { font-size: 15pt; font-weight: bold; padding-bottom: 2mm; }
        td.title { font-size: 22pt; font-weight: bold; padding-bottom: 2mm; }
        td.range-wrap { padding-bottom: 3mm; border-bottom: 1px solid #000000; }
        table.range { width: auto; margin: 0 auto; }
        table.range td { border: none; background: #ffffff; font-size: 13pt; font-weight: bold; padding: 0 1.2mm; text-align: center; }

        table.gap { width: 100%; }
        table.gap td { height: 7mm; border: none; padding: 0; font-size: 1pt; line-height: 1pt; background: #ffffff; }

        table.section { width: 100%; page-break-inside: avoid; }
        td.bar {
            background: #e6e6e6;
            border: 1px solid #000000;
            font-size: 13.5pt;
            font-weight: bold;
            text-align: right;
            padding: 2.8mm 3.2mm;
        }
        td.bar-total { background: #d4d4d4; font-size: 15pt; }
        td.label {
            border: 1px solid #000000;
            background: #ffffff;
            text-align: right;
            font-size: 12pt;
            font-weight: bold;
            padding: 2.3mm 3.2mm;
        }
        td.amount {
            width: 58mm;
            border: 1px solid #000000;
            background: #ffffff;
            text-align: right;
            direction: ltr;
            font-size: 12pt;
            font-weight: bold;
            padding: 2.3mm 3.2mm;
            white-space: nowrap;
        }
        td.detail {
            font-weight: normal;
            font-size: 11.5pt;
            padding-top: 1.8mm;
            padding-bottom: 1.8mm;
            padding-left: 3.2mm;
            padding-right: 9mm;
        }
        td.amount.detail { padding-right: 3.2mm; font-weight: normal; }
        table.bits { width: 100%; }
        table.bits td { border: none; background: transparent; padding: 0; font-weight: normal; font-size: 11.5pt; }
        td.bit-date { width: 26mm; text-align: right; white-space: nowrap; direction: ltr; }
        td.bit-sep { width: 6mm; text-align: center; }
        td.bit-title { text-align: right; }

        tr.net td {
            border-top: 2px solid #000000;
            font-weight: bold;
            font-size: 13pt;
            padding-top: 2.8mm;
            padding-bottom: 2.8mm;
        }
        tr.net td.amount { font-size: 15pt; }
        tr.grand td { font-size: 14pt; }
        tr.grand td.amount { font-size: 20pt; }
    </style>
</head>
<body>
    @include('profit.sheet')
</body>
</html>
