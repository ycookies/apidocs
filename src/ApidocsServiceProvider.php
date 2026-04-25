<?php

namespace DcatPlus\Apidocs;

use DcatPlus\Apidocs\Console\Commands\GenerateApidocsCommand;
use Illuminate\Support\ServiceProvider;

class ApidocsServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/apidocs.php', 'apidocs');
    }

    public function boot()
    {
        $this->publishes([
            __DIR__.'/../config/apidocs.php' => config_path('apidocs.php'),
        ], 'apidocs-config');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'apidocs');

        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateApidocsCommand::class,
            ]);
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
