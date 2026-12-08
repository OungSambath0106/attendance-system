<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{ActivityLog, Setting, User};
use App\Services\{AuditLogService, AuthService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\{Permission, Role};

class SystemController
{
    private const DEFAULT_ROLES = ['super_admin', 'hr_admin', 'employee'];

    public function notifications(Request $request)
    {
        $query = $this->visibleNotifications($request);
        if ($request->boolean('dropdown')) {
            $query->whereNull('dismissed_at');
        }
        return ['success' => true, 'data' => (clone $query)->paginate(20), 'unread' => $query->whereNull('read_at')->count()];
    }

    public function dismissNotification(Request $request, string $id)
    {
        $notification = $this->visibleNotifications($request)->findOrFail($id);
        $request->user()->notifications()->whereKey($notification->id)->whereNull('dismissed_at')
            ->update(['dismissed_at' => now()]);

        return response()->noContent();
    }

    public function read(Request $request, ?string $id = null)
    {
        if ($id) {
            $this->visibleNotifications($request)->findOrFail($id)->markAsRead();
        } else {
            $this->visibleNotifications($request)->whereNull('read_at')->update(['read_at' => now()]);
        }
        return ['success' => true, 'data' => null];
    }

    private function visibleNotifications(Request $request)
    {
        return $request->user()->notifications()->where(fn ($query) => $query->whereNull('data->event')
            ->orWhereNotIn('data->event', ['correction_submitted', 'correction_approved', 'correction_rejected']))
            ->when(!$request->user()->can('attendances.view'),
            fn ($query) => $query->where(fn ($events) => $events->whereNull('data->event')->orWhere('data->event', '!=', 'missed_clock_out')))
            ->when(!$request->user()->can('outside_attendance.view_all') || !$request->user()->can('attendances.view'),
                fn ($query) => $query->where(fn ($events) => $events->whereNull('data->event')->orWhere('data->event', '!=', 'outside_attendance')));
    }

    public function branding()
    {
        $branding = Setting::whereIn('key', ['company_name', 'company_logo', 'company_timezone', 'default_language', 'date_format', 'time_format'])
            ->pluck('value', 'key')->put('app_name', config('app.name'));

        return response()->json(['success' => true, 'data' => $branding], headers: ['Cache-Control' => 'no-store']);
    }

    public function settings()
    {
        return ['success' => true, 'data' => Setting::where('key', 'not like', 'legacy_schedule.%')->where('key', '!=', 'office_schedule')->pluck('value', 'key')];
    }

    public function updateSettings(Request $request, AuditLogService $audit)
    {
        $input = $request->validate([
            'company_name' => 'sometimes|required|string|max:150',
            'company_logo' => 'missing',
            'company_timezone' => 'sometimes|required|timezone',
            'default_language' => 'sometimes|required|in:en,km', 'date_format' => 'sometimes|required|in:DD/MM/YYYY,YYYY-MM-DD',
            'time_format' => 'sometimes|required|in:12h,24h', 'allow_overtime' => 'sometimes|required|boolean',
            'require_clock_in_ip' => 'prohibited', 'require_clock_out_ip' => 'prohibited',
        ]);
        DB::transaction(function () use ($request, $audit, $input) {
            foreach ($input as $key => $value) {
                $setting = Setting::where('key', $key)->lockForUpdate()->firstOrFail();
                $old = $setting->attributesToArray();
                $setting->update(['value' => is_bool($value) ? json_encode($value) : $value, 'updated_by' => $request->user()->id]);
                $audit->record($request, 'setting.updated', $setting, $old);
            }
        });
        return $this->settings();
    }

    public function logs(Request $request)
    {
        $query = ActivityLog::with('user:id,name');
        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.substr($request->string('action'), 0, 100).'%');
        }
        return ['success' => true, 'data' => $query->latest('id')->paginate(10)];
    }

    public function permissions()
    {
        return ['success' => true, 'data' => Permission::where('guard_name', 'web')->orderBy('name')->get()];
    }

    public function roles(?int $id = null)
    {
        $query = Role::with('permissions')->where('guard_name', 'web');
        return ['success' => true, 'data' => $id ? $query->findOrFail($id) : $query->orderBy('name')->paginate(10)];
    }

    public function saveRole(Request $request, AuditLogService $audit, ?int $id = null)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $input = $request->validate([
            'name' => ['required', 'alpha_dash', 'max:100', Rule::notIn(self::DEFAULT_ROLES), Rule::unique('roles')->where('guard_name', 'web')->ignore($id)],
            'permissions' => 'present|array', 'permissions.*' => ['required', 'string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);
        $role = DB::transaction(function () use ($id, $input, $request, $audit) {
            $role = $id ? Role::lockForUpdate()->findOrFail($id) : new Role(['guard_name' => 'web']);
            abort_if(in_array($role->name, self::DEFAULT_ROLES, true), 409);
            $old = $id ? ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()] : [];
            $role->name = $input['name'];
            $role->save();
            $role->syncPermissions($input['permissions']);
            $audit->record($request, 'role.updated', $role, $old, ['permissions' => $input['permissions']]);
            return $role->load('permissions');
        });
        return response()->json(['success' => true, 'data' => $role], $id ? 200 : 201);
    }

    public function assignRoles(Request $request, AuditLogService $audit, AuthService $auth, int $id)
    {
        abort_unless($request->user()->hasRole('super_admin') && $request->user()->id !== $id, 403);
        $input = $request->validate(['roles' => 'required|array|min:1', 'roles.*' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')]]);
        return DB::transaction(function () use ($request, $audit, $auth, $id, $input) {
            $user = User::lockForUpdate()->findOrFail($id);
            $previous = $user->getRoleNames()->all();
            $user->syncRoles($input['roles']);
            if (array_diff($previous, $input['roles']) || array_diff($input['roles'], $previous)) {
                $auth->revokeSessions($user);
            }
            $audit->record($request, 'user.roles_changed', $user, ['roles' => $previous], ['roles' => $input['roles']]);
            return ['success' => true, 'data' => $user->getRoleNames()];
        });
    }
}
