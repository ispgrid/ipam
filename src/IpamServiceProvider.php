<?php

namespace Ispgrid\Ipam;

use App\Models\User;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Permissions;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * IP address management. ISPGrid loads this provider because composer.json lists it in extra.ispgrid.providers.
 */
class IpamServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        Livewire::addNamespace('ipam', viewPath: __DIR__.'/../resources/views/livewire');

        Abilities::register($this->app->make(Permissions::class));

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
