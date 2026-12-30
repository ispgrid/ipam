<?php

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * @param  array<string, mixed>  $details
 */
function addVlan(int $number, string $place = '', array $details = []): Vlan
{
    return Vlan::query()->create(['number' => $number, 'place' => $place] + $details)->refresh();
}

it('has a tab of its own, for staff with the box only', function () {
    addVlan(200, 'POP A', ['name' => 'Servers']);

    $this->actingAs(staffWith(Abilities::VIEW));
    $this->get('/ipam')->assertOk()->assertSee('VLANs')->assertDontSee('POP A');
    $this->get('/ipam?tab=vlans')->assertOk()->assertSee('POP A');

    $this->actingAs(staffWith());
    $this->get('/ipam?tab=vlans')->assertForbidden();
    Livewire::test('ipam::vlans')->assertForbidden();
});

it('lists VLANs with the blocks on them', function () {
    $servers = addVlan(200, 'POP A', ['name' => 'Servers', 'note' => 'Behind core-1']);
    addVlan(100, 'POP B', ['name' => 'Customers']);
    addVlan(100, 'POP A', ['name' => 'Management']);
    $block = addBlock('203.0.113.64/27', ['vlan_id' => $servers->id]);
    addBlock('2001:db8:ff::/64', ['vlan_id' => $servers->id]);
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::vlans')
        ->assertSeeInOrder(['100', 'POP A', 'Management', '100', 'POP B', 'Customers', '200', 'POP A', 'Servers', 'Behind core-1', '203.0.113.64/27', '2001:db8:ff::/64'])
        ->assertSee(route('ipam.blocks.show', $block), false)
        ->assertDontSee('Delete');
});

it('names the section of a block when there is more than one', function () {
    $vlan = addVlan(100);
    addBlock('10.0.0.0/24', ['vlan_id' => $vlan->id]);
    addBlock('10.0.0.0/24', ['vlan_id' => $vlan->id], Section::query()->create(['name' => 'POP B']));
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::vlans')->assertSeeInOrder(['10.0.0.0/24', '(Main)', '10.0.0.0/24', '(POP B)']);
});

it('adds, changes and deletes a VLAN', function () {
    $this->actingAs(staffWith(Abilities::EDIT));

    $page = Livewire::test('ipam::vlans')->assertSee('No VLANs yet.')
        ->dispatch('vlan-form')->assertDispatched('modal-open', name: 'ipam-vlan-form')
        ->set('number', ' 100 ')->set('place', ' POP A ')->set('name', 'CCTV')->set('note', 'Cameras')
        ->call('save')->assertHasNoErrors()->assertDispatched('toast', message: 'VLAN 100 added.', variant: 'success');

    $vlan = Vlan::query()->sole();
    expect($vlan)->number->toBe(100)->place->toBe('POP A')->name->toBe('CCTV')->note->toBe('Cameras');

    $page->call('edit', $vlan->id)->assertSet('number', '100')->assertSet('place', 'POP A')
        ->set('number', '110')->set('place', '')->set('note', '')
        ->call('save')->assertHasNoErrors()->assertDispatched('toast', message: 'VLAN 110 saved.', variant: 'success');

    expect($vlan->refresh())->number->toBe(110)->place->toBe('')->note->toBeNull();

    $page->call('delete', $vlan->id)->assertDispatched('toast', message: 'VLAN 110 deleted.', variant: 'success');

    expect(Vlan::query()->count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'ipam')->oldest('id')->pluck('event')->all())->toBe(['ipam-vlan-added', 'ipam-vlan-changed', 'ipam-vlan-deleted']);
});

it('allows the same number in two places', function () {
    addVlan(100, 'POP A');
    addVlan(100);
    $this->actingAs(staffWith(Abilities::EDIT));

    Livewire::test('ipam::vlans')->dispatch('vlan-form')->set('number', '100')->set('place', 'POP B')->call('save')->assertHasNoErrors();

    expect(Vlan::query()->count())->toBe(3);
});

