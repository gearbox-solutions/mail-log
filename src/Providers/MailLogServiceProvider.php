<?php

namespace GearboxSolutions\MailLog\Providers;

use GearboxSolutions\MailLog\Commands\DeleteAllMailLogsCommand;
use GearboxSolutions\MailLog\Commands\DeleteOldMailLogsCommand;
use GearboxSolutions\MailLog\Listeners\LogOutgoingMailListener;
use GearboxSolutions\MailLog\Listeners\UpdateEmailStatus;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class MailLogServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {

        // merge configs
        if (! app()->configurationIsCached()) {
            $this->mergeConfigFrom(
                __DIR__.'/../../config/mail-log.php', 'mail-log'
            );
        }

    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'mail-log');
        $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');

        $migrationsPath = [
            __DIR__.'/../../database/migrations' => database_path('migrations'),
        ];
        $this->publishesMigrations($migrationsPath, 'mail-log-migrations');

        $this->publishes([
            __DIR__.'/../../config/mail-log.php' => config_path('mail-log.php'),
        ], 'mail-log-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                DeleteAllMailLogsCommand::class,
                DeleteOldMailLogsCommand::class,
            ]);
        }

        // Register event listeners
        Event::listen(MessageSending::class, LogOutgoingMailListener::class);
        Event::listen(MessageSent::class, UpdateEmailStatus::class);

        $this->registerAuthorization();
    }

    /**
     * Register the default "viewMailLog" gate.
     *
     * By default, the Mail Log is only accessible in the local environment.
     * Applications can override this by defining their own "viewMailLog"
     * gate, typically in the boot method of their AppServiceProvider.
     */
    protected function registerAuthorization(): void
    {
        $this->callAfterResolving(GateContract::class, function (GateContract $gate, Application $app) {
            if (! $gate->has('viewMailLog')) {
                $gate->define('viewMailLog', fn ($user = null) => $app->environment('local'));
            }
        });
    }
}
