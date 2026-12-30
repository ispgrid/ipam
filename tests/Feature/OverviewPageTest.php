<?php

use App\Models\Role;
use App\Models\User;
use Ispgrid\Ipam\Abilities;
use Livewire\Livewire;

it('opens for staff with the box, with its entry in the menu', function () {
    $role = Role::create(['name' => 'Network team', 'guard_name' => 'web']);
    $role->givePermissionTo(Abilities::VIEW);
    $this->actingAs(User::factory()->role('Network team')->create());

    $this->get('/ipam')->assertOk()
        ->assertSee('IP address management')
        ->assertSee('href="'.route('ipam.index').'"', false);
});

it('refuses staff without the box and hides the menu entry', function () {
    Role::create(['name' => 'Front desk', 'guard_name' => 'web']);
    $this->actingAs(User::factory()->role('Front desk')->create());

    $this->get('/ipam')->assertForbidden();
    $this->get(route('dashboard'))->assertDontSee('href="'.route('ipam.index').'"', false);
});

it('sends a visitor to the login page', function () {
    $this->get('/ipam')->assertRedirect(route('login'));
});

it('stops an open page when the box is taken away', function () {
    $role = Role::create(['name' => 'Network team', 'guard_name' => 'web']);
    $role->givePermissionTo(Abilities::VIEW);
    $this->actingAs(User::factory()->role('Network team')->create());

    $page = Livewire::test('ipam::overview')->assertOk();
    $role->revokePermissionTo(Abilities::VIEW);

    $page->call('$refresh')->assertForbidden();
});
