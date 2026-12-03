<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExcelValueBindingTest extends TestCase
{
    public function test_untrusted_text_is_bound_as_a_string(): void
    {
        if (!class_exists(\Maatwebsite\Excel\Excel::class)) {
            $this->markTestSkipped('Laravel Excel is unavailable in this installation.');
        }
        $export = new \App\Exports\AttendanceExport(null, 'CARE', 'Example period', false);
        $sheet = (new \PhpOffice\PhpSpreadsheet\Spreadsheet)->getActiveSheet();
        $cell = $sheet->getCell('A1');
        $export->bindValue($cell, '=1+1');
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $cell->getDataType());
        $this->assertSame('=1+1', $cell->getValue());
    }
}
