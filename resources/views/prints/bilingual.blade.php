@php
    $officeEn = $officeEn ?? \App\Support\PrintDocument::officeEn();
    $officeAr = $officeAr ?? \App\Support\PrintDocument::officeAr();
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
                    <td class="en brand" width="50%">{{ $officeEn }}</td>
                    <td class="ar brand" width="50%" dir="rtl">{{ $officeAr }}</td>
                </tr>
            </table>
        </td>
    </tr>
    @if (! empty($property))
        <tr class="data">
            <td class="en lbl" width="28%" dir="ltr">Property</td>
            @include('receipts.value', ['value' => $property, 'class' => 'place-name'])
            <td class="ar lbl" width="28%" dir="rtl">العقار</td>
        </tr>
    @endif
    <tr>
        <td class="heading" colspan="3">
            <table class="pair" width="100%" cellspacing="0" cellpadding="0" dir="ltr">
                <tr>
                    <td class="en title" width="50%">{{ $title_en }}</td>
                    <td class="ar title" width="50%" dir="rtl">{{ $title_ar }}</td>
                </tr>
            </table>
        </td>
    </tr>
    @foreach ($fields as $row)
        @if (! empty($row['rule']))
            <tr class="split"><td colspan="3"></td></tr>
        @else
            <tr class="data">
                <td class="en lbl" width="28%" dir="ltr">{{ $row['en_label'] }}</td>
                @include('receipts.value', ['value' => $row['value']])
                <td class="ar lbl" width="28%" dir="rtl">{{ $row['ar_label'] }}</td>
            </tr>
        @endif
    @endforeach
    @if (! empty($footer_en) || ! empty($footer_ar))
        <tr>
            <td class="foot-cell" colspan="3">
                <table width="100%" cellspacing="0" cellpadding="0" dir="ltr">
                    <tr>
                        <td class="en foot" width="50%">{{ $footer_en ?? '' }}</td>
                        <td class="ar foot" width="50%" dir="rtl">{{ $footer_ar ?? '' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    @endif
</table>
