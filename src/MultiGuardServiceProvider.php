<?php

namespace Ebrahemalwish\LaravelMultiGuard;

use Illuminate\Support\ServiceProvider;
use Ebrahemalwish\LaravelMultiGuard\Commands\MakeMultiGuardCommand;
use Ebrahemalwish\LaravelMultiGuard\Commands\RemoveMultiGuardCommand;

class MultiGuardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeMultiGuardCommand::class,
                RemoveMultiGuardCommand::class,
            ]);
        }
    }
}
