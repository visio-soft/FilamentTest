<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Providers;

use Illuminate\Support\ServiceProvider;

class FilamentTestServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/config.php', 'filament-test');
    }

    public function boot(): void
    {
        $this->publishes([
            dirname(__DIR__, 2).'/config/config.php' => config_path('filament-test.php'),
        ], 'filament-test-config');
    }
}
