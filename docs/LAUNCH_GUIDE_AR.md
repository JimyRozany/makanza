# دليل إطلاق مكانزا على السيرفر (خطوة بخطوة)

الدليل ده بيشرح خطوات `RUNBOOK.md` §1 بالترتيب على سيرفر واحد (VPS). التفاصيل الفنية الكاملة في `RUNBOOK.md` و`DEPLOYMENT.md`؛ لو حاجة هنا اختلفت عنهم، الاتنين دول هما المرجع.

- **الدومين في الأمثلة:** `makanza.com` للموقع و`api.makanza.com` للـ API. لو الدومين بتاعك مختلف، غيّره في كل مكان.
- **المسارات في الأمثلة:** `/var/www/makanza/backend` للـ Laravel و`/var/www/makanza/website` للموقع (Next.js).
- **أي حاجة بين `<...>`** قيمة لازم تحطها إنت (كلمة سر، إيميل، رقم IP). ماتكتبش كلمات السر في ملفات بتترفع على git.

---

## 0. قبل ما تبدأ: محتاج إيه

- سيرفر VPS بنظام **Ubuntu 24.04 LTS**، فيه ٢ جيجا رام على الأقل (٤ أحسن) و٤٠ جيجا مساحة.
- دخول على السيرفر بـ SSH بمستخدم عنده `sudo`.
- الدومين، وتقدر تعدّل الـ DNS بتاعه.
- حساب إيميل للإرسال (SMTP) من مزوّد إيميل، عشان رسايل تأكيد الحساب ونسيان كلمة السر توصل.
- مكان تخزين برّه السيرفر للنسخ الاحتياطية (مثلاً bucket تخزين أو سيرفر تاني).

## 1. الـ DNS

في لوحة الدومين اعمل سجلات `A` بتشاور على IP السيرفر:

| الاسم | النوع | القيمة |
|---|---|---|
| `makanza.com` (`@`) | A | `<IP السيرفر>` |
| `www` | A | `<IP السيرفر>` |
| `api` | A | `<IP السيرفر>` |

استنى لحد ما الأمر `ping api.makanza.com` يرجّع IP السيرفر قبل خطوة الـ HTTPS (رقم ٩).

## 2. تثبيت البرامج

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server supervisor unzip git \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-gd \
  php8.3-curl php8.3-zip php8.3-intl \
  certbot python3-certbot-nginx
```

- **Composer:** ثبّته من الموقع الرسمي باتباع الخطوات في <https://getcomposer.org/download/>، وبعدها انقله: `sudo mv composer.phar /usr/local/bin/composer`.
- **Node.js 22 LTS:** الموقع محتاج Node 20.9 أو أحدث. ثبّت نسخة 22 **على مستوى النظام** باتباع خطوات NodeSource (الرابط في <https://nodejs.org/en/download>)، مش بـ `nvm`، لأن خدمة الموقع بتشتغل بمستخدم `www-data` ولازم تلاقي `node` و`npm` في `/usr/bin`. اتأكد بـ `node -v`.
- اتأكد إن PHP فيه GD بدعم JPEG وWebP (لازم لرفع الصور):

```bash
php -m | grep -E "^(gd|exif)$"
```

### الجدار الناري

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

## 3. قاعدة البيانات (MySQL 8)

```bash
sudo mysql
```

جوّه MySQL (غيّر كلمة السر لكلمة قوية واحفظها في مدير كلمات سر):

```sql
CREATE DATABASE makanza CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'makanza'@'localhost' IDENTIFIED BY '<كلمة سر قوية لقاعدة البيانات>';
GRANT ALL PRIVILEGES ON makanza.* TO 'makanza'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 4. نقل الكود للسيرفر

```bash
sudo mkdir -p /var/www/makanza
sudo chown $USER:$USER /var/www/makanza
```

- انسخ فولدر `files/backend` لـ `/var/www/makanza/backend`.
- انسخ مشروع الموقع (`jebril frontend/makanza`) لـ `/var/www/makanza/website`.

تقدر تعمل `git clone` من الريبو بتاعك، أو ترفع الملفات. **ماترفعش** `vendor/` ولا `node_modules/` ولا `.next/` ولا ملف `.env` بتاع جهازك.

## 5. إعداد الـ Laravel (`.env`)

