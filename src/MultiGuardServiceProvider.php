<?php

namespace Bro\MultiGuard;

use Illuminate\Support\ServiceProvider;
use Bro\MultiGuard\Commands\MakeMultiGuardCommand;
use Bro\MultiGuard\Commands\RemoveMultiGuardCommand;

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
