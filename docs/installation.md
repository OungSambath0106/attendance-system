# Installation on Laragon

Use PHP 8.2 or newer with PDO MySQL, XML, mbstring, fileinfo, GD and Zip. Confirm the executable in your terminal with `Get-Command php`. The local environment reported PHP 8.2.26, Composer 2.8.9, Node.js 26.13.1, npm 11.20.0 and MySQL 8.4.3. Laravel 12 and Spatie Permission 6 support PHP 8.2. Vite 8 requires Node.js 20.19+ or 22.12+.

## MySQL

Start MySQL in Laragon. Change the executable path if your installation differs.

```powershell
$mysql = 'C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysql.exe'
& $mysql --protocol=TCP -h 127.0.0.1 -u root -p -e "SELECT VERSION(); CREATE DATABASE IF NOT EXISTS attendance_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

For a new local root account with an empty password, omit `-p`. Set database credentials in the existing environment file or create one from the example. Use a dedicated least-privilege MySQL account in production and restrict it to this application’s schema.

## Backend

```powershell
cd backend
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
# Run key:generate only for a new environment without an existing APP_KEY.
php artisan key:generate
php artisan migrate --seed
php artisan attendance:setup-admin
php artisan serve --host=127.0.0.1 --port=8000
```

Skip key generation when `APP_KEY` is already configured. The setup command prompts for the administrator’s email and a temporary password of at least 8 characters. It seeds Company Wi-Fi against the HQ branch using `ATTENDANCE_INITIAL_NETWORK`. Deliver the temporary password through an approved private channel. The administrator can change it later using Change password in the portal.

Create the employee account under Employees and assign a shift under Employee Shifts. The Office Schedule is a starting template. For a changed schedule, create a shift version and end-date the previous assignment before adding the new one.

## Frontend

From the repository root in a separate terminal:

```powershell
cd frontend
npm install
npm run dev
```

Open `http://localhost:5173`. Vite proxies `/api` and `/sanctum` to the Laravel server. The default allowed IP is the supplied CARE public exit address. For development, a super administrator can add the actual server-detected local address as a separate test network and deactivate it after the check.

## Tests

From `backend`, run `php vendor/bin/phpunit` for SQLite in-memory tests. To exercise MySQL with a migrated local database, set `DB_CONNECTION=mysql` and `DB_DATABASE=attendance_system` in the test terminal before running PHPUnit. The integration tests create and roll back their fixtures. Run `npm test` and `npm run build` from `frontend`. The clock action unit test also runs using Node’s built-in runner.

After installing npm dependencies, use `npx playwright install` to install supported browser binaries, then run `npm run test:browser`. These tests exercise mocked HTTP responses while backend integration tests exercise application logic and MySQL. Test browsers are Chromium, Firefox and WebKit.
## Test Outside Attendance on a phone

The existing HTTP launcher works for desktop localhost. Phones accessing a private LAN address need a trusted HTTPS certificate for browser GPS and live camera access. Use a test workstation and test devices on the same private LAN. Apply the incremental migration with `php artisan migrate` in `backend`.

1. Install [mkcert](https://github.com/FiloSottile/mkcert) on the development PC and run `mkcert -install` in the Windows account that runs the launcher.
2. Issue a certificate for the PC’s actual LAN address plus localhost. Keep the files under an ignored development directory such as `.dev-lan`.

   ```powershell
   New-Item -ItemType Directory -Force .dev-lan
   mkcert -cert-file .dev-lan\attendance-cert.pem -key-file .dev-lan\attendance-key.pem 192.168.0.100 127.0.0.1 localhost
   .\start-dev.bat -LanAddress 192.168.0.100 -HttpsCert .dev-lan\attendance-cert.pem -HttpsKey .dev-lan\attendance-key.pem
   ```

3. Use `mkcert -CAROOT` to find the development CA. Transfer only `rootCA.pem` through a trusted local channel to designated test devices. Keep `rootCA-key.pem` and the server key on the development PC. On iOS or iPadOS install the CA profile and enable full trust in **Settings → General → About → Certificate Trust Settings**. On Android, use the system’s user CA certificate installation controls; managed devices or browsers may restrict trust of user CAs. Remove the development CA from test devices after testing.
4. Open `https://192.168.0.100:5173` using the actual certificate address. Confirm the browser trusts the connection before granting camera or location permission. Check local firewall access to the frontend port if the phone cannot connect. Use `stop-dev.bat` as usual. The launcher still starts Laravel, Vite and the scheduler and uses the existing local network handling.

Browser geolocation and camera tests in Playwright use simulated location and controlled image fixtures. Try a real test submission on the target phone to confirm permissions, photo selection and GPS accuracy. For real mobile data testing, use an internet-accessible HTTPS staging site.
