# CARE Employee Attendance

Cambodia Angkor Real Estate employee attendance for a single company with multiple branches. The Laravel JSON API owns schedules, permissions and attendance timestamps. The React JSX portal serves employees and administrators.

The current build version is in [VERSION](VERSION). See the [changelog](CHANGELOG.md), [V1 recovery](docs/versions/V1.md), and [V2 employee portal and QA guide](docs/versions/V2.md). Stop the services and preserve working changes before switching between `version/v1` and `version/v2`.

**Office clock-in requires an active authorized network for the employee’s branch. Clock-out accepts any internet connection.** The installation starts with the supplied public IP `45.119.135.61` after administrator setup. Verify that address before deployment.

| Directory | Purpose |
| --- | --- |
| `backend/` | Laravel 12, Sanctum, Spatie Permission, Eloquent and MySQL |
| `frontend/` | React 19, Vite 8, Tailwind 4, React Router and i18next |
| `docs/` | [Installation](docs/installation.md), [deployment](docs/deployment.md), [database](docs/database.md), [API](docs/api.md) and [implementation plan](docs/implementation.md) |
| `AGENTS.md` | Workspace conventions |

Routes use permission middleware and validated input. Services handle the network, schedule, attendance and reporting rules. Eloquent manages persistence. The SPA calls same-origin API endpoints using Sanctum session cookies and CSRF.

HR reviews employee requests and manages personnel and schedules. Super administrators manage network policy, access control, company settings and audit records. Employee routes derive identity from the session.

## Run on the Laragon LAN

Start MySQL in Laragon. This checkout uses the existing attendance_system database.
For a fresh checkout only, copy backend/.env.example to backend/.env and run
php artisan key:generate. For initial administrator setup, run
php artisan attendance:setup-admin from backend. Use a temporary password of at
least eight characters. Existing administrator passwords are preserved.

Install from the lock files and apply pending migrations once:

```powershell
cd backend
composer install
php artisan migrate
cd ../frontend
npm ci
cd ..
```

Close any manually started Vite or Laravel processes using ports 5173 and 8000
from their terminals. Double-click `start-dev.bat` to start the project and
`stop-dev.bat` to stop it. From PowerShell, use:

```powershell
.\start-dev.bat
.\stop-dev.bat
```

The launcher checks MySQL and the attendance migration, runs automatic clock-out
recovery, then opens separate Backend, Frontend, and Scheduler terminals.
It serves Laravel on port 8000 and Vite on port 5173. The stop script uses
project-owned process IDs and leaves MySQL and other Laragon services running.
If the machine has multiple active LAN routes, pass -LanAddress followed by
the desired adapter's IPv4 address.

Use http://localhost:5173 on this PC or the LAN URL printed by the launcher
on other devices. The launcher detects the current address and subnet at each
startup. Browser API and CSRF requests
go through Vite on port 5173. Only the Vite-to-Laravel loopback hop is trusted
to supply the client IP. The launcher permits host-only cookies on the local
HTTP origins. Use HTTPS and secure cookies for production or routine staff use.

For manual Laravel and Vite startup, keep ATTENDANCE_DEV_LAN_CIDR set to the
current subnet in backend/.env and use a random ATTENDANCE_LOCAL_PROXY_KEY
of at least 32 characters in the same file. Vite reads that key on the server
side. Restart both processes after changing it. Leave the key and the development
CIDR empty in production. A local network-status troubleshooting session can use
ATTENDANCE_NETWORK_DIAGNOSTICS=true to log the resolved IP, proxy peer,
forwarded IP and branch match in Laravel's log. Set it back to false afterward.

The launcher preserves configured branch networks. An existing development-only
entry works only if it matches the detected subnet. Employees must belong to
the branch that owns the authorized network. The public `45.119.135.61` entry
remains the production company network.

### Windows Firewall and MySQL

The detected adapter used the Public firewall profile. If other LAN devices
cannot connect, run the following in an elevated PowerShell terminal. These
rules are scoped to the host's LAN IP and the detected subnet. Port 5173 is
enough for browser users. The 8000 rule is optional for direct API diagnostics.

```powershell
New-NetFirewallRule -DisplayName 'CARE Attendance LAN 5173' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 5173 -LocalAddress 192.168.0.110 -RemoteAddress 192.168.0.0/24 -Profile Any
New-NetFirewallRule -DisplayName 'CARE Attendance LAN 8000' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8000 -LocalAddress 192.168.0.110 -RemoteAddress 192.168.0.0/24 -Profile Any
New-NetFirewallRule -DisplayName 'CARE Attendance block MySQL remote' -Direction Inbound -Action Block -Protocol TCP -LocalPort 3306,33060 -RemoteAddress 192.168.0.0/24 -Profile Any
```

