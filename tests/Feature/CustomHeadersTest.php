<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class CustomHeadersTest extends TestCase
{
    public function test_it_uses_custom_header_names_in_csv(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name' => 'Full Name',
                'email' => 'Email Address',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertEquals('Full Name,Email Address', $lines[0]);
        $this->assertStringContainsString('John', $lines[1]);

        unlink($path);
    }

    public function test_it_uses_column_name_as_header_when_not_specified(): void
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

    public function test_it_supports_mixed_custom_and_default_headers(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'email' => 'Email Address',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertEquals('name,Email Address', $lines[0]);

        unlink($path);
    }
}
