<?php

namespace PhpMystic\EloquentExporter;

use Illuminate\Support\ServiceProvider;

class EloquentExporterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/eloquent-exporter.php', 'eloquent-exporter');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/eloquent-exporter.php' => config_path('eloquent-exporter.php'),
            ], 'eloquent-exporter-config');
        }
    }
}
