# cPanel deployment

This project can be uploaded as a cPanel-ready folder. Build the React SPA on your Windows/Laragon computer; cPanel only needs PHP and MySQL. The package keeps the Laravel application and its `.env` outside the public web directory. Apache serves the SPA and forwards API, Sanctum and health requests to Laravel from the same HTTPS origin.

## 1. Check hosting before uploading

Ask the hosting provider to confirm:

- PHP 8.2 or newer, Composer 2, MySQL, and PHP extensions required by Laravel 12 and the application. The Outside Attendance photo feature needs GD with JPEG and WebP support and `fileinfo`.
- SSH/Terminal access (recommended) or a way to run Composer. Confirm the CLI PHP version matches the domain's PHP version.
- Apache or LiteSpeed with `.htaccess` rewrite support, and permission to set the domain's document root to a subfolder.
- A domain or subdomain with HTTPS enabled.

Create a MySQL database and user in cPanel and grant the user all privileges on that database. Record the database name, username and password; cPanel often prefixes the first two.

## 2. Build a cPanel package on your computer

From the project root in PowerShell, run:

```powershell
.\scripts\prepare-cpanel.ps1
```

The script installs frontend dependencies from `package-lock.json`, builds the SPA and creates `cpanel-package` with this layout:

```text
cpanel-package/
  app/       Laravel application (private; includes backend/public front controller)
  public/    SPA static build, .htaccess and API forwarding entry point
```

Do not put `app/` under `public_html`. The package deliberately omits `.env`, Composer's `vendor`, and local storage contents. Keep the generated `cpanel-package` directory; upload its contents to the server layout in the next step. Re-run the script after any frontend change.

## 3. Upload and set the document root

In cPanel File Manager, create a private directory beside `public_html`, for example:

```text
/home/CPANEL_USER/attendance-app/app
/home/CPANEL_USER/attendance-app/public
```

Upload the contents of the local `cpanel-package/app` to the server `attendance-app/app`, and the contents of `cpanel-package/public` to `attendance-app/public`. Set the domain or subdomain's document root to `/home/CPANEL_USER/attendance-app/public` (substitute your account path). Keep `app/` outside that document root.

If your cPanel provider will not let the domain use this document root, stop and ask the provider for its supported private-app/public-document-root layout before uploading. Do not move the whole Laravel project into `public_html` as a workaround.

## 4. Install Laravel and configure production

Using cPanel Terminal/SSH:

```bash
cd /home/CPANEL_USER/attendance-app/app
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `app/.env` and set at least:

```dotenv
APP_NAME="CARE Attendance"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://attendance.example.com
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=CPANEL_DATABASE
DB_USERNAME=CPANEL_DATABASE_USER
DB_PASSWORD="your-database-password"
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=attendance.example.com
ATTENDANCE_ALLOWED_ORIGINS=https://attendance.example.com
ATTENDANCE_TRUSTED_PROXIES=
ATTENDANCE_ADMIN_EMAIL=
ATTENDANCE_ADMIN_PASSWORD=
```

Replace the example host and database values. Keep `SESSION_DOMAIN` unset for a single domain. Leave `ATTENDANCE_TRUSTED_PROXIES` empty unless the host documents a trusted proxy setup; never trust arbitrary forwarded IP headers. Leave `ATTENDANCE_ADMIN_PASSWORD` empty unless you are intentionally using the setup-admin command. Do not copy your local `.env` or local `APP_KEY` to production. Keep the generated production key safe and unchanged on future updates.

Make Laravel's `storage/` and `bootstrap/cache/` writable by the PHP account using cPanel's File Manager permissions or your host's guidance. Do not make the entire project world-writable. Confirm `app/storage/app/private` remains private; it stores confidential attendance evidence.

## 5. Initialize the database safely

Before the first migration, confirm the cPanel database name in `.env` and make a backup if it contains any data. For a brand-new empty database, apply the schema:

```bash
php artisan migrate --force
```

This command applies pending migrations; it does not seed demo data. For a brand-new installation only, run `php artisan attendance:setup-admin` and enter the initial administrator email and a unique strong password when prompted. This creates the administrator and initial reference settings. Do not run demo seeders, `migrate:fresh`, or `db:wipe` against production. If the database is already populated, back it up and review pending migrations before applying them; do not run initial setup without first confirming the app's existing administrator and reference data.

Then cache production configuration:

```bash
php artisan config:cache
php artisan route:cache
```

If you change `.env` later, rebuild the config cache. To clear caches during troubleshooting, use `php artisan optimize:clear`, then re-cache after correcting the settings.

## 6. Scheduler and initial checks

In cPanel **Cron Jobs**, add a job to run Laravel's scheduler once every minute. Use the full path to the PHP binary provided by your host, for example:

```cron
* * * * * /usr/local/bin/php /home/CPANEL_USER/attendance-app/app/artisan schedule:run >> /home/CPANEL_USER/attendance-app/scheduler.log 2>&1
```

Ask the provider for the correct PHP path if that path is unavailable. The scheduler handles automatic clock-out and recovery. Restrict access to its log because it may contain operational details.

Open the HTTPS site and verify login, logout, permissions, API calls, office clock-in from the company's authorized public network, clock-in denial from another network, clock-out over mobile data, reports/Excel export, and Outside Attendance photo upload and private viewing. In Allowed Networks, verify the server sees the company's real public egress IP. Clock-in matching is branch-scoped; clock-out works from any network. Attendance timestamps are stored in UTC. Keep original attendance logs immutable.

## Updating a later release

Back up the database and private `app/storage/app/private` files. Prepare a new package locally and upload its files over the matching app/public directories without replacing `.env` or private storage. Run `composer install --no-dev --optimize-autoloader`; review migrations and apply pending ones with `php artisan migrate --force`; then refresh config and route caches. Keep the previous release files available for rollback, and check schema compatibility before rolling back code.

## Troubleshooting

- **500 response:** Check cPanel PHP error logs and `app/storage/logs/laravel.log`; verify PHP version/extensions, Composer dependencies, environment values and writable Laravel paths. Keep `APP_DEBUG=false`.
- **API requests return HTML/404:** Confirm the domain document root points to the package `public/` directory and its `.htaccess` and `index.php` uploaded. Confirm `mod_rewrite` support with the host.
- **Login/CSRF loop:** Use HTTPS, check `APP_URL`, `SANCTUM_STATEFUL_DOMAINS` and `ATTENDANCE_ALLOWED_ORIGINS` exactly match the domain (no path or trailing slash), then rebuild config cache and clear the browser cookies for that host.
- **Clock-in IP mismatch:** Check the resolved address shown in Allowed Networks. Configure only provider-documented proxy addresses as trusted; verify the public office egress and the employee's branch network entry.
- **Private photos unavailable:** Check GD JPEG/WebP support, upload limits, writable `storage/app/private`, and Laravel logs. Do not expose the private storage directory through a public symlink.

For upload limits, cPanel's MultiPHP INI Editor can set `upload_max_filesize` to at least `2M`, `post_max_size` to at least `4M`, and `memory_limit` to a practical value such as `128M`, subject to host limits. The application enforces its own 500 KB photo limit.
