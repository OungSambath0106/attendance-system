<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClockRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'request_id' => ['required', 'uuid'],
            'employee_id' => ['prohibited'], 'ip_address' => ['prohibited'],
            'clock_in_at' => ['prohibited'], 'clock_out_at' => ['prohibited'],
            'latitude' => ['prohibited'], 'longitude' => ['prohibited'],
        ];
    }
}
