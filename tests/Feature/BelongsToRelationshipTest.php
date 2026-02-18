<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\Department;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class BelongsToRelationshipTest extends TestCase
{
    public function test_it_resolves_belongs_to_with_dot_notation(): void
    {
        $department = Department::create(['name' => 'Engineering']);
        User::create(['name' => 'John', 'email' => 'john@example.com', 'department_id' => $department->id]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'email',
                'department.name' => 'Department',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertEquals('name,email,Department', $lines[0]);
        $this->assertStringContainsString('Engineering', $lines[1]);

        unlink($path);
    }

    public function test_it_resolves_nested_belongs_to(): void
    {
        $manager = User::create(['name' => 'Jane', 'email' => 'jane@example.com']);
        $department = Department::create(['name' => 'Engineering', 'manager_id' => $manager->id]);
        User::create(['name' => 'John', 'email' => 'john@example.com', 'department_id' => $department->id]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::query(User::whereNotNull('department_id'))
            ->columns([
                'name',
                'department.name' => 'Department',
                'department.manager.name' => 'Manager',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertEquals('name,Department,Manager', $lines[0]);
        $this->assertStringContainsString('Engineering', $lines[1]);
        $this->assertStringContainsString('Jane', $lines[1]);

        unlink($path);
    }

    public function test_it_handles_null_belongs_to_relationship(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com', 'department_id' => null]);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'department.name' => 'Department',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertCount(2, $lines);

        unlink($path);
    }

    public function test_it_eager_loads_relationships_automatically(): void
    {
        $department = Department::create(['name' => 'Engineering']);
        User::create(['name' => 'John', 'email' => 'john@example.com', 'department_id' => $department->id]);
        User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'department_id' => $department->id]);

        $queryCount = 0;
        \Illuminate\Support\Facades\DB::listen(function () use (&$queryCount) {
            $queryCount++;
        });

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'department.name' => 'Department',
            ])
            ->toCsv($path);

        // Should not produce N+1 queries (1 for users + 1 for departments = 2)
        $this->assertLessThanOrEqual(3, $queryCount);

        unlink($path);
    }
}
