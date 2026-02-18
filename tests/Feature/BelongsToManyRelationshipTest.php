<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\Project;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class BelongsToManyRelationshipTest extends TestCase
{
    public function test_it_exports_belongs_to_many_with_expand_rows(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com']);
        $sara = User::create(['name' => 'Sara', 'email' => 'sara@example.com']);

        $website = Project::create(['name' => 'Website Redesign']);
        $mobile = Project::create(['name' => 'Mobile App']);

        $john->projects()->attach($website, ['role' => 'Lead', 'joined_at' => '2024-01-15']);
        $john->projects()->attach($mobile, ['role' => 'Developer', 'joined_at' => '2024-03-01']);
        $sara->projects()->attach($mobile, ['role' => 'Designer', 'joined_at' => '2024-02-10']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'projects.name' => 'Project',
                'projects.pivot.role' => 'Role',
                'projects.pivot.joined_at' => 'Joined',
            ])
            ->expandRows('projects')
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        // header + 3 rows (John has 2, Sara has 1)
        $this->assertCount(4, $lines);
        $this->assertStringContainsString('Website Redesign', $lines[1]);
        $this->assertStringContainsString('Lead', $lines[1]);
        $this->assertStringContainsString('Mobile App', $lines[2]);
        $this->assertStringContainsString('Developer', $lines[2]);
        $this->assertStringContainsString('Designer', $lines[3]);

        unlink($path);
    }

    public function test_it_joins_belongs_to_many_as_comma_separated_by_default(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com']);

        $website = Project::create(['name' => 'Website Redesign']);
        $mobile = Project::create(['name' => 'Mobile App']);

        $john->projects()->attach($website, ['role' => 'Lead', 'joined_at' => '2024-01-15']);
        $john->projects()->attach($mobile, ['role' => 'Developer', 'joined_at' => '2024-03-01']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'projects.name' => 'Projects',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        $this->assertCount(2, $lines); // header + 1 user row
        $this->assertStringContainsString('Website Redesign', $lines[1]);
        $this->assertStringContainsString('Mobile App', $lines[1]);

        unlink($path);
    }
}