MySQL was already listening on all interfaces on ports 3306 and 33060.
Use Laragon to open the active MySQL my.ini and set these values under
[mysqld], then restart only MySQL in Laragon:

```ini
bind-address=127.0.0.1
mysqlx-bind-address=127.0.0.1
```

Keep backend DB_HOST=127.0.0.1. From a second device, test port 5173 and
confirm ports 3306 and 33060 are unreachable. Apply firewall changes through
the network administrator if Windows policy blocks local rules.

## Standard Office Schedule

Admin and HR manage working days, working hours, breaks and tolerance in
**Settings → Standard Office Schedule**. Every employee sees the same weekly
schedule on the read-only **Schedule** page. Attendance records retain their
recorded schedule and actual punch times when the standard schedule changes.

## Automatic clock-out and review

- The cutoff for a daytime attendance record is midnight in Asia/Phnom_Penh immediately after its original attendance date. If the recorded shift crosses midnight, the cutoff is its scheduled end. For unscheduled attendance, use midnight and leave provisional hours unavailable.
- An open punch becomes a missing clock-out once its scheduled end passes. Automatic closure keeps it missing. Dashboards and reports count it on the original attendance date. Historical missed counts include previously corrected cases.
- The system writes one immutable clock-out event with no IP or network data. The event records the intended cutoff in UTC and its creation timestamp records actual processing time. The same transaction closes the record and creates one database notification per authorized active Super Admin or HR Admin.
- The notification shows the original missed attendance date. **View Details** opens the exact record. Reading the notification leaves the missing status intact.
- Provisional hours use the recorded shift end or cutoff, whichever is earlier, with applicable unpaid breaks deducted. Early departure stays unverified, and automatic closure adds no overtime. Confirmed totals exclude provisional hours.

The attendance columns are `is_auto_clock_out`, `is_missing_clock_out`, `auto_clock_out_at`, `clock_out_method`, and `auto_clock_out_reason`. Automatic closures remain Missing Clock-Out. Historically corrected records keep their original audit events, effective times, and `corrected` method. The former corrections table and its foreign keys remain as an archive with no application access. The event IP is nullable.

**Clear** hides an individual notification from the navigation dropdown. The notification remains in **View All Notifications**.

From `backend`, `php artisan schedule:list` shows the midnight and recovery schedules. Use `php artisan schedule:work` if you run the scheduler separately. The scheduler checks overdue records every minute and the launcher checks them at startup. While the computer is off, the system cannot run at midnight. On restart it keeps the intended cutoff and records the actual processing and notification times separately.

`php artisan attendance:auto-clock-out` manually processes eligible records. **Running this command against the live database closes eligible actual attendance records and sends administrator notifications.** Use an isolated database for verification.

On production Linux, run Laravel's scheduler every minute under the application service account:

```cron
* * * * * cd /var/www/attendance-system/backend && php artisan schedule:run >> /var/log/care-scheduler.log 2>&1
```

On production Windows, use Task Scheduler to run `php.exe artisan schedule:run` every minute, with `backend` set as the working directory. Use a shared cache store for scheduler locks if multiple servers run the scheduler.

## Verification commands

```powershell
# In backend, use the default in-memory SQLite database
php vendor/bin/phpunit

# For MySQL verification, use a separate migrated test schema
$env:DB_CONNECTION = 'mysql'
$env:DB_DATABASE = 'attendance_system_verification'
php artisan migrate
php vendor/bin/phpunit --filter automatic_clock_out
php tests/auto-clock-out-race.php

# In frontend
npm test
npm run build
$env:PLAYWRIGHT_LOCAL_CHROME = '1'
npm run test:browser
```

Build before running the browser suite. Playwright serves the production build on port 5175. With the last environment variable unset, the browser suite uses the
Playwright-managed Chromium, Firefox, and WebKit projects. Install those
engines with npx playwright install when the browser CDN is reachable.
## Outside Attendance

Eligible employees can select **Go Outside** to start the daily attendance record with a work purpose, photo and location. Employees who already clocked in at the office can leave for outside work and clock out remotely when they finish. Historical outside visits remain visible in history and reports. Office clock-in still requires a branch-authorized network. Both clock-in methods use the same remote clock-out and automatic midnight close process.

The browser previews a JPEG or WebP upload of up to 500 KB and 1600 pixels per side. Authorized HR and Super Admin users receive a **Go Outside** notification linking to the exact submission. Employees can review their own outside history. The admin portal includes filters, summary counts, protected evidence and a separate Excel export. Super Admins can maintain English and Khmer work purposes.

See the [API](docs/api.md#outside-attendance), [database changes](docs/database.md#outside-attendance), [mobile HTTPS setup](docs/installation.md#test-outside-attendance-on-a-phone) and [cPanel deployment requirements](docs/deployment.md#outside-attendance-on-cpanel).
