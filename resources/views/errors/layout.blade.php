<!DOCTYPE html>
<html lang="ar-u-nu-latn" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #F4EFE6; color: #2B2622; font-family: "Segoe UI", Tahoma, sans-serif; }
        .box { background: #FFFDFB; padding: 2rem; border-radius: 1rem; max-width: 28rem; text-align: center; }
        a { display: inline-block; margin-top: 1rem; background: #5C4638; color: #FFFDFB; text-decoration: none; padding: .55rem 1rem; border-radius: .5rem; font-weight: 600; }
    </style>
</head>
<body>
    <div class="box">
        <h1>{{ $heading }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ url('/') }}">العودة للوحة</a>
    </div>
</body>
</html>
