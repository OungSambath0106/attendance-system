<?php
namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [...$this->resource->attributesToArray(),
            'employee' => $this->whenLoaded('employee'),
            'events' => $this->whenLoaded('attendanceLogs'),
        ];
    }
}
