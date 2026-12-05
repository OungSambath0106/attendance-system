<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\OutsidePurpose;
use App\Services\AuditLogService;
use Illuminate\Http\Request;

class OutsidePurposeController
{
    public function active()
    {
        return ['success' => true, 'data' => OutsidePurpose::where('is_active', true)->orderBy('id')->get(),
            'limits' => collect(config('outside_attendance'))->all()];
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['search' => 'nullable|string|max:150']);
        $query = OutsidePurpose::orderBy('name');
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($rows) => $rows->where('name', 'like', "%$search%")->orWhere('name_kh', 'like', "%$search%"));
        }
        return ['success' => true, 'data' => $query->paginate(20)];
    }

    public function options()
    {
        return ['success' => true, 'data' => OutsidePurpose::orderBy('name')->get(['id', 'name', 'name_kh'])];
    }

    public function show(OutsidePurpose $purpose)
    {
        return ['success' => true, 'data' => $purpose];
    }

    public function save(Request $request, AuditLogService $audit, ?OutsidePurpose $purpose = null)
    {
        $purpose ??= new OutsidePurpose;
        $old = $purpose->getAttributes();
        $purpose->fill($request->validate([
            'name' => 'required|string|max:150', 'name_kh' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:2000',
        ]))->save();
        $audit->record($request, $old ? 'outside_purpose.updated' : 'outside_purpose.created', $purpose, $old);
        return response()->json(['success' => true, 'data' => $purpose->refresh()], $old ? 200 : 201);
    }

    public function status(Request $request, OutsidePurpose $purpose, AuditLogService $audit)
    {
        $old = $purpose->getAttributes();
        $purpose->update($request->validate(['is_active' => 'required|boolean']));
        $audit->record($request, 'outside_purpose.status_changed', $purpose, $old);
        return $this->show($purpose);
    }
}
