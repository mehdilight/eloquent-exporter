<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\Order;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class FormatTest extends TestCase
{
    public function test_it_formats_column_values_with_callback(): void
    {
        $customer = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Order::create(['customer_id' => $customer->id, 'total' => 99.9, 'status' => 'paid']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Order::class)
            ->columns([
                'total' => 'Total',
            ])
            ->format('total', fn ($value) => number_format($value, 2) . ' USD')
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('99.90 USD', $content);

        unlink($path);
    }

    public function test_it_formats_multiple_columns(): void
    {
        $customer = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Order::create([
            'customer_id' => $customer->id,
            'total' => 99.9,
            'status' => 'paid',
            'created_at' => '2024-06-15 10:30:00',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Order::class)
            ->columns([
                'total' => 'Total',
                'created_at' => 'Date',
            ])
            ->format('total', fn ($value) => '$' . number_format($value, 2))
            ->format('created_at', fn ($value) => $value->format('Y-m-d'))
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('$99.90', $content);
        $this->assertStringContainsString('2024-06-15', $content);

        unlink($path);
    }

    public function test_it_applies_format_to_null_values(): void
    {
        $customer = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Order::create(['customer_id' => $customer->id, 'total' => 0, 'status' => 'pending']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Order::class)
            ->columns([
                'total' => 'Total',
            ])
            ->format('total', fn ($value) => $value == 0 ? 'Free' : '$' . $value)
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('Free', $content);

        unlink($path);
    }
}
