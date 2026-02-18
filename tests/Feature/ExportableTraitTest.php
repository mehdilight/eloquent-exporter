<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class ExportableTraitTest extends TestCase
{
    public function test_it_creates_exporter_from_model_using_trait(): void
    {
        $exporter = User::exporter();

        $this->assertInstanceOf(EloquentExporter::class, $exporter);
    }

    public function test_it_exports_via_trait(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        User::exporter()
            ->columns(['name', 'email'])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        $this->assertCount(3, $lines); // header + 2 users

        unlink($path);
    }

    public function test_it_creates_exporter_from_query_builder_using_trait(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com', 'is_active' => true]);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'is_active' => false]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        User::where('is_active', true)
            ->exporter()
            ->columns(['name', 'email'])
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('John', $content);
        $this->assertStringNotContainsString('Sara', $content);

        unlink($path);
    }

    public function test_it_returns_download_response_via_trait(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $response = User::where('is_active', true)
            ->exporter()
            ->columns(['name', 'email'])
            ->download('active-users.csv');

        $this->assertNotNull($response);
    }
}
