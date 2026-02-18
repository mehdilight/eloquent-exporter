<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\Company;
use PhpMystic\EloquentExporter\Tests\Models\Department;
use PhpMystic\EloquentExporter\Tests\Models\Order;
use PhpMystic\EloquentExporter\Tests\Models\OrderItem;
use PhpMystic\EloquentExporter\Tests\Models\Product;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class ExpandRowsTest extends TestCase
{
    public function test_it_expands_has_many_into_separate_rows(): void
    {
        $customer = User::create(['name' => 'John', 'email' => 'john@example.com']);
        $keyboard = Product::create(['name' => 'Keyboard']);
        $mouse = Product::create(['name' => 'Mouse']);

        $order = Order::create(['customer_id' => $customer->id, 'total' => 139.97]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $keyboard->id, 'quantity' => 1, 'price' => 79.99]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $mouse->id, 'quantity' => 2, 'price' => 29.99]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Order::class)
            ->columns([
                'id' => 'Order #',
                'customer.name' => 'Customer',
                'items.product.name' => 'Product',
                'items.quantity' => 'Qty',
                'items.price' => 'Price',
            ])
            ->expandRows('items')
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        // header + 2 items
        $this->assertCount(3, $lines);
        $this->assertStringContainsString('Keyboard', $lines[1]);
        $this->assertStringContainsString('Mouse', $lines[2]);

        unlink($path);
    }

    public function test_it_repeats_parent_columns_for_each_expanded_row(): void
    {
        $customer = User::create(['name' => 'John', 'email' => 'john@example.com']);
        $keyboard = Product::create(['name' => 'Keyboard']);
        $mouse = Product::create(['name' => 'Mouse']);

        $order = Order::create(['customer_id' => $customer->id]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $keyboard->id, 'quantity' => 1, 'price' => 79.99]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $mouse->id, 'quantity' => 2, 'price' => 29.99]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Order::class)
            ->columns([
                'id' => 'Order #',
                'customer.name' => 'Customer',
                'items.product.name' => 'Product',
            ])
            ->expandRows('items')
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        // Both rows should contain the order id and customer name
        $this->assertStringContainsString('John', $lines[1]);
        $this->assertStringContainsString('John', $lines[2]);

        unlink($path);
    }

    public function test_it_expands_nested_has_many(): void
    {
        $company = Company::create(['name' => 'Acme']);

        $engineering = Department::create(['name' => 'Engineering', 'company_id' => $company->id]);
        User::create(['name' => 'John', 'email' => 'john@acme.com', 'department_id' => $engineering->id]);
        User::create(['name' => 'Sara', 'email' => 'sara@acme.com', 'department_id' => $engineering->id]);

        $marketing = Department::create(['name' => 'Marketing', 'company_id' => $company->id]);
        User::create(['name' => 'Bob', 'email' => 'bob@acme.com', 'department_id' => $marketing->id]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Company::class)
            ->columns([
                'name' => 'Company',
                'departments.name' => 'Department',
                'departments.employees.name' => 'Employee',
                'departments.employees.email' => 'Email',
            ])
            ->expandRows('departments.employees')
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        // header + 3 employees
        $this->assertCount(4, $lines);
        $this->assertStringContainsString('Engineering', $lines[1]);
        $this->assertStringContainsString('John', $lines[1]);
        $this->assertStringContainsString('Engineering', $lines[2]);
        $this->assertStringContainsString('Sara', $lines[2]);
        $this->assertStringContainsString('Marketing', $lines[3]);
        $this->assertStringContainsString('Bob', $lines[3]);

        unlink($path);
    }

    public function test_it_handles_expand_rows_with_empty_relationship(): void
    {
        $customer = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Order::create(['customer_id' => $customer->id]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(Order::class)
            ->columns([
                'id' => 'Order #',
                'items.product.name' => 'Product',
            ])
            ->expandRows('items')
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        // header only, no items to expand
        $this->assertCount(1, $lines);

        unlink($path);
    }
}
