<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;

class QueryExportTest extends TestCase
{
    public function test_it_exports_from_a_query_builder(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com', 'is_active' => true]);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'is_active' => false]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::query(User::where('is_active', true))
            ->columns(['name', 'email'])
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('John', $content);
        $this->assertStringNotContainsString('Sara', $content);

        unlink($path);
    }

    public function test_it_respects_query_ordering(): void
    {
        User::create(['name' => 'Zara', 'email' => 'zara@example.com', 'is_active' => true]);
        User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'is_active' => true]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::query(User::orderBy('name'))
            ->columns(['name', 'email'])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertStringContainsString('Anna', $lines[1]);
        $this->assertStringContainsString('Zara', $lines[2]);

        unlink($path);
    }

    public function test_it_exports_query_to_excel(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com', 'is_active' => true]);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'is_active' => false]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::query(User::where('is_active', true)->orderBy('name'))
            ->columns(['name', 'email'])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('John', $sheet->getCell('A2')->getValue());
        $this->assertEquals(2, $sheet->getHighestRow()); // header + 1 active user only

        unlink($path);
    }
}
