# Hostinger Shared / Business Hosting Deployment Guide (WMSU REO Portal)

This guide covers deploying the modernized Laravel 12 **WMSU REO Portal** on Hostinger Shared, Premium, or Business hosting (hPanel, PHP 8.2–8.4, MySQL 8 / MariaDB, Cron Jobs, and optional Cloudflare R2 private storage).

---

## 1. Prerequisites & PHP Configuration (hPanel)
1. **PHP Version**: Set PHP to **8.2, 8.3, or 8.4** under *hPanel → Advanced → PHP Configuration*.
2. **Required PHP Extensions**: Enable `pdo_mysql`, `mysqli`, `mbstring`, `fileinfo`, `openssl`, `gd`, `zip`, `xml`, `curl`, `bcmath`, `intl`, `tokenizer`, `ctype`.
3. **Recommended PHP INI Limits** (*hPanel → PHP Configuration → PHP Options*):
   - `upload_max_filesize = 32M` (chunks are 2 MB in local mode; 32M covers single-file CMS uploads and safety margin)
   - `post_max_size = 36M`
   - `max_execution_time = 120`
   - `memory_limit = 256M`
   - `expose_php = Off`
4. **Pre-Built Frontend Assets**: Hostinger shared plans do not run Vite/Node in production. Build assets locally or in CI (`npm ci && npm run build`) and deploy the compiled `public/build/` directory.

---

## 2. Recommended Directory Layout
### Option A — Separate App Root (Recommended)
1. Upload the Laravel project outside webroot, e.g. `/home/<u-account>/domains/<domain>/reo_app/`.
2. Copy the contents of `reo_app/public/` into `/home/<u-account>/domains/<domain>/public_html/`.
3. Update `public_html/index.php` paths (`__DIR__.'/../reo_app/storage/...'`, `__DIR__.'/../reo_app/vendor/autoload.php'`, `__DIR__.'/../reo_app/bootstrap/app.php'`).
4. Ensure `public_html/.htaccess` is the hardened `public/.htaccess` from this repository.

### Option B — Full Repo Inside `public_html/` (Git Auto-Deploy)
1. Deploy the repository into `public_html/`.
2. Copy `.htaccess.hostinger.example` to `public_html/.htaccess`.
3. Verify that requesting `https://<domain>/.env` and `https://<domain>/storage/logs/laravel.log` returns `403 Forbidden`.

---

## 3. Environment Configuration (`.env`)
Copy `.env.example` to `.env` and set production values:
```dotenv
APP_NAME="WMSU REO Portal"
APP_ENV=production
APP_KEY=base64:<generated-via-php-artisan-key:generate>
APP_DEBUG=false
APP_TIMEZONE=Asia/Manila
APP_URL=https://reo.wmsu.edu.ph

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<hpanel_db_name>
DB_USERNAME=<hpanel_db_user>
DB_PASSWORD=<strong_password>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database

# Use "r2" for Cloudflare R2 (recommended) or "private" for Hostinger local private disk
FILESYSTEM_DISK=private
FILESYSTEM_PROTOCOL_DISK=r2

# Hostinger / Institutional SMTP (Laravel 12 uses MAIL_SCHEME)
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@reo.wmsu.edu.ph
MAIL_PASSWORD=<smtp_password>
MAIL_FROM_ADDRESS="no-reply@reo.wmsu.edu.ph"
MAIL_FROM_NAME="WMSU REO Portal"
```

> **Note on Mail (Laravel 12)**: Laravel 12 uses `MAIL_SCHEME=smtps` (port `465`) or `MAIL_SCHEME=smtp` (port `587` STARTTLS) instead of legacy `MAIL_ENCRYPTION`.

---

## 4. Cloudflare R2 Private Bucket Setup (Recommended)
1. In Cloudflare Dashboard → **R2 Object Storage**, create a **private** bucket (e.g. `wmsu-reo-protocols`). Do **not** enable public access or `r2.dev`.
2. Create an R2 API Token with **Object Read & Write** permission scoped strictly to `wmsu-reo-protocols`.
3. Set `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com`, `R2_DEFAULT_REGION=auto`, and `FILESYSTEM_PROTOCOL_DISK=r2` in `.env`.
4. Add this **CORS Policy** on the R2 bucket so browsers can upload directly via presigned PUT URLs:
```json
[
  {
    "AllowedOrigins": [
      "https://reo.wmsu.edu.ph"
    ],
    "AllowedMethods": ["GET", "PUT", "HEAD"],
    "AllowedHeaders": ["Content-Type", "Content-MD5", "x-amz-*"],
    "ExposeHeaders": ["ETag"],
    "MaxAgeSeconds": 3600
  }
]
```
5. **Fallback Mode**: If R2 is not configured, set `FILESYSTEM_PROTOCOL_DISK=private`. All files are stored privately under `storage/app/private/protocols/` (outside `public/`) and streamed strictly through Laravel policy-checked routes.

---

## 5. Database Migration, Seeding & Caching (SSH)
Connect via SSH (*hPanel → Advanced → SSH Access*) and run:
```bash
composer install --no-dev --optimize-autoloader --no-interaction
php artisan key:generate --force
php artisan storage:link
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
**Immediately** log in with the seeded Super Admin / Chair / Secretariat accounts and change all default passwords!

Ensure writable permissions on runtime folders ONLY (`resources/fonts/tcpdf/` and `resources/templates/` are read-only in production):
```bash
chmod -R 775 storage bootstrap/cache
```

---

## 6. Hostinger Cron Jobs (Scheduler + Queue Worker)
Hostinger shared plans do not provide Supervisor. Configure two **Custom Cron Jobs** under *hPanel → Advanced → Cron Jobs* (replace `/path/to/reo_app` and verify your PHP binary path with `which php`):

1. **Laravel Scheduler** (every minute — handles expired staged upload cleanup & maintenance):
   ```cron
   * * * * * /usr/bin/php /home/<u-account>/domains/<domain>/reo_app/artisan schedule:run >> /dev/null 2>&1
   ```
2. **Queued Email & Notification Worker** (every minute — drains queued `SendWorkflowNotificationEmail` jobs cleanly within shared hosting execution limits):
   ```cron
   * * * * * /usr/bin/php /home/<u-account>/domains/<domain>/reo_app/artisan queue:work database --stop-when-empty --max-time=50 --tries=3 --backoff=30 >> /dev/null 2>&1
   ```

---

## 7. Post-Deployment Verification Checklist
- [ ] `GET https://<domain>/health` returns `200 {"ok":true,...}`.
- [ ] `https://<domain>/.env` returns `403` or `404`.
- [ ] `https://<domain>/uploads/` is nonexistent / returns `403`/`404`.
- [ ] Unauthenticated request to `/documents/{id}` redirects to `/login` or returns `401`/`403`.
- [ ] Test a protocol submission with chunked/R2 upload, Secretariat intake triage, Chair classification, Recommendation Letter generation, and Clearance Certificate PDF generation (verify zero writes inside `public/`).
- [ ] Verify cron queue delivers OTP and workflow status emails using `APP_URL` links.
