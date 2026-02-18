<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class DownloadResponseTest extends TestCase
{
    public function test_it_returns_download_response_for_csv(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $response = EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->download('users.csv');

        $this->assertTrue(
            $response instanceof BinaryFileResponse || $response instanceof StreamedResponse,
            'CSV download should return a BinaryFileResponse or StreamedResponse'
        );
    }

    public function test_it_returns_download_response_for_excel(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $response = EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->download('users.xlsx');

        $this->assertTrue(
            $response instanceof BinaryFileResponse || $response instanceof StreamedResponse,
            'Excel download should return a BinaryFileResponse or StreamedResponse'
        );
    }

    public function test_it_auto_detects_csv_format_from_extension(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $response = EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->download('users.csv');

        $contentType = $response->headers->get('Content-Type', '');

        $this->assertTrue(
            str_contains($contentType, 'csv') || str_contains($contentType, 'text/plain'),
            "Expected CSV content type, got: $contentType"
        );
    }

    public function test_it_auto_detects_excel_format_from_extension(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $response = EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->download('users.xlsx');

        $contentType = $response->headers->get('Content-Type', '');

        $this->assertTrue(
            str_contains($contentType, 'spreadsheet') || str_contains($contentType, 'excel') || str_contains($contentType, 'octet-stream'),
            "Expected Excel content type, got: $contentType"
        );
    }

    public function test_it_sets_correct_filename_in_content_disposition(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $response = EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->download('my-export.csv');

        $disposition = $response->headers->get('Content-Disposition', '');

        $this->assertStringContainsString('my-export.csv', $disposition);
    }
}
