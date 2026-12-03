# CARE Employee Attendance

Cambodia Angkor Real Estate employee attendance for a single company with multiple branches. The Laravel JSON API owns schedules, permissions and attendance timestamps. The React JSX portal serves employees and administrators.

**Clock-in requires an active authorized network for the employee’s branch. Clock-out accepts any internet connection.** The installation starts with the supplied public IP `45.119.135.61` after administrator setup. Verify that address before deployment.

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
from their terminals, then run:

```powershell
.\start-dev.bat
.\stop-dev.bat
```

The launcher detects the active IPv4 address and subnet, starts Laravel on
0.0.0.0:8000 and Vite on 0.0.0.0:5173, and handles the two processes separately
from other local servers. Logs are in .dev-lan. Run stop-dev.bat when finished.
If the machine has multiple active LAN routes, pass -LanAddress followed by
the desired adapter's IPv4 address.

Use http://localhost:5173 on this PC or http://192.168.0.110:5173 from this
LAN. If DHCP changes the address, use the network URL printed by the launcher.
The API listens at http://192.168.0.110:8000. Browser API and CSRF requests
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

The launcher registers the detected private subnet as a development-only
Head Office network. The local server accepts that entry only while running
with the detected subnet. The host can use the LAN URL to test clock-in.
Employees must belong to the branch that owns the network. The public
45.119.135.61 entry remains the production company network.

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

## Verification commands

```powershell
# In backend, run against the migrated local MySQL database
$env:DB_CONNECTION = 'mysql'
$env:DB_DATABASE = 'attendance_system'
php vendor/bin/phpunit

# In frontend
npm test
npm run build
$env:PLAYWRIGHT_LOCAL_CHROME = '1'
npm run test:browser
```

Build before running the browser suite. Playwright serves the production build on port 5175. With the last environment variable unset, the browser suite uses the
Playwright-managed Chromium, Firefox, and WebKit projects. Install those
engines with npx playwright install when the browser CDN is reachable.
