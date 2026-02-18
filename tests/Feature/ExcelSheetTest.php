<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ExcelSheetTest extends TestCase
{
    public function test_it_creates_excel_with_custom_sheet_name(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->sheetName('Users')
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);

        $this->assertEquals(['Users'], $spreadsheet->getSheetNames());

        $sheet = $spreadsheet->getSheetByName('Users');
        $this->assertEquals('name', $sheet->getCell('A1')->getValue());
        $this->assertEquals('email', $sheet->getCell('B1')->getValue());
        $this->assertEquals('John', $sheet->getCell('A2')->getValue());
        $this->assertEquals('john@example.com', $sheet->getCell('B2')->getValue());

        unlink($path);
    }

    public function test_it_creates_excel_with_multiple_static_sheets(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com', 'is_active' => true]);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'is_active' => false]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::query(User::where('is_active', true))
            ->columns(['name', 'email'])
            ->sheetName('Active Users')
            ->addSheet(
                User::where('is_active', false),
                ['name', 'email'],
                'Inactive Users'
            )
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertContains('Active Users', $sheetNames);
        $this->assertContains('Inactive Users', $sheetNames);

        $activeSheet = $spreadsheet->getSheetByName('Active Users');
        $this->assertEquals('John', $activeSheet->getCell('A2')->getValue());
        $this->assertEquals(2, $activeSheet->getHighestRow()); // header + 1 active user

        $inactiveSheet = $spreadsheet->getSheetByName('Inactive Users');
        $this->assertEquals('Sara', $inactiveSheet->getCell('A2')->getValue());
        $this->assertEquals(2, $inactiveSheet->getHighestRow()); // header + 1 inactive user

        unlink($path);
    }
}