```bash
cd /var/www/makanza/backend
cp .env.example .env
nano .env
```

غيّر القيم دي (والباقي سيبه زي ما هو):

```
APP_NAME=MAKANZA
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.makanza.com
FRONTEND_URL=https://makanza.com

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=info

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=makanza
DB_USERNAME=makanza
DB_PASSWORD=<كلمة سر قاعدة البيانات من خطوة ٣>

SESSION_DRIVER=database
SESSION_DOMAIN=.makanza.com
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=makanza.com,www.makanza.com
CORS_ALLOWED_ORIGINS=https://makanza.com,https://www.makanza.com

PRIVATE_DISK=private
MEDIA_DISK=public
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=<سيرفر SMTP>
MAIL_PORT=587
MAIL_USERNAME=<يوزر SMTP>
MAIL_PASSWORD=<كلمة سر SMTP>
MAIL_FROM_ADDRESS=<no-reply@makanza.com>
MAIL_FROM_NAME=MAKANZA
```

مهم:
- `APP_ENV` لازم يكون `production`. بكده البيانات التجريبية (المستخدمين والإعلانات الوهمية) **مش** هتتزرع.
- `SESSION_DOMAIN` بيبدأ بنقطة (`.makanza.com`) عشان تسجيل الدخول يشتغل بين `makanza.com` و`api.makanza.com`.

## 6. تجهيز الـ Laravel

```bash
cd /var/www/makanza/backend
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
```

- `db:seed --force` بيزرع بيانات التشغيل بس: الأدوار والصلاحيات، العملات، أنواع العقارات الأربعة، المميزات، الباقات الست (المجانية هي الافتراضية)، قوالب الإشعارات، وصفحات المحتوى. آمن لو اتشغّل تاني.
- **احفظ قيمة `APP_KEY`** (من ملف `.env`) في مكان آمن مع النسخ الاحتياطية. لو ضاعت، الجلسات والبيانات المشفّرة (زي توكنات الأجهزة) هتبوظ.

### صلاحيات الكتابة

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

### أول حساب أدمن (مالك المنصة)

```bash
php artisan app:create-admin
```

الأمر هيسألك عن الاسم والإيميل وكلمة السر (كلمة السر مش بتظهر وإنت بتكتبها، ولازم ٨ حروف على الأقل). **ماتكتبش كلمة السر في الأمر نفسه** (`--password=`) عشان ماتتحفظش في تاريخ الأوامر.

### تسريع التشغيل

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

لو غيّرت `.env` بعد كده لازم تعيد `php artisan config:cache`.

### إعدادات PHP لرفع الصور

افتح `/etc/php/8.3/fpm/php.ini` وعدّل القيم دي:

```
upload_max_filesize = 6M
post_max_size = 110M
max_file_uploads = 20
memory_limit = 256M
```

```bash
sudo systemctl restart php8.3-fpm
```

## 7. بناء الموقع (Next.js)

```bash
cd /var/www/makanza/website
echo "NEXT_PUBLIC_API_URL=https://api.makanza.com" > .env.production.local
npm ci
npm run build
```

- `NEXT_PUBLIC_API_URL` هو عنوان الـ API **من غير** `/api/v1`، ولازم يتحط **قبل** `npm run build` لأنه بيتقري وقت البناء. لو غيّرته، ابني تاني.
- **ماتحطش أبداً** `NEXT_PUBLIC_SHOW_TEST_ACCOUNTS` على السيرفر. ده بيظهر حسابات التجربة في صفحة الدخول.

## 8. تشغيل الخدمات في الخلفية

### الموقع وطابور المهام (Supervisor)

اعمل ملف `/etc/supervisor/conf.d/makanza.conf`:

```
[program:makanza-queue]
command=php /var/www/makanza/backend/artisan queue:work database --sleep=3 --tries=3 --timeout=600 --max-time=3600
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=660
redirect_stderr=true
stdout_logfile=/var/www/makanza/backend/storage/logs/queue.log

[program:makanza-web]
command=npm run start -- -p 3000 -H 127.0.0.1
directory=/var/www/makanza/website
user=www-data
environment=NODE_ENV="production"
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/log/makanza-web.log
```

