<?php

use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Nat\Ports;
use Ispgrid\Ipam\Nat\Protocol;
use Ispgrid\Ipam\Tree\BlockTree;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function natForm(?Nat $entry = null, ?Section $section = null): Testable
{
    return Livewire::test('ipam::nat-form')->dispatch('nat-form', section: ($section ?? Section::ispgrid())->id, id: $entry?->id);
}

function addOneToOne(string $private, string $public, string $name = '', ?Section $section = null): Nat
{
    return Nat::add($section ?? Section::ispgrid(), ['kind' => Kind::OneToOne, 'name' => $name], [span($private)], [span($public)]);
}

function addForward(string $private, string $public, string $port = '8443', string $name = ''): Nat
{
    return Nat::add(Section::ispgrid(), ['kind' => Kind::PortForward, 'name' => $name, 'protocol' => Protocol::Tcp, 'publicPorts' => Ports::parse($port), 'privatePorts' => Ports::parse('443')], [span($private)], [span($public)]);
}

/**
 * @return list<string>
 */
function sides(Nat $entry, string $side): array
{
    return $entry->sides()->where('side', $side)->orderBy('id')->get()->map(fn (NatSide $one): string => (string) $one->span())->all();
}

it('records each kind', function (string $kind, string $private, string $public, array $ports, array $privateSides, array $publicSides) {
    $this->actingAs(staffWith(Abilities::EDIT));

    natForm()->assertDispatched('modal-open', name: 'ipam-nat-form')
        ->set('kind', $kind)->set('private', $private)->set('public', $public)
        ->set($ports)
        ->set('name', ' Camera server ')->set('device', 'core-1')->set('note', 'Ordered by Meena')
        ->call('save')->assertHasNoErrors()
        ->assertDispatched('nats-changed')->assertDispatched('toast', message: 'NAT entry added.', variant: 'success');

    $entry = Nat::query()->sole();

    expect($entry->kind->value)->toBe($kind)
        ->and($entry)->name->toBe('Camera server')->device->toBe('core-1')->note->toBe('Ordered by Meena')
        ->and(sides($entry, 'private'))->toBe($privateSides)
        ->and(sides($entry, 'public'))->toBe($publicSides)
        ->and((string) $entry->publicPorts())->toBe($ports['publicPorts'] ?? '')
        ->and((string) $entry->privatePorts())->toBe($ports['privatePorts'] ?? '')
        ->and($entry->protocol?->value)->toBe($ports['protocol'] ?? null);
})->with([
    'one to one' => ['one-to-one', '10.10.0.5', ' 203.0.113.66 ', [], ['10.10.0.5'], ['203.0.113.66']],
    'many behind one' => ['many-behind-one', '100.64.0.0/22, 100.64.8.0/22', '203.0.113.90 - 203.0.113.92', [], ['100.64.0.0/22', '100.64.8.0/22'], ['203.0.113.90-203.0.113.92']],
    'port forward' => ['port-forward', '10.10.0.20', '203.0.113.67', ['protocol' => 'tcp/udp', 'publicPorts' => '8000-8010', 'privatePorts' => '9000-9010'], ['10.10.0.20'], ['203.0.113.67']],
]);

it('takes the public port for the private side when that is left empty', function () {
    $this->actingAs(staffWith(Abilities::EDIT));

    natForm()->set('kind', 'port-forward')->set('private', '10.10.0.20')->set('public', '203.0.113.67')->set('publicPorts', '8443')->call('save')->assertHasNoErrors();

    expect((string) Nat::query()->sole()->privatePorts())->toBe('8443');
});

it('forgets the ports of an entry that is no longer a port forward', function () {
    $entry = addForward('10.10.0.20', '203.0.113.67');
    $this->actingAs(staffWith(Abilities::EDIT));

    natForm($entry)->assertSet('publicPorts', '8443')->set('kind', 'one-to-one')->call('save')->assertHasNoErrors();

    expect($entry->refresh())->protocol->toBeNull()->public_port_first->toBeNull()->private_port_last->toBeNull();
});

