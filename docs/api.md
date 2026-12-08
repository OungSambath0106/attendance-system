# API

All paths below use the `/api/v1` prefix. Before login, fetch `GET /sanctum/csrf-cookie` on the same origin and send the XSRF header and session cookie on state-changing requests. Protected endpoints require an active account. Users can change their own password after sign-in. Responses use `success` and `data`. Paginated payloads include `data.data`, `data.current_page`, `data.last_page` and `data.total`, with 20 entries per page.

| Method and path | Access and input |
| --- | --- |
| GET `/branding` | Public company presentation settings |
| POST `/auth/login` | Public, email, password and optional boolean `remember`, 5 requests/minute. Employee-only remembered sessions expire 30 days after login. |
| POST `/auth/logout` | Authenticated, invalidates the current device session |
| GET `/auth/me` | Authenticated identity, roles and permissions |
| PUT `/auth/change-password` | Current password, password, password_confirmation. Success revokes all sessions and requires a new sign-in. |
| GET, PUT `/my-profile` | profile.self, PUT accepts phone |
| GET `/my-schedule` | profile.self, seven weekdays of the read-only Standard Office Schedule |
| GET `/attendance/today` | attendance.self, UTC server time, local date, schedule, attendance and eligibility |
| GET `/attendance/network-status` | attendance.self, no-store, network_verified, network_name, can_clock_in_on_network and requires_clock_out_network |
| POST `/attendance/clock-in`, `/attendance/clock-out` | attendance.self, 15 requests/minute, request_id UUID |
| GET `/attendance/history`, `/attendance/summary` | attendance.self, start_date/end_date, month YYYY-MM and status |
| GET `/admin/dashboard` | dashboard.view |
| GET, POST `/admin/employees`, GET, PUT `/admin/employees/{id}` | employees.manage, identity, employee_code, department_id, position_id, branch_id, joining_date, employment_type, status and password on create |
| POST `/admin/employees/{id}/reset-password` | employees.manage, password and confirmation |
| DELETE `/admin/employees/{id}/sessions` | super_admin, signs the selected employee out on all devices |
| POST `/admin/employees/{id}/avatar` | employees.manage, multipart avatar |
| GET `/employees/{id}/avatar` | Owner, employee manager or dashboard role |
| GET, POST `/admin/{module}`, GET, PUT `/admin/{module}/{id}` | Corresponding .manage permission. Modules are departments, positions, branches, holidays and leave-types. Mutations use schema fields. |
| GET `/admin/holidays/calendar` | holidays.manage, required month YYYY-MM |
| GET `/admin/options/{resource}` | Authorized selectors for organization, scheduling and role assignment. Accepts search, optional id, and department_id for positions. |
| GET `/admin/allowed-networks`, `/admin/allowed-networks/{id}` | networks.view, search, branch_id and is_active filters |
| POST `/admin/allowed-networks` | networks.create, name, branch_id, ip_address, description and confirmed |
| PUT `/admin/allowed-networks/{id}` | networks.update, name, branch_id, ip_address and description |
| PATCH `/admin/allowed-networks/{id}/status` | networks.change_status, is_active |
| GET `/leave-types` | leave.self, active types |
| GET, POST `/leave-requests` | leave.self. POST accepts leave_type_id, start_date, end_date, start_portion, end_portion, reason and optional multipart attachment |
| POST `/leave-requests/{id}/cancel` | Owner of a pending request |
| GET `/leave-requests/{id}` | Owner with leave.self or leave.review. Returns request details and review information. |
| GET `/leave-requests/{id}/attachment` | Owner or leave.review, private download |
| GET `/admin/leave-requests` | leave.review, status and employee_id filters |
| POST `/admin/leave-requests/{id}/{approve, reject}` | leave.review, optional review_note |
| GET `/admin/attendances`, `/admin/attendances/{id}` | attendances.view. Raw event IPs require audit.view |
| GET `/admin/reports/{daily, weekly, monthly, late, absence, leave, missing-clock-out}` | reports.view |
| GET `/admin/reports/{employee, department, branch}/{id}` | reports.view |
| GET `/admin/reports/export/excel` | reports.export, report parameter and the same filters as list endpoints |
| GET `/admin/permissions` | roles.manage |
| GET, POST `/admin/roles`, GET, PUT `/admin/roles/{id}` | roles.manage. Custom role mutation requires super_admin and accepts name and permissions |
| PUT `/admin/users/{id}/roles` | Super admin and roles.manage, accepts roles array |
| POST `/admin/settings/logo` | settings.manage. Accepts multipart `logo` in PNG, JPEG, or WebP, up to 4 MB. |
| GET `/branding/manifest` and `/branding/logo/{version}/{size}` | Public web app manifest and current PNG icons. Supported sizes are 180, 192, and 512 pixels. |
| GET, PUT `/admin/settings/office-schedule` | office-schedule.manage, shared by Admin and HR. PUT accepts seven weekday entries in `days`. |
| GET, PUT `/admin/settings` | settings.manage. PUT accepts company branding and display settings. Clock network policy is fixed. |
| GET `/admin/activity-logs` | audit.view, action filter |
| GET `/notifications` | Authenticated, own notifications and unread count |
| PATCH `/notifications/read-all`, `/notifications/{id}/read` | Authenticated, own notifications only |

