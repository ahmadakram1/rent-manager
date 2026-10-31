<!DOCTYPE html>
<html lang="ar-u-nu-latn" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; background: #f4efe6; color: #2b2622; font-family: Tahoma, sans-serif; }
        .toolbar { display: flex; justify-content: center; padding: 16px; }
        .toolbar button { cursor: pointer; border: 1px solid #5c4638; border-radius: 8px; background: #fffdfb; color: #5c4638; font: inherit; font-weight: 600; padding: 8px 16px; }
        .page { max-width: 820px; margin: 0 auto 24px; padding: 0 16px 24px; }
        .sheet { background: #fffdfb; border: 2px solid #5c4638; border-radius: 16px; overflow: hidden; }
        .head { background: #5c4638; color: #fffdfb; padding: 18px 22px; }
        .head p { margin: 0; }
        h1 { margin: 4px 0 0; font-size: 26px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 10px 18px; border-bottom: 1px solid #e4d8c8; }
        td:first-child { width: 28%; color: #7d756c; }
        .note { padding: 14px 18px; }
        @page { margin: 0; size: auto; }
        @media print {
            @page { margin: 0; size: auto; }
            html, body { margin: 0; padding: 0; background: #fff; }
            .toolbar { display: none; }
            .page { max-width: none; margin: 0; padding: 12mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">طباعة</button></div>
    <div class="page">
        <article class="sheet">
            <header class="head">
                <p>{{ $subtitle ?? 'إدارة العقارات والإيجارات' }}</p>
                <h1>{{ $title }}</h1>
            </header>
            <table>
                @foreach ($rows as [$label, $value])
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
            @if (! empty($lines))
                <table>
                    @foreach ($lines as $line)
                        <tr>
                            <td colspan="2">{{ $line }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
            @if (! empty($note))
                <p class="note">{{ $note }}</p>
            @endif
        </article>
    </div>
    <style>
        @page { margin: 0 !important; size: auto !important; }
        @media print {
            @page { margin: 0 !important; size: auto !important; }
            html, body { margin: 0 !important; padding: 0 !important; }
        }
    </style>
</body>
</html>
