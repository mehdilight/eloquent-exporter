<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\Role;
use PhpMystic\EloquentExporter\Tests\Models\Tag;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;

class HasManyRelationshipTest extends TestCase
{
    public function test_it_joins_has_many_values_with_comma_by_default(): void
    {
        $user = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Role::create(['user_id' => $user->id, 'name' => 'Admin']);
        Role::create(['user_id' => $user->id, 'name' => 'Editor']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'roles.name' => 'Roles',
            ])
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('Admin', $content);
        $this->assertStringContainsString('Editor', $content);

        unlink($path);
    }

    public function test_it_uses_custom_separator_for_has_many(): void
    {
        $user = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Tag::create(['user_id' => $user->id, 'label' => 'PHP']);
        Tag::create(['user_id' => $user->id, 'label' => 'Laravel']);
        Tag::create(['user_id' => $user->id, 'label' => 'Vue']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'tags.label' => 'Tags',
            ])
            ->separator('tags.label', ' | ')
            ->toCsv($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('PHP | Laravel | Vue', $content);

        unlink($path);
    }

    public function test_it_handles_empty_has_many_relationship(): void
    {
        User::create(['name' => 'John', 'email' => 'john@example.com']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'roles.name' => 'Roles',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertCount(2, $lines);

        unlink($path);
    }

    public function test_it_handles_multiple_users_with_different_roles(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Role::create(['user_id' => $john->id, 'name' => 'Admin']);
        Role::create(['user_id' => $john->id, 'name' => 'Editor']);

        $sara = User::create(['name' => 'Sara', 'email' => 'sara@example.com']);
        Role::create(['user_id' => $sara->id, 'name' => 'Viewer']);

        $path = tempnam(sys_get_temp_dir(), 'csv');

        EloquentExporter::for(User::class)
            ->columns([
                'name',
                'roles.name' => 'Roles',
            ])
            ->toCsv($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        $this->assertCount(3, $lines); // header + 2 users

        unlink($path);
    }
}
