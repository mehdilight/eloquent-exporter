<?php

namespace PhpMystic\EloquentExporter\Tests\Feature;

use PhpMystic\EloquentExporter\EloquentExporter;
use PhpMystic\EloquentExporter\Tests\Models\Department;
use PhpMystic\EloquentExporter\Tests\Models\Post;
use PhpMystic\EloquentExporter\Tests\Models\User;
use PhpMystic\EloquentExporter\Tests\TestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DynamicSheetsTest extends TestCase
{
    public function test_it_creates_one_sheet_per_record(): void
    {
        $john = User::create(['name' => 'John Doe', 'email' => 'john@example.com']);
        Post::create(['user_id' => $john->id, 'title' => 'Getting Started', 'status' => 'published', 'views' => 1420]);
        Post::create(['user_id' => $john->id, 'title' => 'Advanced Tips', 'status' => 'draft', 'views' => 0]);

        $sara = User::create(['name' => 'Sara Smith', 'email' => 'sara@example.com']);
        Post::create(['user_id' => $sara->id, 'title' => 'My First Post', 'status' => 'published', 'views' => 530]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->sheetPerRecord('name')
            ->columns([
                'posts.title' => 'Title',
                'posts.status' => 'Status',
                'posts.views' => 'Views',
            ])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertContains('John Doe', $sheetNames);
        $this->assertContains('Sara Smith', $sheetNames);

        $johnSheet = $spreadsheet->getSheetByName('John Doe');
        $this->assertEquals('Title', $johnSheet->getCell('A1')->getValue());
        $this->assertEquals(3, $johnSheet->getHighestRow()); // header + 2 posts

        $saraSheet = $spreadsheet->getSheetByName('Sara Smith');
        $this->assertEquals(2, $saraSheet->getHighestRow()); // header + 1 post

        unlink($path);
    }

    public function test_it_creates_sheets_with_callback_name(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Post::create(['user_id' => $john->id, 'title' => 'Post 1', 'status' => 'published']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->sheetPerRecord(fn (User $user) => $user->name . ' (' . $user->email . ')')
            ->columns([
                'posts.title' => 'Title',
                'posts.status' => 'Status',
            ])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);

        $this->assertContains('John (john@example.com)', $spreadsheet->getSheetNames());

        unlink($path);
    }

    public function test_it_creates_sheets_per_department_with_employees(): void
    {
        $engineering = Department::create(['name' => 'Engineering']);
        User::create(['name' => 'John', 'email' => 'john@acme.com', 'department_id' => $engineering->id]);
        User::create(['name' => 'Sara', 'email' => 'sara@acme.com', 'department_id' => $engineering->id]);

        $marketing = Department::create(['name' => 'Marketing']);
        User::create(['name' => 'Bob', 'email' => 'bob@acme.com', 'department_id' => $marketing->id]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(Department::class)
            ->sheetPerRecord('name')
            ->columns([
                'employees.name' => 'Name',
                'employees.email' => 'Email',
            ])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);

        $engSheet = $spreadsheet->getSheetByName('Engineering');
        $this->assertNotNull($engSheet);
        $this->assertEquals(3, $engSheet->getHighestRow()); // header + 2 employees

        $mktSheet = $spreadsheet->getSheetByName('Marketing');
        $this->assertNotNull($mktSheet);
        $this->assertEquals(2, $mktSheet->getHighestRow()); // header + 1 employee
        $this->assertEquals('Bob', $mktSheet->getCell('A2')->getValue());

        unlink($path);
    }

    public function test_it_scopes_dynamic_sheets_with_query(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com', 'role' => 'author']);
        Post::create(['user_id' => $john->id, 'title' => 'Post 1', 'status' => 'published']);

        $sara = User::create(['name' => 'Sara', 'email' => 'sara@example.com', 'role' => 'reader']);
        Post::create(['user_id' => $sara->id, 'title' => 'Post 2', 'status' => 'draft']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::query(User::where('role', 'author'))
            ->sheetPerRecord('name')
            ->columns([
                'posts.title' => 'Title',
                'posts.status' => 'Status',
            ])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertContains('John', $sheetNames);
        $this->assertNotContains('Sara', $sheetNames);

        unlink($path);
    }

    public function test_it_includes_sheet_meta_from_parent_record(): void
    {
        $engineering = Department::create(['name' => 'Engineering']);
        $john = User::create([
            'name' => 'John',
            'email' => 'john@example.com',
            'department_id' => $engineering->id,
        ]);
        Post::create(['user_id' => $john->id, 'title' => 'Post 1', 'status' => 'published']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->sheetPerRecord('name')
            ->sheetMeta([
                'email' => 'Email',
                'department.name' => 'Department',
            ])
            ->columns([
                'posts.title' => 'Title',
                'posts.status' => 'Status',
            ])
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName('John');
        $this->assertNotNull($sheet);

        // Meta rows should appear before the data table
        $this->assertEquals('Email', $sheet->getCell('A1')->getValue());
        $this->assertEquals('john@example.com', $sheet->getCell('B1')->getValue());
        $this->assertEquals('Department', $sheet->getCell('A2')->getValue());
        $this->assertEquals('Engineering', $sheet->getCell('B2')->getValue());

        unlink($path);
    }

    public function test_it_combines_static_summary_and_dynamic_sheets(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Post::create(['user_id' => $john->id, 'title' => 'Post 1', 'status' => 'published']);
        Post::create(['user_id' => $john->id, 'title' => 'Post 2', 'status' => 'draft']);

        $sara = User::create(['name' => 'Sara', 'email' => 'sara@example.com']);
        Post::create(['user_id' => $sara->id, 'title' => 'Post 3', 'status' => 'published']);

        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';

        EloquentExporter::for(User::class)
            ->columns(['name', 'email'])
            ->sheetName('Summary')
            ->addDynamicSheets(
                User::has('posts'),
                fn (User $user) => $user->name,
                ['posts.title' => 'Title', 'posts.status' => 'Status']
            )
            ->toExcel($path);

        $spreadsheet = IOFactory::load($path);
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertContains('Summary', $sheetNames);
        $this->assertContains('John', $sheetNames);
        $this->assertContains('Sara', $sheetNames);

        // Summary sheet should have all users
        $summary = $spreadsheet->getSheetByName('Summary');
        $this->assertEquals(3, $summary->getHighestRow()); // header + 2 users

        // John's sheet should have 2 posts
        $johnSheet = $spreadsheet->getSheetByName('John');
        $this->assertEquals(3, $johnSheet->getHighestRow()); // header + 2 posts

        // Sara's sheet should have 1 post
        $saraSheet = $spreadsheet->getSheetByName('Sara');
        $this->assertEquals(2, $saraSheet->getHighestRow()); // header + 1 post

        unlink($path);
    }

    public function test_it_downloads_dynamic_sheets(): void
    {
        $john = User::create(['name' => 'John', 'email' => 'john@example.com']);
        Post::create(['user_id' => $john->id, 'title' => 'Post 1', 'status' => 'published']);

        $response = EloquentExporter::for(User::class)
            ->sheetPerRecord('name')
            ->columns([
                'posts.title' => 'Title',
                'posts.status' => 'Status',
            ])
            ->download('user-posts.xlsx');

        $this->assertNotNull($response);
    }
}
