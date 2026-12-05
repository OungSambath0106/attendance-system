# Database

UTC timestamps and branch-local attendance dates.

```mermaid
erDiagram
    departments ||--o{ positions : "department_id"
    users ||--o{ employees : "user_id"
    departments ||--o{ employees : "department_id"
    positions ||--o{ employees : "position_id"
    branches ||--o{ employees : "branch_id"
    branches ||--o{ allowed_networks : "branch_id"
    users ||--o{ allowed_networks : "created_by"
    shifts ||--o{ shift_days : "shift_id"
    employees ||--o{ employee_shifts : "employee_id"
    shifts ||--o{ employee_shifts : "shift_id"
    users ||--o{ employee_shifts : "assigned_by"
    employees ||--o{ attendances : "employee_id"
    branches ||--o{ attendances : "branch_id"
    shifts ||--o{ attendances : "shift_id"
    attendances ||--o{ attendance_logs : "attendance_id"
    allowed_networks ||--o{ attendance_logs : "allowed_network_id"
    employees ||--o{ attendance_corrections : "employee_id"
    attendances ||--o{ attendance_corrections : "attendance_id"
    users ||--o{ attendance_corrections : "reviewed_by"
    employees ||--o{ leave_requests : "employee_id"
    leave_types ||--o{ leave_requests : "leave_type_id"
    users ||--o{ leave_requests : "reviewed_by"
    branches ||--o{ holidays : "branch_id"
    users ||--o{ settings : "updated_by"
    users ||--o{ activity_logs : "user_id"
```

## users

```php
$table->id();
$table->string('name', 150);
$table->string('email', 191);
$table->string('password');
$table->boolean('is_active')->default(true);
$table->dateTime('email_verified_at')->nullable();
$table->string('remember_token', 100)->nullable();
$table->dateTime('last_login_at')->nullable();
$table->boolean('must_change_password')->default(false);
$table->unique('email');
$table->timestamps();
```

## departments

```php
$table->id();
$table->string('name', 150);
$table->string('code', 30);
$table->text('description')->nullable();
$table->boolean('is_active')->default(true);
$table->unique('name');
$table->unique('code');
$table->timestamps();
```

## branches

```php
$table->id();
$table->string('name', 150);
$table->string('code', 30);
$table->text('address');
$table->string('timezone', 64)->default('Asia/Phnom_Penh');
$table->boolean('is_active')->default(true);
$table->unique('code');
$table->timestamps();
```

## positions

```php
$table->id();
$table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
$table->string('name', 150);
$table->text('description')->nullable();
$table->boolean('is_active')->default(true);
$table->unique(['department_id','name']);
$table->timestamps();
```

## employees

```php
$table->id();
$table->foreignId('user_id')->constrained('users')->restrictOnDelete();
$table->string('employee_code', 50);
$table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
$table->foreignId('position_id')->constrained('positions')->restrictOnDelete();
$table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
$table->string('full_name_kh', 150)->nullable();
$table->string('phone', 30)->nullable();
$table->string('avatar')->nullable();
$table->date('joining_date');
$table->date('employment_end_date')->nullable();
$table->string('employment_type');
$table->string('status', 30);
$table->unique('user_id');
$table->unique('employee_code');
$table->timestamps();
```

## allowed_networks

```php
$table->id();
$table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
$table->string('name', 150);
$table->string('ip_address', 64);
$table->text('description')->nullable();
$table->boolean('is_active')->default(true);
$table->foreignId('created_by')->constrained('users')->restrictOnDelete();
$table->unique(['branch_id','ip_address']);
$table->timestamps();
```

## shifts

```php
$table->id();
$table->string('name', 100);
$table->text('description')->nullable();
$table->boolean('is_active')->default(true);
$table->timestamps();
```

## shift_days

```php
$table->id();
$table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
$table->unsignedTinyInteger('day_of_week')->default(0);
$table->boolean('is_working_day')->default(false);
$table->time('start_time')->nullable();
$table->time('end_time')->nullable();
$table->time('break_start')->nullable();
$table->time('break_end')->nullable();
$table->unsignedInteger('break_minutes')->default(0);
$table->unsignedInteger('grace_minutes')->default(0);
$table->unsignedInteger('early_leave_grace_minutes')->default(0);
$table->unique(['shift_id','day_of_week']);
$table->timestamps();
```

## employee_shifts

