<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\AllowedNetwork;
use App\Services\{AuditLogService, NetworkValidationService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AllowedNetworkController
{
    public function index(Request $request)
    {
        $query = AllowedNetwork::with(['branch:id,name', 'createdBy:id,name']);
        if ($request->filled('search')) {
            $term = '%'.substr($request->string('search'), 0, 100).'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('ip_address', 'like', $term));
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        return response()->json(['success' => true, 'data' => $query->latest('id')->paginate(20), 'request_ip' => $request->ip()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(int $id)
    {
        return ['success' => true, 'data' => AllowedNetwork::with(['branch:id,name', 'createdBy:id,name'])->findOrFail($id)];
    }

    public function save(Request $request, AuditLogService $audit, ?int $id = null)
    {
        $input = $request->validate([
            'name' => 'required|string|max:150', 'branch_id' => 'required|exists:branches,id',
            'ip_address' => 'required|string|max:64', 'description' => 'nullable|string|max:4000',
            'confirmed' => $id ? 'exclude' : 'required|accepted',
        ]);
        try {
            $input['ip_address'] = NetworkValidationService::normalize($input['ip_address']);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['ip_address' => [$exception->getMessage()]]);
        }
        unset($input['confirmed']);
        try {
            $network = DB::transaction(function () use ($request, $audit, $id, $input) {
                $network = $id ? AllowedNetwork::lockForUpdate()->findOrFail($id) : new AllowedNetwork(['created_by' => $request->user()->id]);
                $old = $network->attributesToArray();
                $network->fill($input)->save();
                $audit->record($request, $id ? 'network.updated' : 'network.created', $network, $old);
                return $network->refresh();
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['ip_address' => ['This network already exists for the branch.']]);
        }
        return response()->json(['success' => true, 'data' => $network], $id ? 200 : 201);
    }

    public function status(Request $request, AuditLogService $audit, int $id)
    {
        $input = $request->validate(['is_active' => 'required|boolean']);
        return DB::transaction(function () use ($request, $audit, $id, $input) {
            $network = AllowedNetwork::lockForUpdate()->findOrFail($id);
            $old = $network->attributesToArray();
            $network->update($input);
            $audit->record($request, 'network.status_changed', $network, $old);
            return ['success' => true, 'data' => $network];
        });
    }
}
