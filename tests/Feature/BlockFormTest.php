<?php

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function blockForm(): Testable
{
    return Livewire::test('ipam::block-form');
}

/**
 * @return list<string>
 */
function networks(): array
{
    return Block::query()->orderBy('first')->orderBy('prefix')->get()->map(fn (Block $block): string => (string) $block->network())->all();
}

it('adds a block', function () {
    $this->actingAs(staffWith(Abilities::EDIT));
    $vlan = Vlan::query()->create(['number' => 200, 'place' => 'POP A']);

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id)
        ->assertDispatched('modal-open', name: 'ipam-block-form')
        ->set('network', ' 203.0.113.64/27 ')
        ->set('name', ' Servers ')
        ->set('vlan', (string) $vlan->id)
        ->set('device', 'core-1')
        ->set('everyAddress', true)
        ->set('note', 'Rack 2')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('blocks-changed')
        ->assertDispatched('modal-close', name: 'ipam-block-form');

    expect(Block::query()->sole())
        ->name->toBe('Servers')
        ->vlan_id->toBe($vlan->id)
        ->device->toBe('core-1')
        ->every_address->toBeTrue()
        ->whole->toBeFalse()
        ->note->toBe('Rack 2')
        ->and(networks())->toBe(['203.0.113.64/27'])
        ->and(History::for(['section' => Section::ispgrid()->id, 'block' => '203.0.113.64/27'])->sole())
        ->what->toBe('IPAM block added')
        ->changes->toEqualCanonicalizing([
            ['field' => 'Name', 'old' => null, 'new' => 'Servers'],
            ['field' => 'VLAN', 'old' => null, 'new' => '200, POP A'],
            ['field' => 'Router or device', 'old' => null, 'new' => 'core-1'],
            ['field' => 'Every address can be used', 'old' => null, 'new' => 'Yes'],
            ['field' => 'Note', 'old' => null, 'new' => 'Rack 2'],
        ]);
});

it('says what is wrong with a block', function (string $network, string $message) {
    addBlock('192.0.2.0/24', ['name' => 'Office']);
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id)
        ->set('network', $network)->call('save')
        ->assertHasErrors('network')->assertSee($message);

    expect(networks())->toBe(['192.0.2.0/24']);
})->with([
    'host bits' => ['10.0.0.5/24', 'A /24 cannot start there. Did you mean 10.0.0.0/24?'],
    'IPv6 host bits' => ['2001:DB8::1/64', 'A /64 cannot start there. Did you mean 2001:db8::/64?'],
    'no size' => ['10.0.0.0', 'Write a block like 192.0.2.0/28 or 2001:db8::/48.'],
    'not an address' => ['office', 'Write a block like 192.0.2.0/28 or 2001:db8::/48.'],
    'already there' => ['192.0.2.0/24', '192.0.2.0/24 is already here: Office.'],
    'nothing' => ['', 'required'],
]);

it('takes the same block in another section', function () {
    addBlock('10.0.0.0/24');
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: Section::query()->create(['name' => 'POP B'])->id)
        ->set('network', '10.0.0.0/24')->call('save')->assertHasNoErrors();

    expect(networks())->toBe(['10.0.0.0/24', '10.0.0.0/24']);
});

it('adds the first free /27 inside a block', function () {
    addBlock('203.0.113.0/24');
    addBlock('203.0.113.0/26');
    addAddress('203.0.113.70');
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id, inside: '203.0.113.0/24')
        ->assertSet('size', '28')
        ->assertSet('network', '203.0.113.80/28')
        ->set('size', '27')
        ->assertSet('network', '203.0.113.96/27')
        ->call('save')->assertHasNoErrors();

    expect(networks())->toBe(['203.0.113.0/24', '203.0.113.0/26', '203.0.113.96/27']);
});

it('chooses a size that fits when there is no room for the usual one', function () {
    addBlock('203.0.113.0/24');
    addBlock('203.0.113.0/25');
    addBlock('203.0.113.128/26');
    addBlock('203.0.113.192/27');
    addBlock('203.0.113.224/28');
    addBlock('203.0.113.240/29');
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id, inside: '203.0.113.0/24')
        ->assertSet('size', '29')
        ->assertSet('network', '203.0.113.248/29')
        ->set('size', '26')
        ->assertSet('network', '')
        ->assertSee('No room for a /26 in 203.0.113.0/24.');
});

it('suggests usual sizes for IPv6', function (string $inside, string $size, string $network) {
    addBlock($inside);
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id, inside: $inside)
        ->assertSet('size', $size)->assertSet('network', $network);
})->with([
    ['2001:db8::/32', '48', '2001:db8::/48'],
    ['2001:db8::/48', '64', '2001:db8::/64'],
    ['2001:db8::/64', '128', '2001:db8::/128'],
]);

