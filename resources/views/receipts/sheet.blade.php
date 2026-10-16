@php
    $rows = [];
    foreach ($fields as $field) {
        $rows[] = $field;
    }
    foreach ($checks as $check) {
        $rows[] = [
            'en_label' => 'Check no.',
            'ar_label' => 'رقم الشيك',
            'value' => $check['number'],
        ];
        $rows[] = [
            'en_label' => 'Bank',
            'ar_label' => 'البنك',
            'value' => $check['bank'],
        ];
        $rows[] = [
            'en_label' => 'Due date',
            'ar_label' => 'الاستحقاق',
            'value' => $check['due'],
        ];
        $rows[] = [
            'en_label' => 'Amount',
            'ar_label' => 'المبلغ',
            'value' => $check['amount'],
        ];
    }
    $rows[] = [
        'en_label' => $en['coverage_label'],
        'ar_label' => $ar['coverage_label'],
        'value' => $coverage,
    ];
    if ($notes) {
        $rows[] = [
            'en_label' => $en['notes_label'],
            'ar_label' => $ar['notes_label'],
            'value' => $notes,
        ];
    }
@endphp
<table class="sheet" width="100%" cellspacing="0" cellpadding="0" dir="ltr">
    <colgroup>
        <col style="width: 28%">
        <col style="width: 44%">
        <col style="width: 28%">
    </colgroup>
    <tr>
        <td class="band" colspan="3">
            <table width="100%" cellspacing="0" cellpadding="0" dir="ltr">
                <tr>
                    <td class="en brand" width="50%">{{ $en['kicker'] }}</td>
                    <td class="ar brand" width="50%" dir="rtl">{{ $ar['kicker'] }}</td>
                </tr>
            </table>
        </td>
    </tr>
    <tr class="data">
        <td class="en lbl" width="28%" dir="ltr">{{ $en['property_label'] }}</td>
        @include('receipts.value', ['value' => $property, 'class' => 'place-name'])
        <td class="ar lbl" width="28%" dir="rtl">{{ $ar['property_label'] }}</td>
    </tr>
    <tr>
        <td class="heading" colspan="3">
            <table class="pair" width="100%" cellspacing="0" cellpadding="0" dir="ltr">
                <tr>
                    <td class="en title" width="50%">{{ $en['title'] }}</td>
                    <td class="ar title" width="50%" dir="rtl">{{ $ar['title'] }}</td>
                </tr>
            </table>
        </td>
    </tr>
    <tr class="data">
        <td class="en lbl" width="28%" dir="ltr">{{ $en['number_label'] }}</td>
        @include('receipts.value', ['value' => $number, 'class' => 'no-value'])
        <td class="ar lbl" width="28%" dir="rtl">{{ $ar['number_label'] }}</td>
    </tr>
    <tr class="data amount">
        <td class="en lbl" width="28%" dir="ltr">{{ $en['amount_label'] }}</td>
        @include('receipts.value', ['value' => $amount, 'class' => 'amount-value', 'large' => true])
        <td class="ar lbl" width="28%" dir="rtl">{{ $ar['amount_label'] }}</td>
    </tr>
    @foreach ($rows as $row)
        <tr class="data">
            <td class="en lbl" width="28%" dir="ltr">{{ $row['en_label'] }}</td>
            @include('receipts.value', ['value' => $row['value']])
            <td class="ar lbl" width="28%" dir="rtl">{{ $row['ar_label'] }}</td>
        </tr>
    @endforeach
    <tr>
        <td class="sign-cell" colspan="3">
            <table class="signs" width="100%" cellspacing="0" cellpadding="0" dir="ltr">
                <tr>
                    @foreach ($signatures as $sign)
                        <td class="sign{{ $loop->first ? '' : ' split' }}" width="33%">
                            <div class="sign-en">{{ $sign['label_en'] }}</div>
                            <table class="sign-rule" align="center" width="72%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td class="sign-pad">
                                        @if (! empty($sign[$image]))
                                            <img src="{{ $sign[$image] }}" alt="{{ $sign['label_en'] }}" height="32">
                                        @else
                                            &nbsp;
                                        @endif
                                    </td>
                                </tr>
                            </table>
                            <div class="sign-ar" dir="rtl">{{ $sign['label_ar'] }}</div>
                        </td>
                    @endforeach
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="foot-cell" colspan="3">
            <table width="100%" cellspacing="0" cellpadding="0" dir="ltr">
                <tr>
                    <td class="en foot" width="50%">{{ $en['footer'] }}</td>
                    <td class="ar foot" width="50%" dir="rtl">{{ $ar['footer'] }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