```php
$table->id();
$table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
$table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
$table->date('effective_from');
$table->date('effective_to')->nullable();
$table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
$table->index(['employee_id','effective_from','effective_to']);
$table->timestamps();
```

## attendances

Automatic clock-out adds `is_auto_clock_out`, `is_missing_clock_out`,
`auto_clock_out_at`, `clock_out_method`, and
`auto_clock_out_reason`. The original attendance date is preserved. A
corrected closure keeps the historical flags and cutoff. The automatic method
and open overdue punches drive unresolved counts. Provisional
`working_minutes` are excluded from confirmed report totals.

```php
$table->id();
$table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
$table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
$table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
$table->date('attendance_date');
$table->string('timezone', 64);
$table->dateTime('scheduled_start_at')->nullable();
$table->dateTime('scheduled_end_at')->nullable();
$table->dateTime('scheduled_break_start_at')->nullable();
$table->dateTime('scheduled_break_end_at')->nullable();
$table->dateTime('clock_in_at')->nullable();
$table->dateTime('clock_out_at')->nullable();
$table->unsignedInteger('break_minutes')->default(0);
$table->unsignedInteger('grace_minutes')->default(0);
$table->unsignedInteger('early_leave_grace_minutes')->default(0);
$table->unsignedInteger('working_minutes')->default(0);
$table->unsignedInteger('late_minutes')->default(0);
$table->unsignedInteger('early_leave_minutes')->default(0);
$table->unsignedInteger('overtime_minutes')->default(0);
$table->string('status', 30);
$table->text('remarks')->nullable();
$table->unique(['employee_id','attendance_date']);
$table->index(['attendance_date','status']);
$table->index(['branch_id','attendance_date']);
$table->index(['employee_id','clock_out_at']);
$table->timestamps();
```

## attendance_logs

A system clock-out uses `source=system`, a deterministic request ID, and
nullable IP, user agent, and network fields. `event_at` is the cutoff in
UTC and `created_at` is the actual processing time. Corrections leave these
events intact.

```php
$table->id();
$table->foreignId('attendance_id')->constrained('attendances')->restrictOnDelete();
$table->foreignId('allowed_network_id')->nullable()->constrained('allowed_networks')->restrictOnDelete();
$table->string('matched_network_snapshot', 64)->nullable();
$table->string('event_type');
$table->dateTime('event_at');
$table->string('ip_address', 45);
$table->boolean('network_verified')->nullable();
$table->text('user_agent')->nullable();
$table->string('source');
$table->string('request_id', 100);
$table->unique('request_id');
$table->timestamp('created_at')->useCurrent();
```

## attendance_corrections

Archived table retained with its foreign keys. The application exposes no
read or write endpoints for these rows. Existing attendance timestamps,
clock-out methods, and audit logs remain part of attendance history.

```php
$table->id();
$table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
$table->foreignId('attendance_id')->nullable()->constrained('attendances')->restrictOnDelete();
$table->date('attendance_date');
$table->dateTime('requested_clock_in_at')->nullable();
$table->dateTime('requested_clock_out_at')->nullable();
$table->text('reason');
$table->string('status', 30);
$table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
$table->dateTime('reviewed_at')->nullable();
$table->text('review_note')->nullable();
$table->timestamps();
```

## leave_types

```php
$table->id();
$table->string('name', 100);
$table->decimal('default_days_per_year', 5, 2)->nullable();
$table->boolean('is_paid')->default(true);
$table->boolean('is_active')->default(true);
$table->text('description')->nullable();
$table->unique('name');
$table->timestamps();
```

## leave_requests

```php
$table->id();
$table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
$table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
$table->date('start_date');
$table->date('end_date');
$table->string('start_portion');
$table->string('end_portion');
$table->decimal('total_days', 5, 2);
$table->text('reason');
$table->string('attachment')->nullable();
$table->string('status', 30);
$table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
$table->dateTime('reviewed_at')->nullable();
$table->text('review_note')->nullable();
$table->index(['employee_id','status','start_date','end_date']);
$table->timestamps();
```

## holidays

```php
$table->id();
$table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
$table->string('name', 150);
$table->date('holiday_date');
$table->string('type', 30);
$table->text('description')->nullable();
$table->index(['holiday_date','branch_id']);
$table->timestamps();
```

## settings

