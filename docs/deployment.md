# Production deployment

Serve the SPA and Laravel API from one HTTPS origin. Route `/api/*` and `/sanctum/*` to the Laravel front controller in `backend/public`. Serve the frontend `dist` directory for static files and fall back to its `index.html` for browser routes. Keep the Laravel project root, environment file and private storage outside public web roots.

1. Configure a private MySQL server and application database account. Back up any existing data before migrations.
2. Build with `npm ci` once a lockfile is available, or `npm install` for the first verified resolution. Run `npm run build` in `frontend`.
3. Run `composer install --no-dev --optimize-autoloader` in `backend`. Configure `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-attendance-host`, `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax` and `SANCTUM_STATEFUL_DOMAINS=your-attendance-host`. Leave `SESSION_DOMAIN` unset for a host-only cookie on one origin.
4. Set a persistent `APP_KEY`, migrate with `php artisan migrate --seed --force`, and run `php artisan attendance:setup-admin`. Cache configuration and routes after setting environment variables. Restrict writable paths to Laravel storage and bootstrap cache.
5. Run `php artisan schedule:run` every minute. On Windows use Task Scheduler with the project’s backend as the working directory. The attendance command runs every 15 minutes and flags unmatched clock-ins eight hours after shift end.
6. Verify login, sign-out, first-login password change, account permissions, clock-in from the office, clock-in denial from an external connection, clock-out over mobile data and Excel export before go-live.

## Reverse proxies and request IP

When Laravel receives requests directly, leave `ATTENDANCE_TRUSTED_PROXIES` empty. If it sits behind a reverse proxy, configure the proxy IPs or narrowly scoped CIDRs in a comma-separated list. Restrict origin traffic to those proxies at the firewall. Have the ingress replace incoming forwarding headers with authoritative values. For Cloudflare, restrict direct origin access and configure the actual proxy chain so Laravel receives an authoritative, sanitized `X-Forwarded-For`. Check the server-detected request IP in **Administration → Allowed Networks** from both office and external connections.

Verify that the supplied initial IP `45.119.135.61` is the company's actual current egress before production. Prefer a dedicated static public IP. If the egress changes, use Allowed Networks to update the entry for the employee’s assigned branch. The private address `192.168.0.100` cannot be used as the production public whitelist entry. IPv6 clients may need separate IPv6 entries. The production host must be internet-accessible for remote clock-out.

An IP match identifies an authorized network exit address. Dynamic addressing, VPNs, CGNAT and shared egress affect this signal. Guest and wired networks sharing the same public egress can match the same rule. Use dedicated egress where that distinction matters.

## Data and backups

Back up MySQL and private leave documents together, encrypt backups, and test recovery. Configure a written retention period for attendance events and IP history based on company privacy obligations. Restrict raw IPs to authorized audit users and limit administrative backup access. This release does not schedule automatic IP deletion.

