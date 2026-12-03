# Implementation plan

1. Verify Laragon runtimes, database connectivity, and package resolution. Establish a Sanctum cookie-authenticated API and JSX SPA with a same-origin development proxy. Verify login and permission enforcement.
2. Migrate the organization and schedule schema. Seed branches, roles, departments, settings and schedules. Verify foreign keys, employee provisioning, position ownership, and effective date conflicts.
3. Implement branch-scoped network authorization and server-timestamped attendance actions. Serialize writes per employee and persist immutable event evidence. Verify IP matching, network-independent clock-out, retries and overnight shifts.
4. Add leave and corrections with audited review transitions, absence scheduling, notifications, dashboard aggregates and XLSX reporting. Verify ownership checks and status transitions.
5. Finish accessible layouts, English and Khmer strings, production configuration and browser validation. Record actual results and deployment prerequisites.

The API owns authorization, timestamps and schedule calculations. The SPA owns presentation and sends only a request UUID during clock actions. Use UTC for timestamp storage and branch time for schedule dates.

## Verification in the Laragon workspace

MySQL 8.4.3 accepted a local TCP connection. Both migrations and the base seed ran against attendance_system. The schema contains 28 tables including the migration ledger. The administrator bootstrap path and one-time authorized-network seed were tested with rolled-back fixtures. Run the administrator setup command to store the real administrator and the initial company network.

The offline Composer cache supplied Laravel 12.69.1, Spatie Permission 6.25.0 and PHPUnit 11.5.56. Packagist connectivity failed and the cache lacked Sanctum 4 and Laravel Excel. npm registry requests returned EACCES, and an offline retry lacked the Tailwind Vite integration. MySQL PHPUnit reported 16 passing tests, 93 assertions and two skipped dependency-specific tests. The Node clock-action suite passed three tests. PHP syntax checks and JS/JSX parsing passed. The Vite production build and Playwright browser suite could not start because their executables were unavailable.

The provided Playwright tests cover the requested viewport widths using Chromium, Firefox and WebKit profiles. Re-run with registry access, perform the real cookie and Excel tests, validate concurrent clock actions and verify the deployment from both the actual company egress and a mobile connection before go-live.

## Follow-up verification

The Composer lock installs Sanctum 4.5.0 and Laravel Excel 3.1.70. The npm lock includes Vite 8.4.1, Tailwind CSS 4.3.5, React 19.3.1, and Playwright 1.65.2. The existing attendance_system schema still has 28 tables and its active 45.119.135.61 entry. An isolated SQLite database held the live browser fixtures. A separate attendance_system_verification MySQL schema held the concurrency fixtures. The localhost entry was added to the test branch in those fixtures only.

The MySQL PHPUnit suite passed 18 tests and 110 assertions, including the administrator setup prompts, Sanctum login and logout, and Excel value binding. Live Chrome checks against the built SPA and Laravel covered sign-in, the forced password change, CSRF rejection, all admin module reads, an XLSX download, department create/search/edit, network confirmation, sign-out, both dashboards at six viewport widths, and clock-out after the local network was deactivated. Independent MySQL workers returned one success and one conflict for each concurrent punch, with one audit event per action. Office egress and mobile-data behavior still require tests on those physical networks.