```bash
sudo chown -R www-data:www-data /var/www/makanza/website/.next
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

الاتنين لازم يظهروا `RUNNING`.

### المهام المجدولة (Cron)

```bash
sudo crontab -u www-data -e
```

ضيف السطر ده:

```
* * * * * cd /var/www/makanza/backend && php artisan schedule:run >> /dev/null 2>&1
```

اتأكد إن المهام كلها ظاهرة (١٤ مهمة، زي الجدول في `RUNBOOK.md` §2):

```bash
cd /var/www/makanza/backend && php artisan schedule:list
```

## 9. Nginx وHTTPS

اعمل ملف `/etc/nginx/sites-available/makanza`:

```nginx
# API (Laravel)
server {
    listen 80;
    server_name api.makanza.com;
    root /var/www/makanza/backend/public;
    index index.php;
    client_max_body_size 110m;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_read_timeout 120;
    }
    location ~ /\.(?!well-known) { deny all; }
}

# الموقع (Next.js)
server {
    listen 80;
    server_name makanza.com www.makanza.com;
    client_max_body_size 110m;

    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/makanza /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d makanza.com -d www.makanza.com -d api.makanza.com
```

certbot هيطلب إيميلك ويسألك تحوّل HTTP لـ HTTPS: اختار التحويل (redirect).

بعد ما HTTPS يشتغل، ضيف السطر ده جوّه server بتاع الـ API (الجزء اللي فيه `listen 443`) واعمل `sudo nginx -t && sudo systemctl reload nginx`:

```nginx
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
```

## 10. اختبار سريع

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://api.makanza.com/api/v1/health
```

لازم يطلع `200`. بعدها من المتصفح:
1. افتح `https://makanza.com`: الصفحة الرئيسية تفتح من غير أي شريط "نموذج تجريبي".
2. ادخل بحساب الأدمن من خطوة ٦: لوحة التحكم تفتح باسمك.
3. اعمل حساب معلن تجريبي بإيميل حقيقي عندك: رسالة التأكيد لازم توصل. (امسحه أو اقفله بعد التجربة.)

## 11. إعدادات لوحة التحكم (قبل ما تفتح للناس)

ادخل لوحة التحكم بحساب الأدمن واعمل الآتي:

- [ ] **المناطق والجامعات:** من «المناطق والجامعات» ضيف المدن (مثلاً بني سويف) وجوّاها المناطق والأحياء، وبعدها الجامعات وكلياتها في تاب «الجامعات والكليات». **من غير منطقة واحدة على الأقل، المعلن مايقدرش يضيف عقار.** إحداثيات الخريطة اختيارية؛ خدها من خرائط جوجل (كليك يمين على المكان).
- [ ] **طرق دفع الاشتراك:** من الإعدادات ← الاشتراكات ضيف طرق الدفع اللي المعلن هيدفع بيها (مثلاً فودافون كاش أو حساب بنكي): الاسم بالعربي والإنجليزي ورقم الحساب. **إنت اللي بتكتب أرقام الحسابات بنفسك.** من غيرها المعلن مايقدرش يبعت طلب اشتراك. راجع كمان مدة السماح وأيام التذكير.
- [ ] **الباقات:** من المالية ← الباقات راجع الأسعار والحدود، والمجانية هي الافتراضية. ادّي صلاحية «مراجعة الاشتراكات» للي هيراجعوا الإيصالات بس.
- [ ] **بيانات الدعم:** من الإعدادات ← المنصة حط تليفون الدعم وإيميل الدعم. بيظهروا في الفوتر وفي صفحة «تواصل معانا» (الصفحة بتتحدّث خلال دقيقة).
- [ ] **صفحات المحتوى:** اكتب وانشر سياسة الخصوصية، والشروط والأحكام، وعن مكانزا، وتواصل معانا. **الخصوصية والشروط لازم محامي يراجعهم.**
- [ ] **فئات الصيانة:** من الإعدادات ← الملفات والبيانات اضبط `maintenance.categories`.
- [ ] **مدد الاحتفاظ بالبيانات:** راجعها في نفس الصفحة (القيم الافتراضية مظبوطة: ٣٦٥ يوم لإخفاء بيانات الحسابات المحذوفة، ١٨٠ لسجل الدخول، ٣٦٥ للنشاط، ٧ للتصديرات، ٣٦٥ لإحصائيات المشاهدات).
- [ ] **الإحالات:** سيبها مقفولة لحد ما تقرر المكافأة.
- [ ] **فريق العمل:** من «الأدمنز والصلاحيات» ضيف حسابات فريقك بأقل صلاحيات محتاجينها.

## 12. النسخ الاحتياطي

اعمل ملف `/usr/local/bin/makanza-backup.sh`:

```bash
#!/bin/bash
set -e
D=/var/backups/makanza
mkdir -p "$D"
DAY=$(date +%F)
mysqldump --single-transaction --routines --triggers makanza | gzip > "$D/db-$DAY.sql.gz"
tar -czf "$D/private-$DAY.tgz" -C /var/www/makanza/backend/storage/app private-documents
tar -czf "$D/public-$DAY.tgz" -C /var/www/makanza/backend/storage/app public
find "$D" -type f -mtime +14 -delete
```

```bash
sudo chmod 700 /usr/local/bin/makanza-backup.sh
sudo crontab -e
```

ضيف (نسخة كل يوم الساعة ٣:٣٠ الفجر):

```
30 3 * * * /usr/local/bin/makanza-backup.sh
```

- النسخ فيها بيانات شخصية ومستندات توثيق: **انقلها برّه السيرفر يومياً، وشفّرها.**
- **قبل الافتتاح** اعمل تجربة استرجاع واحدة (`RUNBOOK.md` §3 «Restore drill») واكتب التاريخ والنتيجة في الجدول اللي هناك.

## 13. المراقبة

- **مراقبة التشغيل:** اعمل فحص كل دقيقة على `https://api.makanza.com/api/v1/health` من أي خدمة مراقبة، وخليه ينبّهك لو الرد مش `200`.
- **الأخطاء:** السجلات في `/var/www/makanza/backend/storage/logs/` (ملف لكل يوم). دوّر فيها على `ERROR`.
- **المهام الفاشلة:** `php artisan queue:failed` لازم تبقى فاضية.
- **التحديثات الأمنية:** مرة في الشهر شغّل `composer audit` (في فولدر الـ backend) و`npm audit --omit=dev` (في فولدر الموقع)، وحدّث السيرفر بـ `sudo apt upgrade`.

## 14. لما تنزّل تحديث بعد كده

```bash
# 1) نسخة احتياطية الأول
sudo /usr/local/bin/makanza-backup.sh

# 2) الـ Laravel
cd /var/www/makanza/backend
git pull            # أو ارفع الملفات الجديدة
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
sudo systemctl reload php8.3-fpm

# 3) الموقع
cd /var/www/makanza/website
git pull
npm ci && npm run build
sudo chown -R www-data:www-data .next
sudo supervisorctl restart makanza-web
```

بعدها اعمل الاختبار السريع (خطوة ١٠). لو حاجة باظت، ارجع للنسخة اللي قبلها من الكود؛ ماترجعش النسخة الاحتياطية لقاعدة البيانات إلا لو البيانات نفسها باظت.

## 15. مشاكل شائعة

| المشكلة | الحل |
|---|---|
| تسجيل الدخول بيرجّع خطأ 419 | اتأكد إن `SESSION_DOMAIN=.makanza.com` وإن `SANCTUM_STATEFUL_DOMAINS` فيه دومين الموقع بالظبط، وبعدها `php artisan config:cache`. |
| خطأ CORS في المتصفح | `CORS_ALLOWED_ORIGINS` لازم يكون فيه `https://makanza.com` بالظبط (بـ https ومن غير `/` في الآخر). |
| الصور مش ظاهرة | شغّل `php artisan storage:link`، واتأكد إن `APP_URL` هو `https://api.makanza.com`. |
| رفع الصور بيفشل | راجع إعدادات PHP في خطوة ٦ و`client_max_body_size` في Nginx، واتأكد إن GD متثبّت. |
| الموقع بيطلع 502 | `sudo supervisorctl status`؛ لو `makanza-web` واقف، شوف `/var/log/makanza-web.log`. |
| الإيميلات مش بتوصل | راجع إعدادات `MAIL_*`، وبعدها `php artisan config:cache` و`php artisan queue:restart`. |
| المهام المجدولة مش شغالة | `php artisan schedule:list`، وراجع سطر الـ cron بتاع `www-data`. |
