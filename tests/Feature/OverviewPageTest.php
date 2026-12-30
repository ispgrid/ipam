<?php

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Livewire\Livewire;

it('opens for staff with the box, with its entry in the menu', function () {
    $this->actingAs(staffWith(Abilities::VIEW));

    $this->get('/ipam')->assertOk()
        ->assertSee('No blocks yet.')
        ->assertSee('href="'.route('ipam.index').'"', false);
});

it('refuses staff without the box and hides the menu entry', function () {
    $this->actingAs(staffWith());

    $this->get('/ipam')->assertForbidden();
    $this->get(route('dashboard'))->assertDontSee('href="'.route('ipam.index').'"', false);
});

it('sends a visitor to the login page', function () {
    $this->get('/ipam')->assertRedirect(route('login'));
});

it('stops an open page when the box is taken away', function () {
    $staff = staffWith(Abilities::VIEW);
    $this->actingAs($staff);

    $page = Livewire::test('ipam::overview')->assertOk();
    $staff->roles->first()->revokePermissionTo(Abilities::VIEW);

    $page->call('$refresh')->assertForbidden();
});

it('shows the tree with how full each block is', function () {
    $vlan = Vlan::query()->create(['number' => 200, 'place' => 'POP A', 'name' => 'Servers']);
    addBlock('203.0.113.0/24', ['name' => 'Public addresses']);
    addBlock('203.0.113.64/27', ['name' => 'Servers', 'vlan_id' => $vlan->id]);
    addBlock('100.64.0.0/22', ['name' => 'CGNAT customers', 'whole' => true]);
    addBlock('2001:db8::/32', ['name' => 'IPv6']);
    addBlock('2001:db8:ff::/64', ['name' => 'Servers v6']);
    addAddress('203.0.113.65');
    addAddress('2001:db8:ff::1');
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::overview')->assertSeeInOrder([
        '100.64.0.0/22', 'CGNAT customers', 'Used as a whole',
        '203.0.113.0/24', 'Public addresses', '96 of 256 in blocks',
        '203.0.113.0/26', 'ISPGrid', 'Static customers', '1 of 62 used',
        '203.0.113.64/27', 'Servers', 'VLAN 200', '1 of 30 used',
        '160 addresses free', '203.0.113.128/25, 203.0.113.96/27',
        '2001:db8::/32', 'IPv6', '1 block inside',
        '2001:db8:ff::/64', 'Servers v6', '1 used',
    ]);
});

it('lists at most 20 free pieces', function () {
    addBlock('10.0.0.0/8');

    foreach (range(0, 240, 8) as $octet) {
        addBlock("10.0.{$octet}.0/24");
    }

    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::overview')->assertSee('10.128.0.0/9, 10.64.0.0/10')->assertSee('and more')->assertDontSee('10.0.241.0/24');
});

it('hides sections while there is only one', function () {
    $this->actingAs(staffWith(Abilities::VIEW));
    $page = Livewire::test('ipam::overview')->assertDontSee('Main');

    $other = Section::query()->create(['name' => 'POP B']);
    addBlock('10.0.0.0/24', ['name' => 'In Main']);
    addBlock('10.0.0.0/24', ['name' => 'In POP B'], $other);

    $page->call('$refresh')->assertSee('POP B')->assertSee('In Main')->assertDontSee('In POP B')
        ->set('section', (string) $other->id)->assertSee('In POP B')->assertDontSee('In Main');
});

it('opens the first section when the one in the address bar is gone', function () {
    addBlock('10.0.0.0/24', ['name' => 'In Main']);
    $this->actingAs(staffWith(Abilities::VIEW));

    $this->get('/ipam?section=999999&tab=nothing')->assertOk()->assertSee('In Main');
});

it('says to update an ISPGrid that cannot tell its ranges', function () {
    $this->actingAs(staffWith(Abilities::VIEW));
    Livewire::test('ipam::overview')->assertDontSee('Update ISPGrid');

    $this->app->bind(IspgridRanges::class, fn () => new IspgridRanges(null));

    Livewire::test('ipam::overview')->assertSee('Update ISPGrid to see its IP ranges and customers\' static IPs here.');
});

it('shows the buttons that change something only with Edit IPAM', function () {
    addBlock('10.0.0.0/24');
    addBlock('10.0.0.0/26');
    $this->actingAs(staffWith(Abilities::VIEW));
    Livewire::test('ipam::overview')->assertDontSee('Add block')->assertDontSee('Sections')->assertDontSee('Add block here');

    $this->actingAs(staffWith(Abilities::EDIT));
    Livewire::test('ipam::overview')->assertSee('Add block')->assertSee('Sections')->assertSee('Add block here');
});

it('asks the database a fixed number of questions, however many blocks there are', function () {
    $this->actingAs(staffWith(Abilities::VIEW));
    $queries = function (): int {
        DB::connection('ipam')->flushQueryLog();
        DB::connection('ipam')->enableQueryLog();
        Livewire::test('ipam::overview')->assertOk();

        return count(DB::connection('ipam')->getQueryLog());
    };
    $vlan = Vlan::query()->create(['number' => 200]);
    addBlock('10.0.0.0/24', ['vlan_id' => $vlan->id]);
    $few = $queries();

    foreach (range(1, 20) as $third) {
        addBlock("10.0.{$third}.0/24", ['vlan_id' => $vlan->id]);
    }

    expect($queries())->toBe($few);
});
