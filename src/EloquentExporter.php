<?php

namespace PhpMystic\EloquentExporter;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EloquentExporter
{
    protected Builder $query;
    protected string $modelClass;
    protected array $columns = [];
    protected array $formatters = [];
    protected array $separators = [];
    protected ?string $expandRelation = null;
    protected ?int $chunkSize = null;
    protected ?string $sheetNameValue = null;
    protected array $additionalSheets = [];
    protected string|Closure|null $sheetPerRecordKey = null;
    protected array $sheetMetaColumns = [];
    protected array $dynamicSheets = [];

    public static function for(string $modelClass): static
    {
        $instance = new static();
        $instance->modelClass = $modelClass;
        $instance->query = $modelClass::query();

        return $instance;
    }

    public static function query(Builder $query): static
    {
        $instance = new static();
        $instance->query = $query;
        $instance->modelClass = get_class($query->getModel());

        return $instance;
    }

    public function columns(array $columns): static
    {
        $this->columns = $columns;

        return $this;
    }

    public function format(string $column, Closure $formatter): static
    {
        $this->formatters[$column] = $formatter;

        return $this;
    }

    public function separator(string $column, string $separator): static
    {
        $this->separators[$column] = $separator;

        return $this;
    }

    public function expandRows(string $relation): static
    {
        $this->expandRelation = $relation;

        return $this;
    }

    public function chunk(int $size): static
    {
        $this->chunkSize = $size;

        return $this;
    }

    public function sheetName(string $name): static
    {
        $this->sheetNameValue = $name;

        return $this;
    }

    public function addSheet(Builder $query, array $columns, string $sheetName): static
    {
        $this->additionalSheets[] = [
            'query' => $query,
            'columns' => $columns,
            'name' => $sheetName,
        ];

        return $this;
    }

    public function sheetPerRecord(string|Closure $key): static
    {
        $this->sheetPerRecordKey = $key;

        return $this;
    }

    public function sheetMeta(array $columns): static
    {
        $this->sheetMetaColumns = $columns;

        return $this;
    }

    public function addDynamicSheets(Builder $query, Closure $nameCallback, array $columns): static
    {
        $this->dynamicSheets[] = [
            'query' => $query,
            'nameCallback' => $nameCallback,
            'columns' => $columns,
        ];

        return $this;
    }

    // ── Output methods ──

    public function toCsv(string $path): void
    {
        $handle = fopen($path, 'w');

        $headers = $this->getHeaders();
        $this->writeCsvLine($handle, $headers);

        $this->processRows(function (array $row) use ($handle) {
            $this->writeCsvLine($handle, $row);
        });

        fclose($handle);
    }

    protected function writeCsvLine($handle, array $fields): void
    {
        $line = implode(',', array_map(function ($field) {
            if (str_contains($field, ',') || str_contains($field, '"') || str_contains($field, "\n") || str_contains($field, "\r")) {
                return '"' . str_replace('"', '""', $field) . '"';
            }
            return $field;
        }, $fields));
        fwrite($handle, $line . "\n");
    }

