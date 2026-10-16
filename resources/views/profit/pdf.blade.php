<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>تقرير الربح</title>
    <style>
        @page { margin: 12mm; }
        body { margin: 0; padding: 0; background: #fff; color: #000; font-family: xbriyaz, sans-serif; font-size: 12pt; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: middle; color: #000; background: #fff; }
        .head { margin-bottom: 8mm; }
        .head td { border: none; text-align: center; padding: 1mm 0; }
        .brand { font-size: 13pt; }
        .title { font-size: 20pt; padding-top: 2mm; }
        .range { font-size: 13pt; border-bottom: 1px solid #000; padding-bottom: 3mm; }
        .block { margin-bottom: 6mm; }
        .block td, .totals td { border: 1px solid #000; padding: 7px 8px; }
        .name { font-size: 15pt; }
        .label { font-size: 12pt; text-align: right; }
        .amount { width: 68mm; font-size: 13pt; text-align: right; }
        .line .label { padding-right: 14px; font-size: 12pt; }
        .muted { font-size: 12pt; }
        .net td { border: 2px solid #000; }
        .net .label { font-size: 14pt; }
        .net .amount { font-size: 18pt; }
        .section { font-size: 16pt; border: 2px solid #000; }
        .grand td { border: 2px solid #000; }
        .grand .label { font-size: 16pt; }
        .grand .amount { font-size: 22pt; }
    </style>
</head>
<body>
    <table class="head" cellspacing="0" cellpadding="0">
        <tr>
            <td class="brand">بناية ومحلات يعقوب أحمد حسن</td>
        </tr>
        <tr>
            <td class="title">تقرير الربح</td>
        </tr>
        <tr>
            <td class="range">من {{ $from }} إلى {{ $to }}</td>
        </tr>
    </table>

    @forelse ($rows as $row)
        <table class="block" cellspacing="0" cellpadding="0" dir="rtl">
            <tr>
                <td class="name" colspan="2">{{ $row['name'] }}</td>
            </tr>
            <tr>
                <td class="label">الدخل</td>
                <td class="amount" dir="ltr">{{ $row['income'] }}</td>
            </tr>
            <tr>
                <td class="label">المصروفات</td>
                <td class="amount" dir="ltr">{{ $row['expenses'] }}</td>
            </tr>
            @forelse ($row['expense_lines'] as $line)
                <tr class="line">
                    <td class="label">{{ $line['date'] }} — {{ $line['title'] }}</td>
                    <td class="amount" dir="ltr">{{ $line['amount'] }}</td>
                </tr>
            @empty
                <tr>
                    <td class="muted" colspan="2">لا مصروفات</td>
                </tr>
            @endforelse
            <tr>
                <td class="label">عقود الخدمة المسددة</td>
                <td class="amount" dir="ltr">{{ $row['services'] }}</td>
            </tr>
            @forelse ($row['service_lines'] as $line)
                <tr class="line">
                    <td class="label">{{ $line['title'] }}</td>
                    <td class="amount" dir="ltr">{{ $line['amount'] }}</td>
                </tr>
            @empty
                <tr>
                    <td class="muted" colspan="2">لا عقود</td>
                </tr>
            @endforelse
            <tr class="net">
                <td class="label">الصافي</td>
                <td class="amount" dir="ltr">{{ $row['net'] }}</td>
            </tr>
        </table>
    @empty
        <table class="block" cellspacing="0" cellpadding="0">
            <tr>
                <td class="muted">لا توجد عقارات في هذا التقرير.</td>
            </tr>
        </table>
    @endforelse

    <table class="totals" cellspacing="0" cellpadding="0" dir="rtl">
        <tr>
            <td class="section" colspan="2">المجموع</td>
        </tr>
        <tr>
            <td class="label">الدخل</td>
            <td class="amount" dir="ltr">{{ $totals['income'] }}</td>
        </tr>
        <tr>
            <td class="label">المصروفات</td>
            <td class="amount" dir="ltr">{{ $totals['expenses'] }}</td>
        </tr>
        <tr>
            <td class="label">عقود الخدمة المسددة</td>
            <td class="amount" dir="ltr">{{ $totals['services'] }}</td>
        </tr>
        <tr class="grand">
            <td class="label">الصافي</td>
            <td class="amount" dir="ltr">{{ $totals['net'] }}</td>
        </tr>
    </table>
</body>
</html>
