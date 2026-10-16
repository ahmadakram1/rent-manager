# إدارة العقارات والإيجارات

نظام لمشغّل واحد يدير عمائر وشققًا ومحلات، بعقود سنوية وتحصيل شهري، وسند قبض إلكتروني موقّع. الواجهة عربية من اليمين إلى اليسار.

التقنية: Laravel 13 و PHP 8.3 و Inertia و React و Tailwind و MySQL. لا طوابير ولا Redis ولا تخزين سحابي.

## الدخول المحلي

| البيان | القيمة |
| --- | --- |
| اسم المستخدم | Admin |
| كلمة المرور | ChangeMe!Local |

غيّر كلمة المرور من شاشة «تغيير كلمة المرور» قبل رفع النظام على الاستضافة. لا تُعرض كلمة المرور داخل الواجهة.

عملة العرض الافتراضية «درهم» من المتغير `CURRENCY_LABEL` في ملف `.env`.

## التشغيل على ويندوز مع XAMPP

1. شغّل MySQL من لوحة XAMPP. قاعدة البيانات الجاهزة اسمها `rent-manager` والمستخدم `root` بدون كلمة مرور.
2. نسخة PHP داخل XAMPP على هذا الجهاز هي 8.2، والمشروع يحتاج PHP 8.3. النسخة المثبتة للتشغيل:

`C:\Users\webi_\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe`

3. من مجلد المشروع:

```powershell
$php = "C:\Users\webi_\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
$env:Path = "C:\Users\webi_\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe;" + $env:Path
copy .env.example .env
& $php artisan key:generate
composer install
npm install
npm run build
& $php artisan migrate --seed
& $php artisan serve --host=127.0.0.1 --port=43123
```

إذا كان ملف `.env` موجودًا وفيه `APP_KEY` فلا تُعد توليد المفتاح.

الرابط المحلي: http://127.0.0.1:43123

جلسة الدخول تُحفظ في جدول `sessions` داخل MySQL. الكوكي `HttpOnly` و `SameSite=Lax`. محليًا `SESSION_SECURE_COOKIE=false` لأن العنوان بدون شهادة. على الاستضافة اجعله `true`.

بيانات تجريبه ......
## ماذا يفعل النظام

- عقار من نوع عمارة (شقق ومحلات)، أو بناية محلات بمصروفاتها، أو محل مستقل يُنشأ مع وحدة واحدة.
- عقد سنوي وأقساط شهرية في يوم استحقاق من 1 إلى 28.
- القبض نقدًا، أو بشيك (رقم وتاريخ استحقاق). في يوم الاستحقاق: صرف وإيداع في الحساب، أو كاش بدل الشيك وسحبه.
- تأجيل شهر يبقي المبلغ مطلوبًا، ويُطالب به مع الشهر التالي.
- عند القبض يُطلب توقيع على الشاشة ثم يُنزَّل سند قبض برقمه التسلسلي.
- كشف حساب الوحدة: المتأخر، والمتبقي، والموعد القادم.
- مصروفات المالك على العقار فقط. فواتير ماء وكهرباء الوحدة على المستأجر ولا تُسجل كمصروف مالك.
- عقود خدمة سنوية بتاريخ بداية ونهاية، وتنبيه قبل 30 يومًا، وتنبيه «مستحق الدفع لـ» الشخص عند حلول موعد الدفع.
- دخل الشهر والسنة في اللوحة من المقبوض الفعلي: النقد بتاريخ القبض، والشيك بعد صرفه أو استبداله فقط.

## الرفع على Hostinger

الاستضافة المشتركة PHP 8.3 و MySQL. لا تشغّل Redis ولا عامل طوابير ولا S3.

1. من hPanel اختر PHP 8.3 للموقع.
2. أنشئ قاعدة MySQL وانسخ اسمها ومستخدمها وكلمة مرورها.
3. ابنِ الواجهة على جهازك بـ `npm run build` ثم ارفع المشروع. مجلد الموقع العام يجب أن يكون `public`.
4. على السيرفر انسخ `.env.example` إلى `.env` وعدّل:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://نطاقك
APP_KEY=  # من php artisan key:generate على السيرفر أو انسخ مفتاحًا جديدًا

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=اسم_القاعدة
DB_USERNAME=مستخدم_القاعدة
DB_PASSWORD=كلمة_قاعدة_البيانات

SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync
CACHE_STORE=file
```

من داخل التطبيق على استضافة Hostinger يكون مضيف قاعدة البيانات `127.0.0.1` وليس اسم السيرفر الخارجي.

5. إن وُجد SSH:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan storage:link
```

لا تشغّل `--seed` على قاعدة فيها بيانات حقيقية. البذر للتجربة الأولى فقط.

6. إن لم يتوفر Composer على الاستضافة، ارفع مجلد `vendor` بعد `composer install --no-dev` على جهازك، وارفع `public/build` بعد البناء.
7. اجعل `storage` و `bootstrap/cache` قابلين للكتابة.
8. ادخل بحساب المشغّل ثم غيّر كلمة المرور فورًا واحذف بيانات التجربة إذا لن تُستخدم.

التوقيعات تُحفظ خارج المجلد العام وتُعرض عبر مسار محمي بعد الدخول. تنزيل السند يُولَّد عند الطلب ولا يحتاج تخزينًا سحابيًا.

## أمان مختصر

كلمات المرور مُجزّأة، وحماية CSRF مفعّلة، وكوكي الجلسة HttpOnly و SameSite، ومحاولات الدخول محدودة بخمس محاولات في الدقيقة، والمدخلات تُفحص، والاستعلامات عبر Eloquent. لا تضع أسرارًا في ملفات الواجهة.