it('refuses 0, 4095 and the same number twice in one place', function (string $number, string $place, string $message) {
    addVlan(100, 'POP A', ['name' => 'Management']);
    addVlan(100);
    $this->actingAs(staffWith(Abilities::EDIT));

    Livewire::test('ipam::vlans')->dispatch('vlan-form')->set('number', $number)->set('place', $place)->call('save')
        ->assertHasErrors('number')->assertSee($message);

    expect(Vlan::query()->count())->toBe(2);
})->with([
    'nothing' => ['', 'POP A', 'A VLAN number is 1 to 4094.'],
    'a word' => ['servers', 'POP A', 'A VLAN number is 1 to 4094.'],
    'too low' => ['0', 'POP A', 'A VLAN number is 1 to 4094.'],
    'too high' => ['4095', 'POP A', 'A VLAN number is 1 to 4094.'],
    'a fraction' => ['10.5', 'POP A', 'A VLAN number is 1 to 4094.'],
    'the same place' => ['100', 'pop a', 'VLAN 100, POP A is already here: Management.'],
    'no place, no name' => ['100', '', 'VLAN 100 is already here.'],
]);

it('keeps its own number when only the name changes', function () {
    $vlan = addVlan(100, 'POP A');
    $this->actingAs(staffWith(Abilities::EDIT));

    Livewire::test('ipam::vlans')->call('edit', $vlan->id)->set('name', 'Management')->call('save')->assertHasNoErrors();
});

it('says it was just added when somebody else was faster', function () {
    $this->actingAs(staffWith(Abilities::EDIT));
    Vlan::creating(function (): void {
        DB::connection('ipam')->table('vlans')->insertOrIgnore(['number' => 100, 'place' => 'POP A']);
    });

    Livewire::test('ipam::vlans')->dispatch('vlan-form')->set('number', '100')->set('place', 'POP A')->call('save')
        ->assertHasErrors('number')->assertSee('VLAN 100, POP A was just added by someone else.');
});

it('refuses to delete a VLAN that blocks use, with their names', function () {
    $vlan = addVlan(200, 'POP A');
    addBlock('203.0.113.64/27', ['vlan_id' => $vlan->id]);
    addBlock('2001:db8:ff::/64', ['vlan_id' => $vlan->id]);
    $this->actingAs(staffWith(Abilities::EDIT));

    Livewire::test('ipam::vlans')->call('delete', $vlan->id)
        ->assertDispatched('toast', message: 'VLAN 200, POP A is still used by 203.0.113.64/27, 2001:db8:ff::/64. Change those blocks first.', variant: 'danger');

    expect(Vlan::query()->count())->toBe(1);
});

it('names a few of the blocks when there are many', function () {
    $vlan = addVlan(200);
    foreach (range(1, 8) as $net) {
        addBlock("10.0.{$net}.0/24", ['vlan_id' => $vlan->id]);
    }
    $this->actingAs(staffWith(Abilities::EDIT));

    Livewire::test('ipam::vlans')->call('delete', $vlan->id)
        ->assertDispatched('toast', message: 'VLAN 200 is still used by 10.0.1.0/24, 10.0.2.0/24, 10.0.3.0/24, 10.0.4.0/24, 10.0.5.0/24 and 3 more. Change those blocks first.', variant: 'danger');
});

it('lets only staff with Edit IPAM change something', function () {
    $vlan = addVlan(200);
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::vlans')->dispatch('vlan-form')->assertForbidden();
    Livewire::test('ipam::vlans')->call('edit', $vlan->id)->assertForbidden();
    Livewire::test('ipam::vlans')->set('number', '5')->call('save')->assertForbidden();
    Livewire::test('ipam::vlans')->call('delete', $vlan->id)->assertForbidden();
    $this->get('/ipam?tab=vlans')->assertDontSee('Add VLAN');

    expect(Vlan::query()->count())->toBe(1);

    $this->actingAs(staffWith(Abilities::EDIT));
    $this->get('/ipam?tab=vlans')->assertSee('Add VLAN');
});
