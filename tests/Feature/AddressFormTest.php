<?php

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Section;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function addressForm(string $within, string $address = '', ?int $id = null): Testable
{
    return Livewire::test('ipam::address-form')
        ->dispatch('address-form', section: Section::ispgrid()->id, within: $within, address: $address, id: $id);
}

it('adds, changes and deletes an address', function () {
    addBlock('203.0.113.0/24');
    addBlock('203.0.113.64/27');
    $this->actingAs(staffWith(Abilities::EDIT));

    addressForm('203.0.113.64/27', '203.0.113.69')
        ->assertDispatched('modal-open', name: 'ipam-address-form')
        ->assertSet('address', '203.0.113.69')
        ->set('state', 'reserved')->set('hostname', ' olt-3 ')->set('device', 'rack-2')->set('note', 'Comes in January')
        ->call('save')->assertHasNoErrors()->assertDispatched('addresses-changed');

    $record = Address::query()->sole();

    expect((string) $record->address)->toBe('203.0.113.69')
        ->and($record)->state->toBe(AddressState::Reserved)->hostname->toBe('olt-3')->device->toBe('rack-2')->note->toBe('Comes in January');

    addressForm('203.0.113.64/27', id: $record->id)
        ->assertSet('hostname', 'olt-3')->assertSet('state', 'reserved')
        ->set('address', '203.0.113.70')->set('state', 'used')
        ->call('save')->assertHasNoErrors();

    // The number of an address never changes.
    expect((string) $record->refresh()->address)->toBe('203.0.113.69')->and($record->state)->toBe(AddressState::Used);

    addressForm('203.0.113.64/27', id: $record->id)
        ->assertSeeInOrder(['IPAM address changed', 'Status: Reserved', 'IPAM address added'])
        ->call('delete')->assertDispatched('addresses-changed')->assertDispatched('toast', message: '203.0.113.69 deleted. It is free again.', variant: 'success');

    expect(Address::query()->count())->toBe(0)
        ->and(History::for(['section' => Section::ispgrid()->id, 'block' => '203.0.113.64/27'])->pluck('what')->all())
        ->toBe(['IPAM address deleted', 'IPAM address changed', 'IPAM address added'])
        ->and(History::for(['section' => Section::ispgrid()->id, 'address' => '203.0.113.69'])[1]['details'])->toBe('Status: Reserved → Used');
});

it('says what is wrong with an address', function (string $address, string $message) {
    addBlock('203.0.113.64/27');
    addAddress('203.0.113.66', ['hostname' => 'dns-1']);
    addAddress('203.0.113.67');
    $this->actingAs(staffWith(Abilities::EDIT));

    addressForm('203.0.113.64/27')->set('address', $address)->call('save')->assertHasErrors('address')->assertSee($message);

    expect(Address::query()->count())->toBe(2);
})->with([
    'nothing' => ['', 'required'],
    'not an address' => ['printer', 'This is not an IP address.'],
    'a block' => ['203.0.113.65/32', 'This is not an IP address.'],
    'another block' => ['203.0.113.10', '203.0.113.10 is not in 203.0.113.64/27.'],
    'the first one' => ['203.0.113.64', '203.0.113.64 is the first or last address of 203.0.113.64/27, which devices cannot use.'],
    'the last one' => ['203.0.113.95', '203.0.113.95 is the first or last address of 203.0.113.64/27, which devices cannot use.'],
    'already there' => ['203.0.113.66', '203.0.113.66 is already here: dns-1.'],
    'already there without a name' => ['203.0.113.67', '203.0.113.67 is already here.'],
]);

it('takes any spelling of an address as the same one', function () {
    addBlock('2001:db8::/64');
    addAddress('2001:db8::1');
    $this->actingAs(staffWith(Abilities::EDIT));

    addressForm('2001:db8::/64')->set('address', ' 2001:DB8:0:0::0:1 ')->call('save')->assertHasErrors('address')
        ->set('address', ' 2001:DB8:0:0::0:2 ')->call('save')->assertHasNoErrors();

    expect(Address::query()->get()->map(fn (Address $address): string => (string) $address->address)->all())->toBe(['2001:db8::1', '2001:db8::2']);
});

it('takes the first address of a block where every address can be used', function () {
    addBlock('100.64.0.0/29', ['every_address' => true]);
    $this->actingAs(staffWith(Abilities::EDIT));

    addressForm('100.64.0.0/29')->set('address', '100.64.0.0')->call('save')->assertHasNoErrors();
});

it('refuses an address that ISPGrid could give to a customer', function () {
    addBlock('203.0.113.0/24');
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');
    $this->actingAs(staffWith(Abilities::EDIT));

    foreach (['203.0.113.0/24', '203.0.113.0/26'] as $within) {
        addressForm($within)->set('address', '203.0.113.9')->call('save')
            ->assertHasErrors('address')
            ->assertSee('Customers get this address from ISPGrid. To use it for something else, take it out on Network, IP ranges first.');
    }

    expect(Address::query()->count())->toBe(0);
});

it('accepts it once it is taken out in ISPGrid', function () {
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');
    takeOutInIspgrid('203.0.113.9');
    $this->actingAs(staffWith(Abilities::EDIT));

    addressForm('203.0.113.0/26', '203.0.113.9')->set('hostname', 'camera')->call('save')->assertHasNoErrors();
    addressForm('203.0.113.0/26', '203.0.113.1')->set('state', 'gateway')->call('save')->assertHasNoErrors();

    expect(Address::query()->count())->toBe(2)
        ->and(History::for(['section' => Section::ispgrid()->id, 'block' => '203.0.113.0/26'])->count())->toBe(2);
});

it('lets staff correct an address that clashes with ISPGrid', function () {
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');
    $record = addAddress('203.0.113.9', ['hostname' => 'old']);
    $this->actingAs(staffWith(Abilities::EDIT));

    addressForm('203.0.113.0/26', id: $record->id)->set('hostname', 'old-mail')->call('save')->assertHasNoErrors();

    expect($record->refresh()->hostname)->toBe('old-mail');
});

it('says it was just added when somebody else was faster', function () {
    addBlock('10.0.0.0/24');
    $this->actingAs(staffWith(Abilities::EDIT));
    Address::creating(function (): void {
        DB::connection('ipam')->table('addresses')->insertOrIgnore(['section_id' => Section::ispgrid()->id, 'family' => 4, 'address' => "\x0a\0\0\x05", 'state' => 'used']);
    });

    addressForm('10.0.0.0/24', '10.0.0.5')->call('save')->assertHasErrors('address')->assertSee('10.0.0.5 was just added by someone else.');
});

it('only shows an address without Edit IPAM', function () {
    addBlock('10.0.0.0/24');
    $record = addAddress('10.0.0.5', ['hostname' => 'dns-1']);
    $this->actingAs(staffWith(Abilities::VIEW));

    $form = addressForm('10.0.0.0/24', id: $record->id)->assertSet('hostname', 'dns-1')->assertDontSee('Save')->assertDontSee('Delete');
    $form->set('hostname', 'changed')->call('save')->assertForbidden();
    addressForm('10.0.0.0/24', id: $record->id)->call('delete')->assertForbidden();
    Livewire::test('ipam::address-form')->dispatch('address-form', section: $record->section_id, within: '10.0.0.0/24')->assertForbidden();

    expect($record->refresh()->hostname)->toBe('dns-1');
});

it('refuses staff without the box', function () {
    $this->actingAs(staffWith());

    Livewire::test('ipam::address-form')->assertForbidden();
});
