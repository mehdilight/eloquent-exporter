# Eloquent Exporter - Advanced Usage

## Dynamic Sheets (One Sheet per Record)

Generate a sheet for each record, with related data as rows.

### User Posts

Each user gets their own sheet, containing their posts.

```php
EloquentExporter::for(User::class)
    ->sheetPerRecord('name') // sheet named after each user's name
    ->columns([
        'posts.title' => 'Title',
        'posts.status' => 'Status',
        'posts.views' => 'Views',
        'posts.published_at' => 'Published',
    ])
    ->toExcel('user-posts.xlsx');
```

Generates:

```
Sheet "John Doe":
| Title              | Status    | Views | Published  |
|--------------------|-----------|-------|------------|
| Getting Started    | published | 1420  | 2024-01-10 |
| Advanced Tips      | draft     | 0     | —          |

Sheet "Sara Smith":
| Title              | Status    | Views | Published  |
|--------------------|-----------|-------|------------|
| My First Post      | published | 530   | 2024-02-15 |
| Design Patterns    | published | 890   | 2024-03-01 |
| Draft Ideas        | draft     | 0     | —          |
```

### Scoped Query

```php
EloquentExporter::query(User::where('role', 'author')->orderBy('name'))
    ->sheetPerRecord('name')
    ->columns([
        'posts.title' => 'Title',
        'posts.category.name' => 'Category',
        'posts.comments_count' => 'Comments',
    ])
    ->toExcel('authors-posts.xlsx');
```

### Custom Sheet Name via Callback

```php
EloquentExporter::for(User::class)
    ->sheetPerRecord(fn (User $user) => $user->name . ' (' . $user->email . ')')
    ->columns([
        'posts.title' => 'Title',
        'posts.status' => 'Status',
    ])
    ->toExcel('user-posts.xlsx');
```

Generates sheets named: `"John Doe (john@example.com)"`, `"Sara Smith (sara@example.com)"`, etc.

### Department Employees

Each department as a sheet, employees as rows.

```php
EloquentExporter::for(Department::class)
    ->sheetPerRecord('name')
    ->columns([
        'employees.name' => 'Name',
        'employees.email' => 'Email',
        'employees.position' => 'Position',
        'employees.hired_at' => 'Hired',
    ])
    ->format('employees.hired_at', fn ($value) => $value->format('Y-m-d'))
    ->toExcel('departments.xlsx');
```

```
Sheet "Engineering":
| Name | Email            | Position        | Hired      |
|------|------------------|-----------------|------------|
| John | john@acme.com    | Senior Dev      | 2021-03-15 |
| Sara | sara@acme.com    | Junior Dev      | 2023-06-01 |

Sheet "Marketing":
| Name | Email            | Position        | Hired      |
|------|------------------|-----------------|------------|
| Bob  | bob@acme.com     | Marketing Lead  | 2020-11-20 |
```

### Orders per Customer

```php
EloquentExporter::for(Customer::class)
    ->sheetPerRecord('company_name')
    ->columns([
        'orders.id' => 'Order #',
        'orders.total' => 'Total',
        'orders.status' => 'Status',
        'orders.created_at' => 'Date',
    ])
    ->format('orders.total', fn ($value) => '$' . number_format($value, 2))
    ->format('orders.created_at', fn ($value) => $value->format('M d, Y'))
    ->toExcel('customer-orders.xlsx');
```

### Include Parent Columns in Each Sheet

Add columns from the parent record as a header row or as repeated columns.

```php
EloquentExporter::for(User::class)
    ->sheetPerRecord('name')
    ->sheetMeta([
        'email' => 'Email',
        'department.name' => 'Department',
        'created_at' => 'Member Since',
    ])
    ->columns([
        'posts.title' => 'Title',
        'posts.status' => 'Status',
    ])
    ->toExcel('user-posts.xlsx');
```

```
Sheet "John Doe":
Email: john@example.com
Department: Engineering
Member Since: 2021-03-15

| Title              | Status    |
|--------------------|-----------|
| Getting Started    | published |
| Advanced Tips      | draft     |
```

### Combining Static and Dynamic Sheets

```php
EloquentExporter::for(User::class)
    ->columns(['name', 'email', 'posts_count' => 'Total Posts'])
    ->sheetName('Summary')
    ->addDynamicSheets(
        User::has('posts'),
        fn (User $user) => $user->name,
        ['posts.title' => 'Title', 'posts.status' => 'Status']
    )
    ->toExcel('full-report.xlsx');
```

```
Sheet "Summary":
| Name      | Email              | Total Posts |
|-----------|--------------------|-------------|
| John Doe  | john@example.com   | 2           |
| Sara Smith| sara@example.com   | 3           |

Sheet "John Doe":
| Title              | Status    |
|--------------------|-----------|
| Getting Started    | published |
| Advanced Tips      | draft     |

Sheet "Sara Smith":
| Title              | Status    |
|--------------------|-----------|
| My First Post      | published |
| Design Patterns    | published |
| Draft Ideas        | draft     |
```

### Download Dynamic Sheets

```php
// In a controller
public function exportUserPosts()
{
    return EloquentExporter::for(User::class)
        ->sheetPerRecord('name')
        ->columns([
            'posts.title' => 'Title',
            'posts.status' => 'Status',
        ])
        ->download('user-posts.xlsx');
}
```
