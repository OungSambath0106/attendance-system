<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{Employee, Position, User};
use App\Services\{AttendanceService, AuditLogService, AuthService};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController
{
    private const RELATIONS = ['user:id,name,email,is_active', 'department:id,name', 'position:id,name', 'branch:id,name,timezone'];

    public function index(Request $request)
    {
        $query = Employee::with(self::RELATIONS);
        if ($request->filled('search')) {
            $term = '%'.substr($request->string('search'), 0, 100).'%';
            $query->where(fn ($q) => $q->where('employee_code', 'like', $term)->orWhere('full_name_kh', 'like', $term)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term)));
        }
        foreach (['department_id', 'position_id', 'branch_id', 'status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->string($field)->toString());
            }
        }
        return ['success' => true, 'data' => $query->latest('id')->paginate(10)];
    }

    public function show(int $id)
    {
        return ['success' => true, 'data' => Employee::with(self::RELATIONS)->findOrFail($id)];
    }

    public function save(Request $request, AuditLogService $audit, AuthService $auth, ?int $id = null)
    {
        $existing = $id ? Employee::findOrFail($id) : null;
        if ($existing) {
            $this->authorizeChange($request, $existing->user);
        }
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:191', Rule::unique('users')->ignore($existing?->user_id)],
            'password' => [$id ? 'prohibited' : 'required', 'string', 'min:8', 'max:72'],
            'employee_code' => ['required', 'string', 'max:50', Rule::unique('employees')->ignore($id)],
            'department_id' => 'required|exists:departments,id', 'position_id' => 'required|exists:positions,id',
            'branch_id' => 'required|exists:branches,id', 'full_name_kh' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:30', 'joining_date' => 'required|date_format:Y-m-d',
            'employment_end_date' => 'nullable|date_format:Y-m-d|after_or_equal:joining_date|required_if:status,resigned',
            'employment_type' => 'required|in:full_time,part_time,intern,contract', 'status' => 'required|in:active,inactive,resigned',
        ]);
        $employee = DB::transaction(function () use ($request, $audit, $auth, $existing, $data) {
            $employee = $existing ? Employee::lockForUpdate()->findOrFail($existing->id) : new Employee;
            $position = Position::lockForUpdate()->findOrFail($data['position_id']);
            if ($position->department_id !== (int) $data['department_id']) {
                throw ValidationException::withMessages(['position_id' => ['The position must belong to the selected department.']]);
            }
            $user = $existing ? User::lockForUpdate()->findOrFail($employee->user_id) : new User;
            if ($existing) {
                $this->authorizeChange($request, $user);
            }
            $old = [...$employee->attributesToArray(), ...$user->only('name', 'email')];
            $user->fill([...Arr::only($data, ['name', 'email', 'password']), 'is_active' => $data['status'] === 'active']);
            $user->save();
            if (!$existing) {
                $user->assignRole('employee');
            }
            if ($existing && (!$user->is_active || $user->wasChanged('password'))) {
                $auth->revokeSessions($user);
            }
            $employee->fill([...Arr::except($data, ['name', 'email', 'password']), 'user_id' => $user->id])->save();
            $audit->record($request, $existing ? 'employee.updated' : 'employee.created', $employee, $old);
            return $employee->load(self::RELATIONS);
        }, 3);
        return response()->json(['success' => true, 'data' => $employee], $id ? 200 : 201);
    }

    public function resetPassword(Request $request, AuditLogService $audit, AuthService $auth, int $id)
    {
        $input = $request->validate(['password' => 'required|string|min:8|max:72|confirmed']);
        return DB::transaction(function () use ($request, $audit, $auth, $id, $input) {
            $employee = Employee::lockForUpdate()->findOrFail($id);
            $user = User::lockForUpdate()->findOrFail($employee->user_id);
            $this->authorizeChange($request, $user);
            abort_if($request->user()->is($user), 403);
            $user->update(['password' => $input['password']]);
            $auth->revokeSessions($user);
            $audit->record($request, 'employee.password_reset', $employee);
            return ['success' => true, 'data' => null];
        });
    }

    public function revokeSessions(Request $request, AuditLogService $audit, AuthService $auth, int $id)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        return DB::transaction(function () use ($request, $audit, $auth, $id) {
            $employee = Employee::lockForUpdate()->findOrFail($id);
            $user = User::lockForUpdate()->findOrFail($employee->user_id);
            abort_if($request->user()->is($user), 403);
            $auth->revokeSessions($user);
            $audit->record($request, 'employee.sessions_revoked', $employee);
            return ['success' => true, 'data' => null];
        });
    }

    private function authorizeChange(Request $request, User $target): void
    {
        abort_unless($request->user()->hasRole('super_admin') || ($target->getRoleNames()->all() === ['employee']
            && $target->getDirectPermissions()->isEmpty()), 403);
    }

    public function uploadAvatar(Request $request, AuditLogService $audit, int $id)
    {
        return $this->replaceAvatar($request, $audit, $id);
    }

    public function uploadOwnAvatar(Request $request, AuditLogService $audit, AttendanceService $attendance)
    {
        return $this->replaceAvatar($request, $audit, $attendance->employee($request)->id, own: true);
    }

    private function replaceAvatar(Request $request, AuditLogService $audit, int $id, bool $own = false)
    {
        $request->validate(['avatar' => 'required|image|mimes:jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096']);
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $path = $request->file('avatar')->store('employee-avatars', 'local');
        abort_unless($path, 500);
        try {
            $oldPath = DB::transaction(function () use ($request, $audit, $id, $path, $own) {
                $employee = Employee::with('user')->lockForUpdate()->findOrFail($id);
                if ($own) {
                    abort_unless($employee->user_id === $request->user()->id && $employee->status === 'active', 403);
                } else {
                    $this->authorizeChange($request, $employee->user);
                }
                $old = $employee->attributesToArray();
                $employee->update(['avatar' => $path]);
                $audit->record($request, 'employee.avatar_updated', $employee, $old);
                return $old['avatar'] ?? null;
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
        if ($oldPath) {
            $disk->delete($oldPath);
        }
        return ['success' => true, 'data' => null];
    }

    public function avatar(Request $request, int $id)
    {
        $employee = Employee::findOrFail($id);
        abort_unless($employee->user_id === $request->user()->id || $request->user()->canAny(['employees.manage', 'dashboard.view', 'attendances.view']), 404);
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($employee->avatar && $disk->exists($employee->avatar), 404);
        return $disk->response($employee->avatar, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function profile(Request $request)
    {
        return ['success' => true, 'data' => $request->user()->employee()->with(self::RELATIONS)->firstOrFail()];
    }

    public function updateProfile(Request $request, AttendanceService $attendance, AuditLogService $audit)
    {
        $employee = $attendance->employee($request);
        $user = $request->user();
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'email' => ['sometimes', 'required', 'email', 'max:191', Rule::unique('users')->ignore($user->id)],
            'phone' => 'nullable|string|max:30',
        ]);

        try {
            DB::transaction(function () use ($request, $employee, $user, $data, $audit) {
                $old = [...$user->only('name', 'email'), 'phone' => $employee->phone];
                $user->fill(Arr::only($data, ['name', 'email']));
                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }
                $user->save();
                $employee->update(Arr::only($data, ['phone']));
                if ($user->wasChanged(['name', 'email']) || $employee->wasChanged('phone')) {
                    $audit->record($request, 'employee.profile_updated', $employee, $old, $user->only('name', 'email'));
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => 'email'])]]);
        }

        return $this->profile($request);
    }

}
