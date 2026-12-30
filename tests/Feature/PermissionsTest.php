<?php

use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;

it('has a row for every box it registers', function () {
    expect(DB::table('permissions')->where('guard_name', 'web')->whereIn('name', Abilities::all())->pluck('name')->sort()->values()->all())
        ->toBe(collect(Abilities::all())->sort()->values()->all());

    foreach (Abilities::all() as $name) {
        expect(app(Permissions::class)->has($name))->toBeTrue();
    }
});

it('gives no role but Admin a box on install', function () {
    $roles = Role::query()->with('permissions')->get()
        ->filter(fn (Role $role): bool => $role->permissions->pluck('name')->intersect(Abilities::all())->isNotEmpty())
        ->pluck('name')->reject(fn (string $name): bool => $name === 'Admin');

    expect($roles->all())->toBe([]);
});

it('ticks the boxes that a box needs', function () {
    expect(app(Permissions::class)->withImplied([Abilities::EDIT]))->toBe(['edit-ipam', 'view-ipam', 'view-network']);
});
