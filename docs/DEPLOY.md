# نشر JSR على Hostinger (استضافة مشتركة، بلا SSH أو Composer أو Cron)

> هذه الخطوات للمرحلة الخامسة. لا تُنفَّذ قبل اكتمال المراحل ومراجعتها.

## التخطيط على الخادم

```
domains/a-eso.com/
├── public_html/          ← موقع a-eso.com الأساسي (لا يُمس)
│   └── jsr/              ← جذر النطاق الفرعي jsr.a-eso.com = محتوى مجلد public/ فقط
│       ├── index.php
│       ├── .htaccess
│       ├── robots.txt
│       └── assets/
└── jsr_app/              ← بقية المستودع، خارج public_html فلا يصل إليه أحد من الويب
    ├── .jsr-root         ← علامة يبحث عنها index.php ليجد التطبيق
    ├── app/ bin/ database/ lang/ templates/
    ├── config/config.php ← الإعدادات الحقيقية (لا تُرفع إلى GitHub)
    └── storage/          ← السجلات والملفات المرفوعة (قابلة للكتابة)
```

`public/index.php` يجد التطبيق تلقائيًا في `../../jsr_app` (على Hostinger) أو في `../` (داخل المستودع). إن وضع hPanel النطاق الفرعي في مكان آخر، أضف إلى `public_html/jsr/.htaccess` السطر:
`SetEnv JSR_APP_ROOT /home/<المستخدم>/domains/a-eso.com/jsr_app`

## الخطوات

1. **PHP:** من hPanel > Advanced > PHP Configuration اختر PHP 8.1 أو أحدث (يفضل 8.3) للنطاق، وتأكد من تفعيل `pdo_mysql` و`mbstring` و`intl`.
2. **قاعدة البيانات:** hPanel > Databases > أنشئ قاعدة ومستخدمًا بكلمة مرور قوية. سجّل الاسم والمستخدم وكلمة المرور.
3. **رفع الملفات:** عبر File Manager أو FTP:
   - محتوى `public/` إلى `domains/a-eso.com/public_html/jsr/`
   - بقية المستودع (عدا `public/` و`prototype/` و`.git/`) إلى `domains/a-eso.com/jsr_app/`
4. **الإعدادات:** انسخ `jsr_app/config/config.example.php` إلى `jsr_app/config/config.php` واملأ:
   - `db`: المضيف `localhost` والاسم والمستخدم وكلمة المرور.
   - `base_url`: `https://jsr.a-eso.com`
   - `install_token`: قيمة عشوائية طويلة مؤقتة (32 حرفًا على الأقل).
   - `open_all_sections`: اتركه `false` في الإنتاج، فلا يُفتح التقديم في صنف إلا بعد تعيين محرر له. `true` للمعاينة فقط.
5. **التثبيت:** افتح `https://jsr.a-eso.com/install`، أدخل الرمز وبيانات المدير الأول، واضغط «تثبيت».
6. **إغلاق المثبّت:** أعد `install_token` إلى `''`. الصفحة تصبح 404.
7. **SSL:** تأكد أن الشهادة مفعلة للنطاق الفرعي (hPanel > Security > SSL). `.htaccess` يحوّل HTTP إلى HTTPS.
8. **فحص:** `https://jsr.a-eso.com/` يحوّل إلى `/ar/`، وزر English يفتح `/en/`.

## التحديثات اللاحقة

- ارفع الملفات المتغيرة فقط إلى المكانين نفسيهما.
- إن أضاف التحديث ملف ترحيل جديدًا في `database/migrations/`، ضع `install_token` مؤقتًا وافتح `/install` واضغط «تطبيق الترحيلات»، ثم أفرغ الرمز.
- لا تعدّل ملف ترحيل طُبّق سابقًا؛ أضف ملفًا جديدًا برقم أعلى.

## صلاحيات المجلدات

`jsr_app/storage/logs` و`jsr_app/storage/uploads` يجب أن يكتب فيهما PHP (عادة 755 تكفي على Hostinger لأن PHP يعمل باسم صاحب الحساب).
