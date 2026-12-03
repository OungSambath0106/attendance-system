<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrganizationRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('id');
        $code = fn ($table) => ['required', 'string', 'max:30', Rule::unique($table)->ignore($id)];
        $base = ['name' => 'required|string|max:150', 'description' => 'nullable|string|max:4000', 'is_active' => 'sometimes|boolean'];
        return match ($this->route('module')) {
            'departments' => [...$base, 'name' => ['required', 'string', 'max:150', Rule::unique('departments')->ignore($id)], 'code' => $code('departments')],
            'positions' => [...$base, 'department_id' => 'required|exists:departments,id',
                'name' => ['required', 'string', 'max:150', Rule::unique('positions')->where('department_id', $this->input('department_id'))->ignore($id)]],
            'branches' => ['name' => $base['name'], 'code' => $code('branches'), 'address' => 'required|string|max:4000', 'timezone' => 'required|timezone', 'is_active' => $base['is_active']],
            'holidays' => ['name' => $base['name'], 'description' => $base['description'], 'branch_id' => 'nullable|exists:branches,id', 'holiday_date' => 'required|date_format:Y-m-d', 'type' => 'required|in:public,company,special'],
            'leave-types' => [...$base, 'name' => ['required', 'string', 'max:100', Rule::unique('leave_types')->ignore($id)], 'is_paid' => 'required|boolean', 'default_days_per_year' => 'nullable|numeric|min:0|max:366'],
            default => [],
        };
    }
}