it('says what is wrong', function (array $fields, string $field, string $message) {
    addForward('10.10.0.20', '203.0.113.67', name: 'Camera server');
    $this->actingAs(staffWith(Abilities::EDIT));

    natForm()->set(['kind' => 'port-forward', 'private' => '10.10.0.21', 'public' => '203.0.113.67', 'publicPorts' => '8444', ...$fields])
        ->call('save')->assertHasErrors($field)->assertSee($message);

    expect(Nat::query()->count())->toBe(1);
})->with([
    'no private side' => [['private' => ' '], 'private', 'Write at least one address.'],
    'no public side' => [['public' => ''], 'public', 'Write at least one address.'],
    'not an address' => [['private' => '10.10.0.21, printer'], 'private', 'printer is not an address, a block or a range.'],
    'a range backwards' => [['public' => '203.0.113.91-203.0.113.90'], 'public', '203.0.113.91-203.0.113.90 is not an address, a block or a range.'],
    'a port that does not exist' => [['publicPorts' => '65536'], 'publicPorts', 'A port is a number from 1 to 65535, or a range such as 8000-8010.'],
    'no public port' => [['publicPorts' => ''], 'publicPorts', 'A port is a number from 1 to 65535, or a range such as 8000-8010.'],
    'private ports backwards' => [['privatePorts' => '90-80'], 'privatePorts', 'A port is a number from 1 to 65535, or a range such as 8000-8010.'],
    'a port that is taken' => [['publicPorts' => '8443'], 'publicPorts', 'Port 8443 of 203.0.113.67 is already forwarded: Camera server.'],
    'different sizes' => [['kind' => 'one-to-one', 'private' => '10.10.0.0/30'], 'public', 'One to one needs the same number of addresses on both sides: 4 and 1.'],
]);

it('changes and deletes an entry', function () {
    $entry = addOneToOne('10.10.0.5', '203.0.113.66', 'dns-1');
    $this->actingAs(staffWith(Abilities::EDIT));

    natForm($entry)->assertSet('private', '10.10.0.5')->assertSet('public', '203.0.113.66')->assertSet('kind', 'one-to-one')
        ->set('private', '10.10.0.0/30')->set('public', '203.0.113.68-203.0.113.71')->set('name', 'dns')
        ->call('save')->assertHasNoErrors()->assertDispatched('toast', message: 'NAT entry saved.', variant: 'success');

    expect(sides($entry, 'private'))->toBe(['10.10.0.0/30'])->and(sides($entry, 'public'))->toBe(['203.0.113.68/30'])
        ->and(NatSide::query()->count())->toBe(2);

    natForm($entry)->assertSee('IPAM NAT entry changed')->call('delete')
        ->assertDispatched('nats-changed')->assertDispatched('toast', message: 'NAT entry deleted.', variant: 'success');

    expect(Nat::query()->count())->toBe(0)->and(NatSide::query()->count())->toBe(0)
        ->and(History::for(['section' => Section::ispgrid()->id, 'nat' => $entry->id])->pluck('details')->all())->toBe([
            'Name: dns → None, Kind: One to one → None, Private side: 10.10.0.0/30 → None, Public side: 203.0.113.68/30 → None',
            'Name: dns-1 → dns, Private side: 10.10.0.5 → 10.10.0.0/30, Public side: 203.0.113.66 → 203.0.113.68/30',
        ]);
});

it('lists the entries of a section in a tab', function () {
    addOneToOne('10.10.0.5', '203.0.113.66', 'dns-1');
    addForward('10.10.0.20', '203.0.113.67', '8000-8010', 'Camera server');
    Nat::add(Section::ispgrid(), ['kind' => Kind::ManyBehindOne, 'device' => 'cgnat-1'], [span('100.64.0.0/22')], [span('203.0.113.90-203.0.113.91')]);
    $other = Section::query()->create(['name' => 'POP B']);
    addOneToOne('10.99.0.5', '203.0.113.99', section: $other);
    $this->actingAs(staffWith(Abilities::VIEW));

    $this->get('/ipam?tab=nat')->assertOk()
        ->assertSeeInOrder([
            'Many behind one', '100.64.0.0/22', '203.0.113.90 to .91', 'cgnat-1',
            'One to one', '10.10.0.5', '203.0.113.66', 'dns-1',
            'Port forward', '10.10.0.20, port 443', '203.0.113.67, TCP port 8000 to 8010', 'Camera server',
        ])
        ->assertSee('This is a record. It does not change the router.')->assertDontSee('10.99.0.5')->assertDontSee('Add NAT');
    $this->get("/ipam?tab=nat&section={$other->id}")->assertSee('10.99.0.5')->assertDontSee('10.10.0.5');
});

