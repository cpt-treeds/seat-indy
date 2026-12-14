<?php

namespace CptTreeds\SeatIndy;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Seat\Services\AbstractSeatPlugin;
use CptTreeds\SeatIndy\Console\Commands\SyncSde;

class IndyServiceProvider extends AbstractSeatPlugin
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/Config/package.sidebar.php', 'package.sidebar');
        $this->registerPermissions(__DIR__ . '/Config/Permissions/global.php', 'global');
    }

    public function boot(Router $router, Schedule $schedule): void
    {
        $this->loadRoutesFrom(__DIR__ . '/Http/routes.php');
        $this->loadViewsFrom(__DIR__ . '/resources/views', 'seatindy');
        $this->loadTranslationsFrom(__DIR__ . '/resources/lang', 'seatindy');
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');

        $this->commands([SyncSde::class]);
        $schedule->command('seatindy:sync-sde')->dailyAt('03:20')->withoutOverlapping();
    }

    public function getName(): string
    {
        return 'EVE Industry Planner';
    }

    public function getDescription(): ?string
    {
        return 'Blueprint material calculator, shopping lists and manufacturing estimates for EVE Online.';
    }

    public function getPackageRepositoryUrl(): string
    {
        return 'https://github.com/cpt-treeds/seat-indy';
    }

    public function getPackagistPackageName(): string
    {
        return 'seat-indy';
    }

    public function getPackagistVendorName(): string
    {
        return 'cpt-treeds';
    }
}
