<table class="mast" cellspacing="0" cellpadding="0">
    <tr>
        <td class="brand">بناية ومحلات يعقوب أحمد حسن</td>
    </tr>
    <tr>
        <td class="title">تقرير الربح</td>
    </tr>
    <tr>
        <td class="range-wrap">
            <table class="range" cellspacing="0" cellpadding="0" dir="rtl" align="center">
                <tr>
                    <td class="rw">من</td>
                    <td class="rd" dir="ltr">{{ $from }}</td>
                    <td class="rw">إلى</td>
                    <td class="rd" dir="ltr">{{ $to }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<table class="gap" cellspacing="0" cellpadding="0"><tr><td>&nbsp;</td></tr></table>

@forelse ($rows as $row)
    <table class="section property" cellspacing="0" cellpadding="0" dir="rtl">
        <tr>
            <td class="bar" colspan="2" bgcolor="#e6e6e6">{{ $row['name'] }}</td>
        </tr>
        <tr>
            <td class="label">الدخل</td>
            <td class="amount" dir="ltr" align="right">{{ $row['income'] }}</td>
        </tr>
        <tr>
            <td class="label">المصروفات</td>
            <td class="amount" dir="ltr" align="right">{{ $row['expenses'] }}</td>
        </tr>
        @forelse ($row['expense_lines'] as $line)
            <tr class="line">
                <td class="label detail">
                    <table class="bits" cellspacing="0" cellpadding="0" dir="rtl">
                        <tr>
                            <td class="bit-date" dir="ltr">{{ $line['date'] }}</td>
                            <td class="bit-sep">—</td>
                            <td class="bit-title">{{ $line['title'] }}</td>
                        </tr>
                    </table>
                </td>
                <td class="amount detail" dir="ltr" align="right">{{ $line['amount'] }}</td>
            </tr>
        @empty
            <tr class="line">
                <td class="label detail">لا مصروفات</td>
                <td class="amount detail"></td>
            </tr>
        @endforelse
        <tr>
            <td class="label">عقود الخدمة المسددة</td>
            <td class="amount" dir="ltr" align="right">{{ $row['services'] }}</td>
        </tr>
        @forelse ($row['service_lines'] as $line)
            <tr class="line">
                <td class="label detail">{{ $line['title'] }}</td>
                <td class="amount detail" dir="ltr" align="right">{{ $line['amount'] }}</td>
            </tr>
        @empty
            <tr class="line">
                <td class="label detail">لا عقود</td>
                <td class="amount detail"></td>
            </tr>
        @endforelse
        <tr class="net">
            <td class="label">الصافي</td>
            <td class="amount" dir="ltr" align="right">{{ $row['net'] }}</td>
        </tr>
    </table>
    <table class="gap" cellspacing="0" cellpadding="0"><tr><td>&nbsp;</td></tr></table>
@empty
    <table class="section" cellspacing="0" cellpadding="0">
        <tr>
            <td class="label">لا توجد عقارات في هذا التقرير.</td>
        </tr>
    </table>
    <table class="gap" cellspacing="0" cellpadding="0"><tr><td>&nbsp;</td></tr></table>
@endforelse

<table class="section totals" cellspacing="0" cellpadding="0" dir="rtl">
    <tr>
        <td class="bar bar-total" colspan="2" bgcolor="#d4d4d4">المجموع</td>
    </tr>
    <tr>
        <td class="label">الدخل</td>
        <td class="amount" dir="ltr" align="right">{{ $totals['income'] }}</td>
    </tr>
    <tr>
        <td class="label">المصروفات</td>
        <td class="amount" dir="ltr" align="right">{{ $totals['expenses'] }}</td>
    </tr>
    <tr>
        <td class="label">عقود الخدمة المسددة</td>
        <td class="amount" dir="ltr" align="right">{{ $totals['services'] }}</td>
    </tr>
    <tr class="net grand">
        <td class="label">الصافي</td>
        <td class="amount" dir="ltr" align="right">{{ $totals['net'] }}</td>
    </tr>
</table>
