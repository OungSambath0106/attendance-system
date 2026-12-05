<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class StoreOutsideAttendanceRequest extends ClockRequest
{
    protected function prepareForValidation(): void
    {
        app()->setLocale(str_starts_with($this->header('Accept-Language', ''), 'km') ? 'km' : 'en');
    }

    public function rules(): array
    {
        return array_replace(parent::rules(), [
            'outside_purpose_id' => ['required', 'integer', 'min:1'],
            'photo' => ['required', 'file', 'mimetypes:image/jpeg,image/webp',
                'dimensions:min_width=1,min_height=1,max_width=1600,max_height=1600', 'max:'.config('outside_attendance.max_photo_kb')],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['required', 'numeric', 'between:0,'.config('outside_attendance.max_accuracy_meters')],
            'location_captured_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'attendance_date' => ['prohibited'], 'attendance_id' => ['prohibited'],
            'status' => ['prohibited'], 'submission_type' => ['prohibited'],
        ]);
    }

    public function messages(): array
    {
        return [
            'photo.required' => __('outside.photo_required'),
            'photo.uploaded' => __('outside.photo_invalid'),
            'photo.max' => __('outside.photo_invalid'),
            'photo.mimetypes' => __('outside.photo_invalid'),
            'photo.dimensions' => __('outside.photo_invalid'),
            'latitude.required' => __('outside.location_invalid'),
            'longitude.required' => __('outside.location_invalid'),
            'latitude.between' => __('outside.location_invalid'),
            'longitude.between' => __('outside.location_invalid'),
            'accuracy_meters.between' => __('outside.accuracy'),
            'location_captured_at.date_format' => __('outside.location_invalid'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('photo')) {
                return;
            }
            if (!@imagecreatefromstring($this->file('photo')->get())) {
                $validator->errors()->add('photo', __('outside.photo_invalid'));
            }
        }];
    }
}