    public function toExcel(string $path): void
    {
        if ($this->sheetPerRecordKey !== null) {
            $this->writeSheetPerRecord($path);
            return;
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $sheetName = $this->sheetNameValue ?? 'Sheet1';
        $this->writeSheet($spreadsheet, $sheetName, $this->query, $this->columns);

        foreach ($this->additionalSheets as $sheetConfig) {
            $this->writeSheet($spreadsheet, $sheetConfig['name'], $sheetConfig['query'], $sheetConfig['columns']);
        }

        foreach ($this->dynamicSheets as $dynamicConfig) {
            $records = $dynamicConfig['query']->get();
            foreach ($records as $record) {
                $name = ($dynamicConfig['nameCallback'])($record);
                $this->writeDynamicRecordSheet($spreadsheet, $name, $record, $dynamicConfig['columns']);
            }
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($path);
    }

    public function download(string $filename): BinaryFileResponse
    {
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $tempPath = tempnam(sys_get_temp_dir(), 'export') . '.' . $extension;

        if ($extension === 'xlsx') {
            $this->toExcel($tempPath);
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $this->toCsv($tempPath);
            $contentType = 'text/csv';
        }

        return response()->download($tempPath, $filename, [
            'Content-Type' => $contentType,
        ])->deleteFileAfterSend(true);
    }

    // ── Internal helpers ──

    protected function getHeaders(): array
    {
        $headers = [];
        foreach ($this->columns as $key => $value) {
            if (is_int($key)) {
                $headers[] = $value;
            } else {
                $headers[] = $value;
            }
        }

        return $headers;
    }

    protected function getColumnKeys(): array
    {
        $keys = [];
        foreach ($this->columns as $key => $value) {
            $keys[] = is_int($key) ? $value : $key;
        }

        return $keys;
    }

    protected function processRows(Closure $callback): void
    {
        $columnKeys = $this->getColumnKeys();
        $eagerLoads = $this->getEagerLoads($columnKeys);

        if (!empty($eagerLoads)) {
            $this->query->with($eagerLoads);
        }

        $process = function (EloquentCollection $models) use ($callback, $columnKeys) {
            foreach ($models as $model) {
                if ($this->expandRelation !== null) {
                    $expandedRows = $this->expandModel($model, $columnKeys);
                    foreach ($expandedRows as $row) {
                        $callback($row);
                    }
                } else {
                    $callback($this->extractRow($model, $columnKeys));
                }
            }
        };

        if ($this->chunkSize !== null) {
            $this->query->chunk($this->chunkSize, $process);
        } else {
            $process($this->query->get());
        }
    }

    protected function extractRow(Model $model, array $columnKeys): array
    {
        $row = [];
        foreach ($columnKeys as $key) {
            $value = $this->resolveValue($model, $key);
            if (isset($this->formatters[$key])) {
                $value = ($this->formatters[$key])($value);
            }
            $row[] = $value === null ? '' : (string) $value;
        }

        return $row;
    }

    protected function resolveValue(Model $model, string $key)
    {
        if (!str_contains($key, '.')) {
            return $model->getAttribute($key);
        }

        $parts = explode('.', $key);
        $current = $model;

        for ($i = 0; $i < count($parts); $i++) {
            $part = $parts[$i];

            if ($current === null) {
                return null;
            }

            if ($current instanceof Model && $current->relationLoaded($part)) {
                $related = $current->getRelation($part);
            } elseif ($current instanceof Model && method_exists($current, $part)) {
                $relation = $current->$part();
                $related = $current->relationLoaded($part) ? $current->getRelation($part) : $current->getAttribute($part);
            } else {
                return $current->getAttribute($part);
            }

            if ($related instanceof EloquentCollection || $related instanceof Collection) {
                $remainingPath = implode('.', array_slice($parts, $i + 1));

                if (empty($remainingPath)) {
                    return $related;
                }

                $values = $related->map(function ($item) use ($remainingPath) {
                    return $this->resolveValue($item, $remainingPath);
                })->flatten()->filter(function ($v) {
                    return $v !== null;
                });

                $separator = $this->separators[$key] ?? ', ';

                return $values->implode($separator);
            }

            $current = $related;
        }

        return $current;
    }

    protected function expandModel(Model $model, array $columnKeys): array
    {
        $expandPath = $this->expandRelation;
        $expandedItems = $this->getExpandedItems($model, $expandPath);

        if ($expandedItems->isEmpty()) {
            return [];
        }

        $rows = [];
        foreach ($expandedItems as $context) {
            $row = [];
            foreach ($columnKeys as $key) {
                $value = $this->resolveExpandedValue($model, $key, $expandPath, $context);
                if (isset($this->formatters[$key])) {
                    $value = ($this->formatters[$key])($value);
                }
                $row[] = $value === null ? '' : (string) $value;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    protected function getExpandedItems(Model $model, string $path): Collection
    {
        if (!str_contains($path, '.')) {
            $items = $model->getRelation($path);
            return $items instanceof Collection ? $items : collect([$items]);
        }

        $parts = explode('.', $path);
        $current = collect([['item' => $model, 'parents' => [], 'partName' => null]]);

        foreach ($parts as $part) {
            $next = collect();
            foreach ($current as $entry) {
                $item = $entry['item'];
                $parents = $entry['parents'];

                // When moving to the next level, store the current item as parent
                // keyed by the current item's part name (i.e. its relation name)
                $newParents = $parents;
                if ($entry['partName'] !== null) {
                    $newParents[$entry['partName']] = $item;
                }

                $related = $item->getRelation($part);
                if ($related instanceof Collection) {
                    foreach ($related as $r) {
                        $next->push(['item' => $r, 'parents' => $newParents, 'partName' => $part]);
                    }
                } elseif ($related instanceof Model) {
                    $next->push(['item' => $related, 'parents' => $newParents, 'partName' => $part]);
                }
            }
            $current = $next;
        }

        return $current;
    }

    protected function resolveExpandedValue(Model $rootModel, string $columnKey, string $expandPath, $context): mixed
    {
        $expandParts = explode('.', $expandPath);
        $columnParts = explode('.', $columnKey);

        // Check if this column belongs to the expanded relation
        if ($this->columnBelongsToExpand($columnParts, $expandParts)) {
            // Resolve from the expanded context
            if (is_array($context) && isset($context['item'])) {
                $item = $context['item'];
                $parents = $context['parents'];

                // Get the remaining path after the expand path
                $remainingParts = array_slice($columnParts, count($expandParts));

                if (empty($remainingParts)) {
                    return $item;
                }

                // Check if the remaining path starts with 'pivot'
                $remainingPath = implode('.', $remainingParts);
                if (str_starts_with($remainingPath, 'pivot.')) {
                    $pivotAttr = substr($remainingPath, 6);
                    return $item->pivot ? $item->pivot->getAttribute($pivotAttr) : null;
                }

                return $this->resolveValue($item, $remainingPath);
            } else {
                // Simple expand (non-nested)
                $remainingParts = array_slice($columnParts, count($expandParts));
                if (empty($remainingParts)) {
                    return $context;
                }

                $remainingPath = implode('.', $remainingParts);
                if (str_starts_with($remainingPath, 'pivot.')) {
                    $pivotAttr = substr($remainingPath, 6);
                    return $context->pivot ? $context->pivot->getAttribute($pivotAttr) : null;
                }

                return $this->resolveValue($context, $remainingPath);
            }
        }

        // Check if column belongs to an intermediate parent in the expand path
        if (is_array($context) && isset($context['parents'])) {
            for ($i = count($expandParts) - 1; $i >= 1; $i--) {
                $parentPrefix = array_slice($expandParts, 0, $i);
                if ($this->arrayStartsWith($columnParts, $parentPrefix)) {
                    // The parent key is the relation name at this level
                    $parentKey = $expandParts[$i - 1];
                    if (isset($context['parents'][$parentKey])) {
                        $parentModel = $context['parents'][$parentKey];
                        // Remaining column path after the matched prefix
                        $remainingParts = array_slice($columnParts, count($parentPrefix));
                        if (empty($remainingParts)) {
                            return $parentModel;
                        }
                        $remainingPath = implode('.', $remainingParts);
                        // The remaining path is relative to a child of the parent
                        // We need to resolve from the child at this level, not the parent
                        // The child relation is $expandParts[$i-1], and we want the column from its items
                        // Actually, we need to resolve from the item stored in parents keyed by the prefix
                        // parents[$parentKey] stores the MODEL at that level (the intermediate)
                        // But wait, parentKey is the relation name, and parents stores the intermediate model
                        // For column 'departments.name': parentPrefix=['departments'], parentKey='departments'
                        // parents['departments'] = the Department model, remainingPath='name'
                        // resolveValue(Department, 'name') = correct!
                        return $this->resolveValue($parentModel, $remainingPath);
                    }
                }
            }
        }

        // Resolve from root model (non-expanded column)
        return $this->resolveValue($rootModel, $columnKey);
    }

    protected function columnBelongsToExpand(array $columnParts, array $expandParts): bool
    {
        if (count($columnParts) <= count($expandParts)) {
            return false;
        }

        for ($i = 0; $i < count($expandParts); $i++) {
            if ($columnParts[$i] !== $expandParts[$i]) {
                return false;
            }
        }

        return true;
    }

    protected function arrayStartsWith(array $haystack, array $needle): bool
    {
        if (count($haystack) < count($needle)) {
            return false;
        }

        for ($i = 0; $i < count($needle); $i++) {
            if ($haystack[$i] !== $needle[$i]) {
                return false;
            }
        }

        return true;
    }

    protected function getEagerLoads(array $columnKeys): array
    {
        $relations = [];

        foreach ($columnKeys as $key) {
            if (str_contains($key, '.')) {
                $parts = explode('.', $key);
                // Build eager load path, stopping before the final attribute
                $relationPath = [];
                $modelClass = $this->modelClass;

                for ($i = 0; $i < count($parts) - 1; $i++) {
                    $part = $parts[$i];

                    if ($part === 'pivot') {
                        break;
                    }

                    if (class_exists($modelClass) && method_exists($modelClass, $part)) {
                        $relationPath[] = $part;
                        $tempModel = new $modelClass();
                        $relation = $tempModel->$part();
                        $modelClass = get_class($relation->getRelated());
                    } else {
                        break;
                    }
                }

                if (!empty($relationPath)) {
                    $relations[] = implode('.', $relationPath);
                }
            }
        }

        // Also eager load the expand relation
        if ($this->expandRelation !== null) {
            $parts = explode('.', $this->expandRelation);
            $path = [];
            $modelClass = $this->modelClass;

            foreach ($parts as $part) {
                if (class_exists($modelClass) && method_exists($modelClass, $part)) {
                    $path[] = $part;
                    $tempModel = new $modelClass();
                    $relation = $tempModel->$part();
                    $modelClass = get_class($relation->getRelated());
                }
            }

            if (!empty($path)) {
                $relations[] = implode('.', $path);
            }
        }

        return array_unique($relations);
    }

    // ── Excel helpers ──

    protected function writeSheet(Spreadsheet $spreadsheet, string $name, Builder $query, array $columns): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($name);

        $parsedColumns = $this->parseColumns($columns);
        $headers = array_values($parsedColumns['headers']);
        $keys = array_values($parsedColumns['keys']);

        $col = 1;
        foreach ($headers as $header) {
            $sheet->setCellValue([$col, 1], $header);
            $col++;
        }

        $eagerLoads = $this->getEagerLoadsForKeys($keys, $query);
        if (!empty($eagerLoads)) {
            $query->with($eagerLoads);
        }

        $row = 2;

        if ($this->expandRelation !== null) {
            foreach ($query->get() as $model) {
                $expandedRows = $this->expandModelForKeys($model, $keys);
                foreach ($expandedRows as $rowData) {
                    $col = 1;
                    foreach ($rowData as $value) {
                        $sheet->setCellValue([$col, $row], $value);
                        $col++;
                    }
                    $row++;
                }
            }
        } else {
            foreach ($query->get() as $model) {
                $col = 1;
                foreach ($keys as $key) {
                    $value = $this->resolveValue($model, $key);
                    if (isset($this->formatters[$key])) {
                        $value = ($this->formatters[$key])($value);
                    }
                    $sheet->setCellValue([$col, $row], $value === null ? '' : (string) $value);
                    $col++;
                }
                $row++;
            }
        }
    }

    protected function writeSheetPerRecord(string $path): void
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $eagerLoads = $this->getEagerLoads($this->getColumnKeys());
        if (!empty($eagerLoads)) {
            $this->query->with($eagerLoads);
        }

        // Also eager load the sheetMeta relations
        if (!empty($this->sheetMetaColumns)) {
            $metaKeys = [];
            foreach ($this->sheetMetaColumns as $key => $value) {
                $metaKeys[] = is_int($key) ? $value : $key;
            }
            $metaEagerLoads = $this->getEagerLoadsForKeys($metaKeys, $this->query);
            if (!empty($metaEagerLoads)) {
                $this->query->with($metaEagerLoads);
            }
        }

        $records = $this->query->get();
        $columnKeys = $this->getColumnKeys();
        $headers = $this->getHeaders();

        foreach ($records as $record) {
            $sheetName = $this->resolveSheetName($record);
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($sheetName);

            $startRow = 1;

            // Write meta rows
            if (!empty($this->sheetMetaColumns)) {
                foreach ($this->sheetMetaColumns as $key => $label) {
                    $metaKey = is_int($key) ? $label : $key;
                    $metaLabel = is_int($key) ? $label : $label;

                    $sheet->setCellValue([1, $startRow], $metaLabel);
                    $value = $this->resolveValue($record, $metaKey);
                    $sheet->setCellValue([2, $startRow], $value === null ? '' : (string) $value);
                    $startRow++;
                }
                $startRow++; // blank row after meta
            }

            // Write headers
            $col = 1;
            foreach ($headers as $header) {
                $sheet->setCellValue([$col, $startRow], $header);
                $col++;
            }
            $startRow++;

            // Get related data - columns reference relations from the record
            $relatedItems = $this->getRelatedItemsForRecord($record, $columnKeys);

            foreach ($relatedItems as $item) {
                $col = 1;
                foreach ($columnKeys as $key) {
                    $value = $this->resolveRelatedValue($record, $item, $key);
                    if (isset($this->formatters[$key])) {
                        $value = ($this->formatters[$key])($value);
                    }
                    $sheet->setCellValue([$col, $startRow], $value === null ? '' : (string) $value);
                    $col++;
                }
                $startRow++;
            }
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($path);
    }

    protected function writeDynamicRecordSheet(Spreadsheet $spreadsheet, string $name, Model $record, array $columns): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($name);

        $parsedColumns = $this->parseColumns($columns);
        $headers = array_values($parsedColumns['headers']);
        $keys = array_values($parsedColumns['keys']);

        // Write headers
        $col = 1;
        foreach ($headers as $header) {
            $sheet->setCellValue([$col, 1], $header);
            $col++;
        }

        // Get related items
        $relatedItems = $this->getRelatedItemsForRecord($record, $keys);

        $row = 2;
        foreach ($relatedItems as $item) {
            $col = 1;
            foreach ($keys as $key) {
                $value = $this->resolveRelatedValue($record, $item, $key);
                $sheet->setCellValue([$col, $row], $value === null ? '' : (string) $value);
                $col++;
            }
            $row++;
        }
    }

    protected function getRelatedItemsForRecord(Model $record, array $columnKeys): Collection
    {
        // Find the primary relation from the column keys
        $primaryRelation = null;
        foreach ($columnKeys as $key) {
            if (str_contains($key, '.')) {
                $parts = explode('.', $key);
                $firstPart = $parts[0];
                if (method_exists($record, $firstPart)) {
                    $primaryRelation = $firstPart;
                    break;
                }
            }
        }

        if ($primaryRelation === null) {
            return collect();
        }

        $related = $record->$primaryRelation;

        if ($related instanceof Collection || $related instanceof EloquentCollection) {
            return $related;
        }

        return collect([$related]);
    }

    protected function resolveRelatedValue(Model $record, Model $item, string $key): mixed
    {
        $parts = explode('.', $key);

        if (count($parts) < 2) {
            return $record->getAttribute($key);
        }

        // Skip the first part (it's the relation name on the parent)
        $remaining = array_slice($parts, 1);
        $remainingPath = implode('.', $remaining);

        if ($remainingPath === '') {
            return $item;
        }

        if (str_starts_with($remainingPath, 'pivot.')) {
            $pivotAttr = substr($remainingPath, 6);
            return $item->pivot ? $item->pivot->getAttribute($pivotAttr) : null;
        }

        if (count($remaining) === 1) {
            return $item->getAttribute($remaining[0]);
        }

        return $this->resolveValue($item, $remainingPath);
    }

    protected function resolveSheetName(Model $record): string
    {
        if ($this->sheetPerRecordKey instanceof Closure) {
            return ($this->sheetPerRecordKey)($record);
        }

        return (string) $record->getAttribute($this->sheetPerRecordKey);
    }

    protected function parseColumns(array $columns): array
    {
        $headers = [];
        $keys = [];

        foreach ($columns as $key => $value) {
            if (is_int($key)) {
                $headers[] = $value;
                $keys[] = $value;
            } else {
                $headers[] = $value;
                $keys[] = $key;
            }
        }

        return ['headers' => $headers, 'keys' => $keys];
    }

    protected function expandModelForKeys(Model $model, array $keys): array
    {
        $expandedItems = $this->getExpandedItems($model, $this->expandRelation);

        if ($expandedItems->isEmpty()) {
            return [];
        }

        $rows = [];
        foreach ($expandedItems as $context) {
            $row = [];
            foreach ($keys as $key) {
                $value = $this->resolveExpandedValue($model, $key, $this->expandRelation, $context);
                if (isset($this->formatters[$key])) {
                    $value = ($this->formatters[$key])($value);
                }
                $row[] = $value === null ? '' : (string) $value;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    protected function getEagerLoadsForKeys(array $keys, Builder $query): array
    {
        $modelClass = get_class($query->getModel());
        $relations = [];

        foreach ($keys as $key) {
            if (str_contains($key, '.')) {
                $parts = explode('.', $key);
                $relationPath = [];
                $currentClass = $modelClass;

                for ($i = 0; $i < count($parts) - 1; $i++) {
                    $part = $parts[$i];
                    if ($part === 'pivot') {
                        break;
                    }
                    if (class_exists($currentClass) && method_exists($currentClass, $part)) {
                        $relationPath[] = $part;
                        $tempModel = new $currentClass();
                        $relation = $tempModel->$part();
                        $currentClass = get_class($relation->getRelated());
                    } else {
                        break;
                    }
                }

                if (!empty($relationPath)) {
                    $relations[] = implode('.', $relationPath);
                }
            }
        }

        return array_unique($relations);
    }
}
