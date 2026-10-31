<!DOCTYPE html>
<html lang="ar-u-nu-latn" dir="ltr">
<head>
    <meta charset="utf-8">
    @include('receipts.styles')
</head>
<body class="for-pdf">
    @include('receipts.sheet', ['image' => 'path'])
</body>
</html>
