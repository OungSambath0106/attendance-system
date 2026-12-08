# Changelog

This project uses [Semantic Versioning](https://semver.org/). Use 2.0.1 for compatible fixes, 2.1.0 for compatible features, and 3.0.0 for incompatible releases.

## 2.0.1

- Updated the responsive V2 sign-in page to display the company logo and name from Admin Settings, with fallbacks for missing branding.
- Corrected employee layout, typography, colors and spacing to the written reference specification.
- Restored the circular attendance action, compact dock, calendar-first history, guided Go Outside steps, and compact Leave and Profile pages.
- See the [2.0.1 visual verification and screenshots](docs/versions/V2.0.1.md).
- See the [2.0.1 visual verification and screenshots](docs/versions/V2.0.1.md).

## 2.0.0 · 2026-12-05

- Redesigned the employee dashboard, responsive navigation, attendance history, Go Outside, leave, holidays, schedule, profile and notifications.
- Added employee-scoped theme tokens, English and Khmer labels, and the version footer in Profile.
- Kept attendance, leave, permissions, schedule and evidence workflows on the existing Laravel APIs. The employee monthly summary now returns a late-day count using existing attendance records.
- Added a loopback-only QA fixture workflow for live API verification and screenshots.

## 1.0.0

- Preserved the original interface and application tree as `version/v1` and `v1.0.0`. See [the V1 baseline](docs/versions/V1.md).
