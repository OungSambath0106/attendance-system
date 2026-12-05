# Attendance System

Follow the repository instructions in `AGENTS.md`. Use the Laravel API in `backend` and the JSX SPA in `frontend`. Retain the branch-scoped authorization check for office clock-in, allow remote clock-out, store attendance timestamps in UTC, and preserve immutable attendance logs.

Outside Attendance uses a separate submission endpoint and a shared employee lock with office clock-in. New submissions are outside clock-ins and require a valid private photo and fresh browser-reported GPS. Keep storage and database notification writes coordinated with the submission, preserve historical outside visits, and retain the standard automatic clock-out process.

See [the API](docs/api.md#outside-attendance), [schema](docs/database.md#outside-attendance), [development HTTPS setup](docs/installation.md#test-outside-attendance-on-a-phone), and [production requirements](docs/deployment.md#outside-attendance-on-cpanel). Use only isolated fixtures for automated test submissions.

The exact V1 source snapshot is tagged `v1.0.0` and available on `version/v1`. V2 employee code lives on `version/v2`. Keep employee design rules scoped to the employee shell and the version in the root `VERSION` file. See the [release documentation](docs/versions/V2.md) for verification, screenshots, and deployment.
