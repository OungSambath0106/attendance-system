# Production deployment

Serve the SPA and Laravel API from one HTTPS origin. Route `/api/*` and `/sanctum/*` to the Laravel front controller in `backend/public`. Serve the frontend `dist` directory for static files and fall back to its `index.html` for browser routes. Keep the Laravel project root, environment file and private storage outside public web roots.

1. Configure a private MySQL server and application database account. Back up any existing data before migrations.
2. Build with `npm ci` once a lockfile is available, or `npm install` for the first verified resolution. Run `npm run build` in `frontend`.
3. Run `composer install --no-dev --optimize-autoloader` in `backend`. Configure `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-attendance-host`, `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax` and `SANCTUM_STATEFUL_DOMAINS=your-attendance-host`. Leave `SESSION_DOMAIN` unset for a host-only cookie on one origin.

   V2 retains database sessions for up to 30 days. Employee-only accounts can opt in to a cookie that expires 30 days after sign-in. All other sessions use browser-session cookies and expire after 120 minutes of inactivity. This release requires users with older sessions to sign in once. Rebuild Laravel's configuration cache after deploying.
4. Set a persistent `APP_KEY`, migrate with `php artisan migrate --seed --force`, and run `php artisan attendance:setup-admin`. Cache configuration and routes after setting environment variables. Restrict writable paths to Laravel storage and bootstrap cache.
5. Run `php artisan schedule:run` every minute. On Windows use Task Scheduler with the project’s backend as the working directory. Laravel automatically closes eligible open attendance at midnight in Asia/Phnom_Penh, with a recovery check every minute.
6. Verify login, sign-out, first-login password change, account permissions, clock-in from the office, clock-in denial from an external connection, clock-out over mobile data and Excel export before go-live.

## Reverse proxies and request IP

When Laravel receives requests directly, leave `ATTENDANCE_TRUSTED_PROXIES` empty. If it sits behind a reverse proxy, configure the proxy IPs or narrowly scoped CIDRs in a comma-separated list. Restrict origin traffic to those proxies at the firewall. Have the ingress replace incoming forwarding headers with authoritative values. For Cloudflare, restrict direct origin access and configure the actual proxy chain so Laravel receives an authoritative, sanitized `X-Forwarded-For`. Check the server-detected request IP in **Administration → Allowed Networks** from both office and external connections.

Verify that the supplied initial IP `45.119.135.61` is the company's actual current egress before production. Prefer a dedicated static public IP. If the egress changes, use Allowed Networks to update the entry for the employee’s assigned branch. The private address `192.168.0.100` cannot be used as the production public whitelist entry. IPv6 clients may need separate IPv6 entries. The production host must be internet-accessible for remote clock-out.

An IP match identifies an authorized network exit address. Dynamic addressing, VPNs, CGNAT and shared egress affect this signal. Guest and wired networks sharing the same public egress can match the same rule. Use dedicated egress where that distinction matters.

## Data and backups

Back up MySQL and private leave documents together, encrypt backups, and test recovery. Configure a written retention period for attendance events and IP history based on company privacy obligations. Restrict raw IPs to authorized audit users and limit administrative backup access. This release does not schedule automatic IP deletion.

## Outside Attendance on cPanel

- Deploy the React production build as static files and serve Laravel APIs and Sanctum from the same HTTPS origin on Apache or LiteSpeed. Configure cPanel SSL before employees use the mobile GPS and camera flow. Keep the local development CA and private keys off production.
- Back up MySQL and private storage before running the incremental migration. Use `php artisan migrate --force` for an existing installation. Cache Laravel configuration again after changing the outside attendance environment variables. Keep the existing cPanel minute-based Laravel scheduler cron. [cPanel Cron Jobs](https://docs.cpanel.net/cpanel/advanced/cron-jobs/)
- Confirm PHP 8.2+ has fileinfo and GD with JPEG and WebP decode support. Verify web PHP as well as CLI PHP since they may use different versions. The browser performs compression and PNG conversion. Laravel validates MIME, dimensions and decoded pixels before storing the final upload. Check `gd_info()` for format support.
- Set `upload_max_filesize` to at least `2M`, `post_max_size` to at least `4M`, and use a practical `memory_limit` such as `128M`, keeping any larger limits needed by existing features. Ensure the web server permits the multipart body. Laravel still enforces the Outside Attendance-specific cap of 500 KB. [cPanel MultiPHP INI Editor](https://docs.cpanel.net/cpanel/software/multiphp-ini-editor-for-cpanel/)
- Keep `backend/storage/app/private/outside-attendance` writable by Laravel and outside `public_html`. Exclude it from web aliases and public storage links. Photos are served only by the authenticated evidence endpoints. The database notification contains IDs and descriptive data, with no private photo link.
- Defaults in `backend/config/outside_attendance.php` are `OUTSIDE_PHOTO_MAX_KB=500` (can only be lowered), `OUTSIDE_GPS_MAX_ACCURACY_METERS=100`, `OUTSIDE_GPS_MAX_AGE_SECONDS=60`, and `OUTSIDE_GPS_TIMEOUT_SECONDS=20`. Configured freshness is checked against UTC server time. Keep server and client clocks synchronized.
- The browser targets a useful photo up to 500 KB with at most 1600 pixels per side. Smaller compliant files are accepted without padding. Canvas-encoded images omit original EXIF and preserve rendered orientation; multipart evidence from other clients may contain metadata. HEIC/HEIF files need conversion to a supported format before upload. Browser photo uploads can be modified and cannot establish live capture. Browser-reported GPS coordinates and capture times can be spoofed. Location collection occurs only in the Outside Attendance form and the Google Maps link opens only on an explicit click.

## Versioned deployment and rollback

Prepare the verified version on a build machine. Install dependencies from the release lockfiles, run the frontend production build and backend checks, and package the generated `frontend/dist` and Laravel application. Keep the production `.env` and `APP_KEY` on the host. Preserve MySQL and Laravel private storage. V2 introduces zero schema migrations relative to V1.

On cPanel, deploy the release files to the configured Apache or LiteSpeed HTTPS origin. Serve the compiled SPA from the web root and forward `/api` and `/sanctum` to Laravel. Use the configured cPanel PHP binary and keep the cron entry for `php artisan schedule:run` every minute. Smoke-test employee authentication, office clock-in eligibility, remote clock-out, private evidence and the administrator portal. A Node development server is unnecessary on the hosting machine.

To roll back, redeploy the archived verified build from `v1.0.0` and its matching Laravel source. Keep the live environment configuration, database, photos and scheduler. Check schema compatibility before a future rollback that crosses a migration. See [V1 recovery](versions/V1.md) and [V2](versions/V2.md).
