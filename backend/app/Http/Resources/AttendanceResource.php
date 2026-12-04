<?php
namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [...$this->resource->attributesToArray(),
            'missing_clock_out' => $this->resource->missing_clock_out,
            'branch' => $this->whenLoaded('branch'),
            'employee' => $this->whenLoaded('employee'),
            'events' => $this->whenLoaded('attendanceLogs'),
        ];
    }
}
