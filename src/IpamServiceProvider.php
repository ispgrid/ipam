<?php

namespace Ispgrid\Ipam;

use App\Models\User;
use App\Support\Addons\IpInventory;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Permissions;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * IP address management, with its own database (connection "ipam"). ISPGrid loads this provider because composer.json
 * lists it in extra.ispgrid.providers.
 */
class IpamServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ipam.php', 'ipam');

        /** @var array<string, mixed> $base */
        $base = config('database.connections.mysql');
        $own = array_filter((array) config('ipam.database', []), fn (mixed $value): bool => $value !== null && $value !== '');
        $default = $this->app->environment('testing') ? 'ispgrid_ipam_test' : 'ispgrid_ipam';

        config(['database.connections.ipam' => array_merge($base, ['database' => $default], $own)]);

        // ISPGrid tells its IP ranges and static IPs since 0.1.41.
        $this->app->bind(IspgridRanges::class, fn (Application $app): IspgridRanges => new IspgridRanges(
            class_exists(IpInventory::class) ? $app->make(IpInventory::class) : null,
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ipam');
        Livewire::addNamespace('ipam', viewPath: __DIR__.'/../resources/views/livewire');

        Abilities::register($this->app->make(Permissions::class));
        History::registerLabels();

        $this->app->make(Navigation::class)->add(new NavItem(
            group: 'addons',
            label: fn (): string => __('IPAM'),
            route: 'ipam.index',
            icon: 'list-bullet',
            active: ['ipam.*'],
            visible: fn (User $user): bool => $user->can(Abilities::VIEW),
            order: 50,
        ));
    }
}