```php
$table->id();
$table->string('key');
$table->text('value')->nullable();
$table->string('type', 30);
$table->text('description')->nullable();
$table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
$table->unique('key');
$table->timestamps();
```

## activity_logs

```php
$table->id();
$table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
$table->string('action');
$table->string('subject_type');
$table->unsignedBigInteger('subject_id')->nullable();
$table->json('old_values')->nullable();
$table->json('new_values')->nullable();
$table->string('ip_address', 45)->nullable();
$table->timestamp('created_at')->useCurrent();
```

## notifications

```php
$table->uuid('id')->primary();
$table->string('type');
$table->morphs('notifiable');
$table->text('data');
$table->timestamp('read_at')->nullable();
$table->timestamps();
```

## sessions

```php
$table->string('id')->primary();
$table->foreignId('user_id')->nullable()->index();
$table->string('ip_address', 45)->nullable();
$table->text('user_agent')->nullable();
$table->longText('payload');
$table->integer('last_activity')->index();
```

## password_reset_tokens

```php
$table->string('email')->primary();
$table->string('token');
$table->timestamp('created_at')->nullable();
```

## cache

```php
$table->string('key')->primary();
$table->mediumText('value');
$table->integer('expiration')->index();
```

## cache_locks

```php
$table->string('key')->primary();
$table->string('owner');
$table->integer('expiration')->index();
```

## Authorization and framework tables

Spatie's migration creates `roles` and `permissions` with unsigned bigint primary keys and unique name/guard pairs. `model_has_roles` and `model_has_permissions` link the polymorphic model type and unsigned bigint model ID to roles and permissions through composite primary keys. `role_has_permissions` uses a composite role and permission primary key. Permissions and roles use the `web` guard.

An employee belongs to one login account, department, position and branch. A shift has seven ISO weekday definitions and many effective-dated employee assignments. An attendance record belongs to an employee, branch and shift and holds its own schedule snapshot. Immutable events refer to that attendance record and optionally the network that authorized a clock-in. A leave request belongs to an employee and a type. Corrections optionally reference the attendance record they affect. Employees, networks and schedules are kept for historical references.


The LAN migration adds allowed_networks.is_development_only, a boolean that
defaults to false. The attendance matcher considers flagged rows only in
APP_ENV=local and only when their CIDR matches the subnet selected by the
development launcher.

### Standard Office Schedule

The current schema stores the shared weekly schedule in settings under
office_schedule. The consolidation migration archived the legacy shift and
assignment rows in internal settings keys and removed the old shifts,
shift_days and employee_shifts tables. Existing attendance rows retain their
recorded schedule times and calculations. Their former shift reference is
stored as legacy_shift_id. The shift table definitions earlier in this
document describe the pre-consolidation schema.
## Outside Attendance

- `outside_purposes` stores bilingual labels, descriptions and activation state. A `requires_remarks` flag identifies Other. Purpose records are retained when deactivated.
- `outside_attendances` links each submission to its attendance, employee and purpose through restrictive foreign keys. It stores the original attendance date, server submission time in UTC, submission type, private photo path, submitted GPS coordinate pair and accuracy, GPS capture time, optional remarks, audit IP and a unique request UUID. New submissions are outside clock-ins. Previously recorded outside visits are retained. The existing employee/date uniqueness and employee row lock serialize office and outside attendance.
- `attendances.clock_in_method` is nullable for records without reliable evidence. Verified historical office clock-ins are backfilled using existing network-verified clock-in logs. New office clock-ins use `office` and new outside clock-ins use `outside`.
- `attendance_logs.outside_attendance_id` links new immutable events. Outside clock-ins keep `event_type=clock_in`, use `source=outside` and leave network verification and allowed network empty. Existing clock-out columns and historical events are preserved.
- Database notifications and the attendance submission commit together. A repeated request returns the existing submission without sending another notification. Recipients are active Super Admins and HR Admins with permission to view the underlying attendance and outside evidence. The current attendance policy grants global viewing to users with `attendances.view`; the branch filter controls the report view.

The migration is additive and seeds the existing roles and default purposes. Run `php artisan migrate` against an existing installation. Use separate databases and filesystems for automated tests. Keep photo backups and database backups synchronized. A retention policy should cover photo evidence, coordinates, exports and backups, with access limited to authorized personnel. If evidence is removed under that policy, preserve attendance and audit history. No automatic evidence cleanup is scheduled.
