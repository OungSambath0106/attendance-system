<?php
namespace App\Exports;

use Maatwebsite\Excel\Concerns\{FromQuery, WithCustomValueBinder, WithHeadings, WithMapping, WithColumnWidths, WithStyles};
use App\Models\Attendance;
use PhpOffice\PhpSpreadsheet\Cell\{Cell, DataType, DefaultValueBinder};
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AttendanceExport extends DefaultValueBinder implements FromQuery, WithMapping, WithHeadings, WithCustomValueBinder, WithColumnWidths, WithStyles
{
    public function __construct(private $report, private string $company, private string $period, private bool $monthly) {}

    public function query()
    {
        return $this->report;
    }

    public function headings(): array
    {
        return [[$this->company], ['Attendance Report'], [$this->period], ['Generated '.now()->toDateTimeString().' UTC'],
            array_merge($this->monthly
                ? ['Employee Code', 'Employee Name', 'Department', 'Position', 'Scheduled Days', 'Present Days', 'Absent Days', 'Leave Days', 'Late Days', 'Late Minutes', 'Early Departure Minutes', 'Confirmed Working Hours', 'Potential Overtime Hours', 'Unresolved Missing Clock-outs', 'Historical Missing Clock-outs', 'Provisional Working Hours']
                : ['Employee Code', 'Employee Name', 'Department', 'Position', 'Branch', 'Attendance Date', 'Clock In', 'Clock-Out Date and Time', 'Attendance Status', 'Clock-Out Method', 'Missing Clock-Out', 'Confirmed Working Hours', 'Provisional Working Hours', 'Late Minutes', 'Early Departure Minutes', 'Potential Overtime Hours'],
                $this->monthly ? [] : ['Clock-In Method'], ['Outside Clock-Ins'])];
    }

    public function map($row): array
    {
        $employee = $row->employee;
        $identity = [$employee->employee_code, $employee->user->name, $employee->department->name, $employee->position->name];
        $outsideClockIns = (int) $row->outside_attendance_count;
        if ($this->monthly) {
            return [...$identity, (int) $row->scheduled_days, (int) $row->present_days, (int) $row->absent_days, (int) $row->leave_days,
                (int) $row->late_days, (int) $row->late_minutes, (int) $row->early_leave_minutes, round($row->working_minutes / 60, 2),
                round($row->overtime_minutes / 60, 2), (int) $row->missing_clock_out_days,
                (int) $row->historical_missing_clock_out_days, round($row->provisional_working_minutes / 60, 2), $outsideClockIns];
        }
        $time = fn ($value) => $value?->setTimezone($row->timezone)->format('h:i A');
        $provisional = $row->clock_out_method === 'automatic';
        return [...$identity, $row->branch->name, $row->attendance_date, $time($row->clock_in_at),
            $row->clock_out_at?->setTimezone($provisional ? Attendance::CUTOFF_TIMEZONE : $row->timezone)->format('Y-m-d h:i A'),
            $row->missing_clock_out ? 'Missing Clock-Out' : ucfirst(str_replace('_', ' ', $row->status)),
            $row->clock_out_method, $row->missing_clock_out ? 'Yes' : 'No',
            !$provisional && $row->clock_out_at ? round($row->working_minutes / 60, 2) : null,
            $provisional && $row->scheduled_end_at ? round($row->working_minutes / 60, 2) : null,
            $row->late_minutes, $provisional ? null : $row->early_leave_minutes, round($row->overtime_minutes / 60, 2),
            $row->clock_in_method ? ucfirst($row->clock_in_method) : null, $outsideClockIns];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }

    public function columnWidths(): array
    {
        return array_fill_keys(range('A', $this->monthly ? 'Q' : 'R'), 25);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 16]], 5 => ['font' => ['bold' => true, 'color' => ['rgb' => '1D4ED8']]]];
    }
}
