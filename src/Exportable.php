<?php

namespace PhpMystic\EloquentExporter;

use Illuminate\Database\Eloquent\Builder;

trait Exportable
{
    public static function exporter(): EloquentExporter
    {
        return EloquentExporter::for(static::class);
    }

    public function scopeExporter(Builder $query): EloquentExporter
    {
        return EloquentExporter::query($query);
    }
}