it('says it was just added when somebody else was faster', function () {
    $this->actingAs(staffWith(Abilities::EDIT));
    Block::creating(function (): void {
        DB::connection('ipam')->table('blocks')->insertOrIgnore([
            'section_id' => Section::ispgrid()->id, 'family' => 4, 'first' => "\x0a\0\0\0", 'last' => "\x0a\0\0\xff", 'prefix' => 24, 'name' => 'Faster',
        ]);
    });

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id)
        ->set('network', '10.0.0.0/24')->call('save')
        ->assertHasErrors('network')->assertSee('10.0.0.0/24 was just added by someone else.');
});

it('changes a block but never its network', function () {
    $block = addBlock('10.0.0.0/24', ['name' => 'Server']);
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: $block->section_id, block: $block->id)
        ->assertSet('network', '10.0.0.0/24')
        ->assertSet('name', 'Server')
        ->set('network', '10.0.1.0/24')
        ->set('name', 'Servers')
        ->set('whole', true)
        ->call('save')->assertHasNoErrors();

    expect(networks())->toBe(['10.0.0.0/24'])
        ->and($block->refresh())->name->toBe('Servers')->whole->toBeTrue()
        ->and(History::for(['section' => $block->section_id, 'block' => '10.0.0.0/24'])->sole()['changes'])->toEqualCanonicalizing([
            ['field' => 'Name', 'old' => 'Server', 'new' => 'Servers'],
            ['field' => 'Used as a whole', 'old' => null, 'new' => 'Yes'],
        ]);
});

it('refuses a VLAN that does not exist', function () {
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-form', section: Section::ispgrid()->id)
        ->set('network', '10.0.0.0/24')->set('vlan', '999999')->call('save')->assertHasErrors('vlan');
});

it('deletes a block and keeps its addresses in the block above', function () {
    addBlock('10.0.0.0/24');
    $block = addBlock('10.0.0.64/27');
    addAddress('10.0.0.70');
    $this->actingAs(staffWith(Abilities::EDIT));

    blockForm()->dispatch('block-delete', block: $block->id)
        ->assertDispatched('modal-open', name: 'ipam-block-delete')
        ->assertSee('Only the block goes. Its 1 address stays, in 10.0.0.0/24 above it.')
        ->call('delete')
        ->assertHasNoErrors()
        ->assertDispatched('block-deleted');

    expect(networks())->toBe(['10.0.0.0/24'])->and(Address::query()->count())->toBe(1)
        ->and(History::for(['section' => Section::ispgrid()->id, 'block' => '10.0.0.64/27'])->sole()['what'])->toBe('IPAM block deleted');
});

it('asks before deleting a top-level block with addresses', function () {
    $block = addBlock('10.0.0.0/24');
    addBlock('10.0.0.64/27');
    addAddress('10.0.0.1', ['hostname' => 'core-1']);
    addAddress('10.0.0.2');
    addAddress('10.0.0.70');
    addAddress('10.0.0.1', section: Section::query()->create(['name' => 'POP B']));
    $this->actingAs(staffWith(Abilities::EDIT));

    $form = blockForm()->dispatch('block-delete', block: $block->id)
        ->assertSee('Delete its 2 addresses too')
        ->call('delete')
        ->assertHasErrors('withAddresses');

    expect(networks())->toBe(['10.0.0.0/24', '10.0.0.64/27']);

    $form->set('withAddresses', true)->call('delete')->assertHasNoErrors();

    // The address in the smaller block and the one in the other section stay.
    expect(networks())->toBe(['10.0.0.64/27'])
        ->and(Address::query()->get()->map(fn (Address $address): string => (string) $address->address)->sort()->values()->all())->toBe(['10.0.0.1', '10.0.0.70'])
        ->and(History::for(['section' => Section::ispgrid()->id, 'block' => '10.0.0.0/24'])->sole()['changes'])->toContain(
            ['field' => 'Addresses', 'old' => '10.0.0.1 core-1, 10.0.0.2', 'new' => null],
        );
});

it('refuses every change without Edit IPAM', function (Closure $change) {
    $block = addBlock('10.0.0.0/24');
    $this->actingAs(staffWith(Abilities::EDIT));
    $form = blockForm()->dispatch('block-form', section: Section::ispgrid()->id)->set('network', '10.0.1.0/24');

    $this->actingAs(staffWith(Abilities::VIEW));
    $change($form, $block)->assertForbidden();

    expect(networks())->toBe(['10.0.0.0/24']);
})->with([
    'open' => [fn (Testable $form, Block $block) => $form->dispatch('block-form', section: $block->section_id)],
    'save' => [fn (Testable $form) => $form->call('save')],
    'open the deletion' => [fn (Testable $form, Block $block) => $form->dispatch('block-delete', block: $block->id)],
    'delete' => [fn (Testable $form) => $form->call('delete')],
]);
