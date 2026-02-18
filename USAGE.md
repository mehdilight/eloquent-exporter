# Eloquent Exporter - Usage

## Installation

```bash
composer require phpmystic/eloquent-exporter
```

## Basic Usage

```php
use PhpMystic\EloquentExporter\EloquentExporter;

// CSV
EloquentExporter::for(User::class)
    ->columns(['name', 'email', 'created_at'])
    ->toCsv('users.csv');

// Excel
EloquentExporter::for(User::class)
    ->columns(['name', 'email', 'created_at'])
    ->toExcel('users.xlsx');
```

## Selecting Columns with Custom Headers

```php
EloquentExporter::for(User::class)
    ->columns([
        'name' => 'Full Name',
        'email' => 'Email Address',
        'created_at' => 'Registered At',
    ])
    ->toCsv('users.csv');
```

## From a Query

```php
EloquentExporter::query(User::where('is_active', true)->orderBy('name'))
    ->columns(['name', 'email'])
    ->toExcel('active-users.xlsx');
```

## Relationships

### BelongsTo / HasOne (Dot Notation)

Access nested attributes using dot notation. Relations are eager-loaded automatically.

```php
// User belongsTo Department, Department belongsTo Manager
EloquentExporter::for(User::class)
    ->columns([
        'name',
        'email',
        'department.name' => 'Department',
        'department.manager.name' => 'Manager',
    ])
    ->toCsv('users.csv');
```

| Name | Email | Department | Manager |
|------|-------|------------|---------|
| John | john@example.com | Engineering | Jane |
| Sara | sara@example.com | Marketing | Bob |

### HasMany (Comma-Separated)

HasMany relationships are joined into a single cell by default.

```php
// User hasMany Roles
EloquentExporter::for(User::class)
    ->columns([
        'name',
        'email',
        'roles.name' => 'Roles',
    ])
    ->toCsv('users.csv');
```

| Name | Email | Roles |
|------|-------|-------|
| John | john@example.com | Admin, Editor |
| Sara | sara@example.com | Viewer |

### Custom HasMany Separator

```php
EloquentExporter::for(User::class)
    ->columns([
        'name',
        'tags.label' => 'Tags',
    ])
    ->separator('tags.label', ' | ')
    ->toCsv('users.csv');
```

| Name | Tags |
|------|------|
| John | PHP \| Laravel \| Vue |

### HasMany as Rows (One Row per Related Record)

Flatten hasMany relationships so each related record becomes its own row.

```php
// Order hasMany OrderItems
EloquentExporter::for(Order::class)
    ->columns([
        'id' => 'Order #',
        'customer.name' => 'Customer',
        'items.product.name' => 'Product',
        'items.quantity' => 'Qty',
        'items.price' => 'Price',
    ])
    ->expandRows('items')
    ->toExcel('orders.xlsx');
```

| Order # | Customer | Product | Qty | Price |
|---------|----------|---------|-----|-------|
| 1001 | John | Keyboard | 1 | 79.99 |
| 1001 | John | Mouse | 2 | 29.99 |
| 1002 | Sara | Monitor | 1 | 399.99 |

### Nested HasMany

```php
// Company hasMany Departments, Department hasMany Employees
EloquentExporter::for(Company::class)
    ->columns([
        'name' => 'Company',
        'departments.name' => 'Department',
        'departments.employees.name' => 'Employee',
        'departments.employees.email' => 'Email',
    ])
    ->expandRows('departments.employees')
    ->toCsv('company-roster.csv');
```

| Company | Department | Employee | Email |
|---------|------------|----------|-------|
| Acme | Engineering | John | john@acme.com |
| Acme | Engineering | Sara | sara@acme.com |
| Acme | Marketing | Bob | bob@acme.com |

### BelongsToMany (Pivot Data)

```php
// User belongsToMany Projects (with pivot: role, joined_at)
EloquentExporter::for(User::class)
    ->columns([
        'name',
        'projects.name' => 'Project',
        'projects.pivot.role' => 'Role',
        'projects.pivot.joined_at' => 'Joined',
    ])
    ->expandRows('projects')
    ->toExcel('team.xlsx');
```

| Name | Project | Role | Joined |
|------|---------|------|--------|
| John | Website Redesign | Lead | 2024-01-15 |
| John | Mobile App | Developer | 2024-03-01 |
| Sara | Mobile App | Designer | 2024-02-10 |

## Download Response

```php
// In a controller
public function exportCsv()
{
    return EloquentExporter::for(User::class)
        ->columns(['name', 'email', 'created_at'])
        ->download('users.csv');
}

public function exportExcel()
{
    return EloquentExporter::for(User::class)
        ->columns(['name', 'email', 'created_at'])
        ->download('users.xlsx');
}
```

The format is auto-detected from the file extension (`.csv` or `.xlsx`).

## Using the Trait

```php
use PhpMystic\EloquentExporter\Exportable;

class User extends Model
{
    use Exportable;
}
```

```php
User::exporter()
    ->columns(['name', 'email'])
    ->toCsv('users.csv');

User::where('is_active', true)
    ->exporter()
    ->columns(['name', 'email'])
    ->download('active-users.xlsx');
```

## Formatting Values

```php
EloquentExporter::for(Order::class)
    ->columns([
        'id' => 'Order #',
        'total' => 'Total',
        'created_at' => 'Date',
    ])
    ->format('total', fn ($value) => number_format($value, 2) . ' USD')
    ->format('created_at', fn ($value) => $value->format('Y-m-d'))
    ->toExcel('orders.xlsx');
```

## Chunking (Large Datasets)

```php
EloquentExporter::for(User::class)
    ->columns(['name', 'email'])
    ->chunk(1000)
    ->toCsv('all-users.csv');
```

## Excel-Specific Features

### Sheet Name

```php
EloquentExporter::for(User::class)
    ->columns(['name', 'email'])
    ->sheetName('Users')
    ->toExcel('users.xlsx');
```

### Multiple Sheets

```php
EloquentExporter::for(User::class)
    ->columns(['name', 'email'])
    ->sheetName('Active Users')
    ->addSheet(
        User::where('is_active', false),
        ['name', 'email'],
        'Inactive Users'
    )
    ->toExcel('users.xlsx');
```