Admin reports support start_date, end_date, month (1–12), year, employee_id, department_id, position_id, branch_id, status, late, early and missing. Dates are ISO calendar dates unless otherwise stated. UTC timestamps are serialized with explicit offsets.

Clock requests accept `{"request_id":"550e8400-e29b-41d4-a716-446655440000"}`. A retry with the same UUID, employee and action returns the daily record. The API resolves the employee, source address and event time. Replay by another account or for a different action returns a conflict without employee data.

Successful requests return 200 or 201. Errors include 401 for missing sessions, 403 for forbidden actions, 404 for unavailable records, 409 for attendance conflicts or invalid transitions, 419 for expired CSRF sessions, 422 for field validation, 429 for throttling, and 500 for unexpected errors. Clock-in returns `NETWORK_NOT_ALLOWED` with 403 for a denied network or `NO_AUTHORIZED_NETWORKS` when the branch has no active entries. Validation errors have an `errors` object keyed by field.
## Cancel an approved leave date

`GET /api/v1/admin/leave-requests/{id}/cancellation-dates` requires `leave.review` and returns scheduled leave dates, their portions, and whether each date can be cancelled. Past and previously cancelled dates are displayed as unavailable.

`POST /api/v1/admin/leave-requests/{id}/cancel-approved-date` requires `leave.review` and accepts a list of distinct `leave_dates` (YYYY-MM-DD) and a required `reason`. The existing single-date `leave_date` input is also supported. The selected dates must be today or future working dates within another employee’s approved request. The selection is applied in one transaction. Only the selected days or half-days are deducted. A request with no remaining leave is marked Cancelled. Leave details include `date_cancellations` with the reason and reviewer. The employee receives one in-app notification for the cancellation.

## Outside Attendance

All routes use the `/api/v1` prefix, Sanctum session cookies and CSRF protection on writes. JSON responses use `{ "success": true, "data": ... }`. Lists are paginated. Photos and Excel exports return file responses.

| Method | Path | Permission and behavior |
| --- | --- | --- |
| GET | `/outside-purposes` | `outside_attendance.submit`. Returns active bilingual purposes plus top-level `limits` for photo and GPS settings. |
| POST | `/outside-attendances` | `outside_attendance.submit`. Multipart outside clock-in for employees who have yet to clock in, limited to 15 requests per minute. Returns 201 for a submission, 200 for a replay, and 409 if attendance already exists. |
| GET | `/outside-attendances` | `outside_attendance.view_own`. Lists only the active employee’s submissions. |
| GET | `/outside-attendances/{id}`, `/outside-attendances/{id}/photo` | `outside_attendance.view_own` and matching employee ownership. |
| GET | `/admin/outside-attendances`, `/admin/outside-attendances/{id}`, `/admin/outside-attendances/{id}/photo` | `outside_attendance.view_all` and `attendances.view`. Details and photos also use the attendance record policy. |
| GET | `/admin/outside-attendances/summary` | Same admin permissions. Phnom Penh calendar-day totals by submission time, with unique employees clocked in outside and a separate visit count. |
| GET | `/admin/outside-attendances/purposes` | Same admin permissions. Includes inactive historical purpose options for filters. |
| GET | `/admin/outside-attendances/export/excel` | Admin view permissions plus `outside_attendance.export`. Contains coordinates and remarks, with no embedded photo. |
| GET | `/admin/outside-purposes`, `/admin/outside-purposes/{id}` | `outside_purposes.view`. Supports list search. |
| POST | `/admin/outside-purposes` | `outside_purposes.create`. |
| PUT | `/admin/outside-purposes/{id}` | `outside_purposes.update`. |
| PATCH | `/admin/outside-purposes/{id}/status` | `outside_purposes.change_status`. Send `is_active` as a boolean. |

The multipart fields are `outside_purpose_id`, `photo`, `latitude`, `longitude`, `accuracy_meters`, `location_captured_at` (UTC ISO 8601 with milliseconds and `Z`), `remarks` (optional except for Other), and `request_id` (UUID). The same UUID should be reused after a network retry. Laravel resolves the identity, date, submission type and attendance timestamps. Validation failures return 422. Closed attendance or a conflicting request ID returns 409. Unauthorized evidence access returns 403. Photo uploads must decode as JPEG or WebP with dimensions at most 1600 × 1600 and a size at or below the configured limit of at most 500 KB.

List and export filters include `start_date`, `end_date` (attendance dates), `outside_purpose_id`, `submission_type` and `sort=newest|oldest`. Administrators also have `employee_id`, `department_id`, `branch_id` and `search` (employee code or name). Regular attendance history and reports accept `clock_in_method=office|outside` and return separate outside clock-in and outside visit counts.
