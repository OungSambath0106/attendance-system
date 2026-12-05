<?php

namespace App\Exports;

use App\Models\Attendance;
use Maatwebsite\Excel\Concerns\{FromQuery, WithCustomValueBinder, WithHeadings, WithMapping};
use PhpOffice\PhpSpreadsheet\Cell\{Cell, DataType, DefaultValueBinder};

class OutsideAttendanceExport extends DefaultValueBinder implements FromQuery, WithMapping, WithHeadings, WithCustomValueBinder
{
    public function __construct(private $records) {}

    public function query()
    {
        return $this->records;
    }

    public function headings(): array
    {
        return ['Employee Code', 'Employee Name', 'Department', 'Position', 'Branch', 'Attendance Date',
            'Submitted (Asia/Phnom_Penh)', 'Purpose', 'Submission Type', 'Latitude', 'Longitude', 'Accuracy (m)', 'Remarks'];
    }

    public function map($row): array
    {
        return [$row->employee->employee_code, $row->employee->user->name, $row->employee->department->name,
            $row->employee->position->name, $row->attendance->branch->name, $row->attendance_date,
            $row->submitted_at->setTimezone(Attendance::CUTOFF_TIMEZONE)->toDateTimeString(), $row->purpose->name,
            $row->submission_type, $row->latitude, $row->longitude, $row->accuracy_meters, $row->remarks];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }
}
