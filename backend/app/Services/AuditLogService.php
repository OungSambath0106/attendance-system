<?php
namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AuditLogService
{
    public function record(Request $request, string $action, Model $subject, array $old = [], array $extra = []): void
    {
        $hidden = ['password', 'remember_token', 'token', 'attachment'];
        ActivityLog::create([
            'user_id' => $request->user()->id, 'action' => $action, 'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(), 'old_values' => Arr::except($old, $hidden),
            'new_values' => Arr::except([...$subject->attributesToArray(), ...$extra], $hidden), 'ip_address' => $request->ip(),
        ]);
    }
}
