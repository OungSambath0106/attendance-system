<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class OutsideAttendanceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            ...$this->resource->attributesToArray(),
            'purpose' => $this->purpose->only(['id', 'name', 'name_kh']),
            'employee' => [
                ...$this->employee->only(['id', 'employee_code', 'avatar']),
                'name' => $this->employee->user->name,
                'department' => $this->employee->department->name,
                'position' => $this->employee->position->name,
                'branch' => $this->attendance->branch->name,
            ],
        ];
    }
}
