<?php
use App\Http\Controllers\Api\V1\{AllowedNetworkController, AttendanceController, AuthController, BrandingController, DashboardController, EmployeeController, OfficeScheduleController, OptionsController, OrganizationController, ReportController, RequestWorkflowController, SystemController};
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\{OutsideAttendanceController, OutsidePurposeController};

Route::prefix('v1')->group(function () {
    Route::get('branding', [SystemController::class, 'branding']);
    Route::get('branding/favicon', [BrandingController::class, 'favicon']);
    Route::get('branding/manifest', [BrandingController::class, 'manifest']);
    Route::get('branding/logo/{version}/{size}', [BrandingController::class, 'logo'])->whereUuid('version')->whereNumber('size');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware(['cookie-only', 'auth:sanctum', 'active'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('auth/change-password', [AuthController::class, 'password'])->name('auth.password');

        Route::middleware('can:profile.self')->group(function () {
            Route::get('my-profile', [EmployeeController::class, 'profile']);
            Route::put('my-profile', [EmployeeController::class, 'updateProfile']);
            Route::post('my-profile/avatar', [EmployeeController::class, 'uploadOwnAvatar']);
            Route::get('my-schedule', [OfficeScheduleController::class, 'show']);
        });
        Route::get('my-holidays/calendar', [OrganizationController::class, 'employeeCalendar']);
        Route::prefix('attendance')->middleware('can:attendance.self')->group(function () {
            Route::get('today', [AttendanceController::class, 'today'])->name('attendance.today');
            Route::get('network-status', [AttendanceController::class, 'network']);
            Route::get('history', [AttendanceController::class, 'history']);
            Route::get('summary', [AttendanceController::class, 'summary']);
            Route::post('clock-in', [AttendanceController::class, 'clockIn'])->middleware('throttle:15,1');
            Route::post('clock-out', [AttendanceController::class, 'clockOut'])->middleware('throttle:15,1');
        });

        Route::get('employees/{id}/avatar', [EmployeeController::class, 'avatar'])->whereNumber('id');
        Route::get('outside-purposes', [OutsidePurposeController::class, 'active'])->middleware('can:outside_attendance.submit');
        Route::post('outside-attendances', [OutsideAttendanceController::class, 'store'])->middleware(['can:outside_attendance.submit', 'throttle:15,1']);
        Route::prefix('outside-attendances')->middleware('can:outside_attendance.view_own')->group(function () {
            Route::get('/', [OutsideAttendanceController::class, 'index']);
            Route::get('{outside}', [OutsideAttendanceController::class, 'show'])->whereNumber('outside');
            Route::get('{outside}/photo', [OutsideAttendanceController::class, 'photo'])->whereNumber('outside');
        });
        Route::get('notifications', [SystemController::class, 'notifications'])->name('notifications.index');
        Route::patch('notifications/read-all', [SystemController::class, 'read']);
        Route::patch('notifications/{id}/read', [SystemController::class, 'read'])->whereUuid('id');
        Route::patch('notifications/{id}/dismiss', [SystemController::class, 'dismissNotification'])->whereUuid('id');
        Route::get('leave-types', [RequestWorkflowController::class, 'types'])->middleware('can:leave.self');
        Route::get('leave-requests/{id}', [RequestWorkflowController::class, 'showLeave'])->whereNumber('id');
        Route::get('leave-requests/{id}/attachment', [RequestWorkflowController::class, 'attachment'])->whereNumber('id');
        Route::prefix('leave-requests')->middleware('can:leave.self')->group(function () {
            Route::get('/', [RequestWorkflowController::class, 'index']);
            Route::post('/', [RequestWorkflowController::class, 'store']);
            Route::post('{id}/cancel', [RequestWorkflowController::class, 'transition'])->whereNumber('id')->defaults('transition', 'cancelled');
        });
        Route::prefix('admin/leave-requests')->middleware('can:leave.review')->group(function () {
            Route::get('/', [RequestWorkflowController::class, 'index'])->defaults('admin', true);
            Route::get('{id}/cancellation-dates', [RequestWorkflowController::class, 'cancellationDates'])->whereNumber('id');
            Route::post('{id}/cancel-approved-date', [RequestWorkflowController::class, 'cancelApprovedDate'])->whereNumber('id');
            foreach (['approve' => 'approved', 'reject' => 'rejected'] as $action => $status) {
                Route::post('{id}/'.$action, [RequestWorkflowController::class, 'transition'])->whereNumber('id')->defaults('transition', $status);
            }
        });

        Route::prefix('admin')->group(function () {
            Route::prefix('outside-attendances')->middleware(['can:outside_attendance.view_all', 'can:attendances.view'])->group(function () {
                Route::get('/', [OutsideAttendanceController::class, 'index'])->defaults('admin', true);
                Route::get('summary', [OutsideAttendanceController::class, 'summary']);
                Route::get('purposes', [OutsidePurposeController::class, 'options']);
                Route::get('export/excel', [OutsideAttendanceController::class, 'export'])->defaults('admin', true)->middleware('can:outside_attendance.export');
                Route::get('{outside}', [OutsideAttendanceController::class, 'show'])->whereNumber('outside')->defaults('admin', true);
                Route::get('{outside}/photo', [OutsideAttendanceController::class, 'photo'])->whereNumber('outside')->defaults('admin', true);
            });
            Route::prefix('outside-purposes')->group(function () {
                Route::get('/', [OutsidePurposeController::class, 'index'])->middleware('can:outside_purposes.view');
                Route::get('{purpose}', [OutsidePurposeController::class, 'show'])->whereNumber('purpose')->middleware('can:outside_purposes.view');
                Route::post('/', [OutsidePurposeController::class, 'save'])->middleware('can:outside_purposes.create');
                Route::put('{purpose}', [OutsidePurposeController::class, 'save'])->whereNumber('purpose')->middleware('can:outside_purposes.update');
                Route::patch('{purpose}/status', [OutsidePurposeController::class, 'status'])->whereNumber('purpose')->middleware('can:outside_purposes.change_status');
            });
            Route::get('options/{resource}', OptionsController::class);
            Route::get('dashboard', DashboardController::class)->middleware('can:dashboard.view');
            Route::get('attendances', [ReportController::class, 'index'])->middleware('can:attendances.view');
            Route::get('attendances/{id}', [ReportController::class, 'show'])->whereNumber('id')->middleware('can:attendances.view');
            Route::get('reports/export/excel', [ReportController::class, 'export'])->middleware('can:reports.export');
            foreach (['daily', 'weekly', 'monthly', 'late', 'absence', 'leave', 'missing-clock-out'] as $report) {
                Route::get('reports/'.$report, [ReportController::class, 'index'])->defaults('report', $report)->middleware('can:reports.view');
            }
            foreach (['employee', 'department', 'branch'] as $report) {
                Route::get('reports/'.$report.'/{id}', [ReportController::class, 'index'])->whereNumber('id')->defaults('report', $report)->middleware('can:reports.view');
            }
            Route::get('activity-logs', [SystemController::class, 'logs'])->middleware('can:audit.view');
            Route::get('settings/office-schedule', [OfficeScheduleController::class, 'show'])->middleware('can:office-schedule.manage');
            Route::put('settings/office-schedule', [OfficeScheduleController::class, 'update'])->middleware('can:office-schedule.manage');
            Route::get('settings', [SystemController::class, 'settings'])->middleware('can:settings.manage');
            Route::put('settings', [SystemController::class, 'updateSettings'])->middleware('can:settings.manage');
            Route::post('settings/logo', [BrandingController::class, 'upload'])->middleware('can:settings.manage');
            Route::middleware('can:roles.manage')->group(function () {
                Route::get('permissions', [SystemController::class, 'permissions']);
                Route::get('roles/{id?}', [SystemController::class, 'roles'])->whereNumber('id');
                Route::post('roles', [SystemController::class, 'saveRole']);
                Route::put('roles/{id}', [SystemController::class, 'saveRole'])->whereNumber('id');
                Route::put('users/{id}/roles', [SystemController::class, 'assignRoles'])->whereNumber('id');
            });
            Route::middleware('can:employees.manage')->group(function () {
                Route::get('employees', [EmployeeController::class, 'index']);
                Route::post('employees', [EmployeeController::class, 'save']);
                Route::get('employees/{id}', [EmployeeController::class, 'show'])->whereNumber('id');
                Route::put('employees/{id}', [EmployeeController::class, 'save'])->whereNumber('id');
                Route::post('employees/{id}/avatar', [EmployeeController::class, 'uploadAvatar'])->whereNumber('id');
                Route::post('employees/{id}/reset-password', [EmployeeController::class, 'resetPassword'])->whereNumber('id');
                Route::delete('employees/{id}/sessions', [EmployeeController::class, 'revokeSessions'])->whereNumber('id');
            });
            Route::get('holidays/calendar', [OrganizationController::class, 'calendar'])->middleware('can:holidays.manage');
            Route::delete('holidays/{id}', [OrganizationController::class, 'deleteHoliday'])->whereNumber('id')->middleware('can:holidays.manage');
            foreach (['departments', 'positions', 'branches', 'holidays', 'leave-types'] as $module) {
                Route::prefix($module)->middleware('can:'.$module.'.manage')->group(function () use ($module) {
                    Route::get('/', [OrganizationController::class, 'index'])->defaults('module', $module);
                    Route::post('/', [OrganizationController::class, 'save'])->defaults('module', $module);
                    Route::get('{id}', [OrganizationController::class, 'show'])->whereNumber('id')->defaults('module', $module);
                    Route::put('{id}', [OrganizationController::class, 'save'])->whereNumber('id')->defaults('module', $module);
                });
            }
            Route::prefix('allowed-networks')->group(function () {
                Route::get('/', [AllowedNetworkController::class, 'index'])->middleware('can:networks.view');
                Route::post('/', [AllowedNetworkController::class, 'save'])->middleware('can:networks.create');
                Route::get('{id}', [AllowedNetworkController::class, 'show'])->whereNumber('id')->middleware('can:networks.view');
                Route::put('{id}', [AllowedNetworkController::class, 'save'])->whereNumber('id')->middleware('can:networks.update');
                Route::patch('{id}/status', [AllowedNetworkController::class, 'status'])->whereNumber('id')->middleware('can:networks.change_status');
            });
        });
    });
});
