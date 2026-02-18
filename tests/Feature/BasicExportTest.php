<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BasicExportTest extends TestCase
{
    public function test_it_can_create_exporter_from_model_class(): void
    {
        $exporter = EloquentExporter::for(User::class);

        $this->assertInstanceOf(EloquentExporter::class, $exporter);
    }

    public function test_it_exports_model_columns_to_csv(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('name,email', $content);
        $this->assertStringContainsString('John,john@example.com', $content);
        $this->assertStringContainsString('Sara,sara@example.com', $content);

        unlink($path);
    }

    public function test_it_exports_model_columns_to_excel(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('name', $sheet->getCell('A1')->getValue());
        $this->assertEquals('email', $sheet->getCell('B1')->getValue());
        $this->assertEquals('John', $sheet->getCell('A2')->getValue());
        $this->assertEquals('john@example.com', $sheet->getCell('B2')->getValue());
        $this->assertEquals('Sara', $sheet->getCell('A3')->getValue());
        $this->assertEquals(3, $sheet->getHighestRow());

        unlink($path);
    }

    public function test_it_includes_header_row_in_csv(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertEquals('name,email', $lines[0]);

        unlink($path);
    }

    public function test_it_exports_only_specified_columns(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com', 'is_active' => true]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns(['name'])
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('name', $content);
        $this->assertStringNotContainsString('email', $content);

        unlink($path);
    }

    public function test_it_handles_empty_results(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        $this->assertCount(1, $lines); // header only

        unlink($path);
    }

    public function test_it_handles_empty_results_in_excel(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('name', $sheet->getCell('A1')->getValue());
        $this->assertEquals('email', $sheet->getCell('B1')->getValue());
        $this->assertEquals(1, $sheet->getHighestRow()); // header only

        unlink($path);
    }
}