it('shows an entry on both addresses and on their blocks', function () {
    $servers = addBlock('203.0.113.64/27');
    $management = addBlock('10.10.0.0/24');
    $elsewhere = addBlock('10.20.0.0/24');
    $public = addAddress('203.0.113.66', ['hostname' => 'dns-1']);
    $private = addAddress('10.10.0.5', ['hostname' => 'dns-1-lan']);
    addOneToOne('10.10.0.5', '203.0.113.66', 'dns-1 outside');
    $this->actingAs(staffWith(Abilities::VIEW));

    $page = fn (Block $block): Testable => Livewire::test('ipam::block', ['block' => $block->id]);
    $page($servers)->assertSeeInOrder(['203.0.113.66', 'NAT, one to one: 10.10.0.5', 'dns-1 outside']);
    $page($management)->assertSeeInOrder(['10.10.0.5', 'NAT, one to one: 203.0.113.66', 'dns-1 outside']);
    $page($elsewhere)->assertDontSee('dns-1 outside');

    $form = fn (int $id, string $within): Testable => Livewire::test('ipam::address-form')->dispatch('address-form', section: Section::ispgrid()->id, within: $within, id: $id);
    $form($public->id, '203.0.113.64/27')->assertSeeTextInOrder(['One to one:', '10.10.0.5', 'dns-1 outside']);
    $form($private->id, '10.10.0.0/24')->assertSeeTextInOrder(['One to one:', '203.0.113.66']);
});

it('finds what touches some addresses, in one section', function () {
    $wide = Nat::add(Section::ispgrid(), ['kind' => Kind::ManyBehindOne], [span('100.64.0.0/22')], [span('203.0.113.90')]);
    addOneToOne('10.10.0.5', '203.0.113.66');
    addOneToOne('10.10.0.5', '203.0.113.90', section: Section::query()->create(['name' => 'POP B']));

    expect(Nat::touching(Section::ispgrid(), span('100.64.2.9'))->modelKeys())->toBe([$wide->id])
        ->and(Nat::touching(Section::ispgrid(), span('203.0.113.80/28'))->modelKeys())->toBe([$wide->id])
        ->and(Nat::touching(Section::ispgrid(), span('10.10.0.6')))->toBeEmpty();
});

it('counts the public addresses of NAT as used and never offers them', function () {
    $block = addBlock('203.0.113.64/27');
    addAddress('203.0.113.65');
    addOneToOne('10.10.0.5', '203.0.113.65', 'router');
    addForward('10.10.0.20', '203.0.113.66', '80', 'web-1');
    addForward('10.10.0.21', '203.0.113.66', '443', 'web-2');
    $lan = addBlock('10.10.0.0/24');
    $this->actingAs(staffWith(Abilities::VIEW));

    $tree = BlockTree::for(Section::ispgrid());

    expect((string) $tree->nextAddress($tree->node(block('203.0.113.64/27'))))->toBe('203.0.113.67')
        ->and($tree->node(block('203.0.113.64/27'))->used)->toBe(2)
        // A private address is in use only when it is written down: the entry says nothing about the device.
        ->and($tree->node(block('10.10.0.0/24'))->used)->toBe(0);

    Livewire::test('ipam::block', ['block' => $block->id])->assertSee('2 of 30 used')
        ->assertSeeInOrder(['203.0.113.65', 'Used', '203.0.113.66', 'Used', 'NAT, port 80: 10.10.0.20', 'NAT, port 443: 10.10.0.21', '203.0.113.67 to .94', '28 free']);
    Livewire::test('ipam::block', ['block' => $lan->id])->assertSee('254 free');
});

it('says when NAT still uses an address that is deleted', function () {
    addBlock('203.0.113.64/27');
    $record = addAddress('203.0.113.66');
    addOneToOne('10.10.0.5', '203.0.113.66', 'dns-1');
    $this->actingAs(staffWith(Abilities::EDIT));

    Livewire::test('ipam::address-form')->dispatch('address-form', section: $record->section_id, within: '203.0.113.64/27', id: $record->id)
        ->call('delete')->assertDispatched('toast', message: '203.0.113.66 deleted. A NAT entry still uses it: dns-1.', variant: 'success');
});

it('stops an open form when the box is taken away', function (string $action) {
    $entry = addOneToOne('10.10.0.5', '203.0.113.66', 'dns-1');
    $staff = staffWith(Abilities::EDIT);
    $this->actingAs($staff);
    $form = natForm($entry)->set('name', 'changed');

    $staff->roles->first()->syncPermissions([Abilities::VIEW]);
    $this->actingAs($staff->fresh());

    $form->call($action)->assertForbidden();
    expect($entry->refresh()->name)->toBe('dns-1');
})->with(['save', 'delete']);

it('lets only staff with Edit IPAM change something', function () {
    $entry = addOneToOne('10.10.0.5', '203.0.113.66', 'dns-1');
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::nat-form')->assertForbidden();
    Livewire::test('ipam::nats', ['section' => $entry->section_id])->assertOk()->assertSee('dns-1');

    $this->actingAs(staffWith());
    Livewire::test('ipam::nats', ['section' => $entry->section_id])->assertForbidden();
    Livewire::test('ipam::nat-form')->assertForbidden();

    expect(Nat::query()->count())->toBe(1);
});
