<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class ChunkTest extends TestCase
{
    public function test_it_exports_with_chunking(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            User::create(['name' => "User $i", 'email' => "user$i@example.com"]);
        }

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->chunk(10)
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        // header + 25 users
        $this->assertCount(26, $lines);

        unlink($path);
    }

    public function test_chunking_produces_same_result_as_non_chunked(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            User::create(['name' => "User $i", 'email' => "user$i@example.com"]);
        }

        $pathChunked = tempnam(sys_get_temp_dir(), 'csv');
        $pathNormal = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->chunk(5)
            ->toCsv($pathChunked);

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->toCsv($pathNormal);

        $this->assertEquals(
            file_get_contents($pathNormal),
            file_get_contents($pathChunked)
        );

        unlink($pathChunked);
        unlink($pathNormal);
    }
}
