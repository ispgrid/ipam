<?php

use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Import\ImportPlan;
use Ispgrid\Ipam\Import\Mapper;
use Ispgrid\Ipam\Import\PhpIpam;
use Ispgrid\Ipam\Import\RunImport;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;

require_once __DIR__.'/../Phpipam.php';

/**
 * What phpIPAM gives, with some of it changed.
 *
 * @param  array<string, list<array<string, mixed>>>  $instead
 */
function planFor(array $instead = []): ImportPlan
{
    fakePhpIpam();

    return app(Mapper::class)->plan([...(new PhpIpam('https://ipam.example.net', 'ispgrid', 'made-up-code', false))->read(), ...$instead]);
}

function copyAll(array $instead = []): array
{
    return app(RunImport::class)->handle(planFor($instead));
}

/**
 * @return array<string, mixed>
 */
function planned(ImportPlan $plan, string $kind, string $key, string $value): array
{
    return collect($plan->add[$kind])->firstOrFail($key, $value);
}

/**
 * @return list<string>
 */
function lookAt(ImportPlan $plan): array
{
    return array_map(fn (array $row): string => "{$row['what']}: {$row['why']}", $plan->look);
}

it('copies each field to its place', function () {
    $counts = copyAll();

    expect($counts)->toBe(['sections' => 2, 'vlans' => 2, 'blocks' => 7, 'addresses' => 10, 'nats' => 3]);

    $main = Section::ispgrid();
    $servers = Block::query()->where('section_id', $main->id)->where('name', 'Servers')->sole();
    expect((string) $servers->network())->toBe('203.0.113.64/27')
        ->and($servers)->device->toBe('core-1')->every_address->toBeFalse()->whole->toBeFalse()->note->toBe('Rack: R2')
        ->and($servers->vlan?->label())->toBe('200, POP A');

    // "Mark as pool" and "Mark as full".
    expect(Block::query()->where('name', 'CGNAT')->sole())->every_address->toBeTrue()->whole->toBeTrue();

    // The "default" domain is no place.
    expect(Vlan::query()->orderBy('number')->get()->map(fn (Vlan $vlan): array => [$vlan->number, $vlan->place, $vlan->name, $vlan->note])->all())
        ->toBe([[100, '', 'Management', null], [200, 'POP A', 'Servers', 'Behind core-1']]);

    $address = fn (string $number): Address => Address::query()->where('section_id', $main->id)->where('address', address($number)->bytes)->sole();
    expect($address('203.0.113.65'))->state->toBe(AddressState::Gateway)->hostname->toBe('core-1')->note->toBeNull()
        ->and($address('203.0.113.66'))->state->toBe(AddressState::Used)->hostname->toBe('dns-1')->device->toBe('core-1')
        ->and($address('203.0.113.67'))->state->toBe(AddressState::Reserved)->note->toBeNull()
        ->and($address('203.0.113.68'))->state->toBe(AddressState::Reserved)->note->toBe('Status: DHCP')
        ->and($address('203.0.113.69'))->state->toBe(AddressState::Used)->note->toBe('Status: Offline')
        ->and($address('203.0.113.70'))->state->toBe(AddressState::Used)->note->toBe('Status: Lab')
        ->and($address('10.10.0.5'))->hostname->toBe('R&D')
        ->and($address('2001:db8::53'))->hostname->toBe('dns-6');
});

it('keeps what has no field in the note', function () {
    expect(planned(planFor(), 'addresses', 'address', '203.0.113.66')['note'])
        ->toBe('Main DNS; MAC: 00:00:5e:00:53:01; Owner: Meena; Port: ge-0/0/1; Rack 2 Shelf 1; Ticket: A-17');
});

it('keeps a long name in the note', function () {
    $long = str_repeat('Servers of the second floor ', 6);
    $blocks = [['id' => '2', 'sectionId' => '1', 'subnet' => '203.0.113.0', 'mask' => '24', 'description' => $long]];

    $block = planned(planFor(['blocks' => $blocks, 'addresses' => [], 'nats' => []]), 'blocks', 'network', '203.0.113.0/24');

    expect(mb_strlen($block['name']))->toBeLessThanOrEqual(100)->and($block['note'])->toBe(trim($long));
});

it('puts blocks of a VRF in their own section', function () {
    $plan = planFor();

    expect($plan->add['sections'])->toBe(['Main, VRF mgmt', 'POP B'])
        ->and(collect($plan->add['blocks'])->where('network', '10.10.0.0/24')->map(fn (array $block): string => "{$block['section']}: {$block['name']}")->values()->all())
        ->toBe(['Main, VRF mgmt: Management', 'Main: Office', 'POP B: Workshop'])
        ->and(lookAt($plan))->toContain('VRF "mgmt": Its blocks go to a section of their own: "Main, VRF mgmt".');
});

it('leaves folders out and keeps their blocks', function () {
    $networks = array_column(planFor()->add['blocks'], 'network');

    expect($networks)->toBe(['203.0.113.0/24', '203.0.113.64/27', '100.64.0.0/22', '10.10.0.0/24', '10.10.0.0/24', '2001:db8::/64', '10.10.0.0/24']);
});

it('lists what it leaves out', function () {
    expect(lookAt(planFor()))->toBe([
        'VLAN 0: A VLAN number is 1 to 4094. Left out.',
        'VRF "mgmt": Its blocks go to a section of their own: "Main, VRF mgmt".',
        '10.10.0.0/24: Twice in the section Main. The second one is left out.',
        '203.0.113.66: Twice in the section Main. The second one is left out.',
        '203.0.113.200: Its block was deleted in phpIPAM. Left out.',
        'NAT "old mail": Its address was deleted in phpIPAM. Left out.',
    ]);
});

it('lists a block, an address and a VLAN that it cannot read or that are there twice', function () {
    $plan = planFor([
        'blocks' => [['id' => '1', 'sectionId' => '1', 'subnet' => 'printer', 'mask' => '24', 'description' => 'Odd'], ['id' => '2', 'sectionId' => '1', 'subnet' => '10.0.0.0', 'mask' => '24', 'description' => 'Good']],
        'addresses' => [['id' => '1', 'subnetId' => '2', 'ip' => '10.0.0.999']],
        'vlans' => [['id' => '1', 'domainId' => '1', 'number' => '5', 'name' => 'One'], ['id' => '2', 'domainId' => '1', 'number' => '5', 'name' => 'Two']],
        'nats' => [], 'missing' => ['NAT'],
    ]);

    expect(lookAt($plan))->toBe([
        'NAT: This phpIPAM does not give it. Not copied.',
        'VLAN 5: Twice in one place. The second one is left out.',
        'printer/24: Not a block. Left out.',
        '10.0.0.999: Not an address. Left out.',
    ]);
});

it('finds the private side of a NAT entry', function () {
    $plan = planFor();

    expect(planned($plan, 'nats', 'name', 'CGNAT, POP A'))->toMatchArray(['section' => 'Main', 'kind' => 'many-behind-one', 'private' => ['100.64.0.0/22'], 'public' => ['203.0.113.90'], 'device' => 'core-1', 'note' => 'Since 2025', 'protocol' => null])
        ->and(planned($plan, 'nats', 'name', 'dns-1'))->toMatchArray(['kind' => 'one-to-one', 'private' => ['10.10.0.5'], 'public' => ['203.0.113.66']])
        // Written the other way round in phpIPAM: the ports go with their side.
        ->and(planned($plan, 'nats', 'name', 'Camera server'))->toMatchArray(['kind' => 'port-forward', 'private' => ['10.10.0.5'], 'public' => ['203.0.113.67'], 'publicPorts' => '8443', 'privatePorts' => '443', 'protocol' => 'tcp/udp']);
});

it('copies a forward without a port as one to one, and leaves out what cannot be right', function () {
    $nat = fn (array $details): array => $details + ['id' => '1', 'src' => '{"ipaddresses":["9"]}', 'dst' => '{"ipaddresses":["2"]}'];
    $plan = planFor(['nats' => [
        $nat(['name' => 'all ports', 'type' => 'destination']),
        $nat(['name' => 'uneven', 'type' => 'static', 'src' => '{"subnets":["4"]}']),
        $nat(['name' => 'half', 'type' => 'source', 'dst' => '']),
    ]]);

    expect(array_column($plan->add['nats'], 'kind', 'name'))->toBe(['all ports' => 'one-to-one'])
        ->and(array_slice(lookAt($plan), -2))->toBe([
            'NAT "uneven": One to one needs the same number of addresses on both sides: 1,024 and 1. Left out.',
            'NAT "half": One of its sides is empty. Left out.',
        ]);
});

it('keeps the ports and the policy of NAT entries that have no field for them', function () {
    $nat = ['id' => '1', 'src' => '{"subnets":["4"]}', 'dst' => '{"ipaddresses":["11"]}', 'policy' => 'Yes', 'policy_dst' => '198.51.100.0/24', 'dst_port' => '8080'];

    expect(planFor(['nats' => [$nat + ['name' => 'web only', 'type' => 'source']]])->add['nats'][0])
        ->toMatchArray(['kind' => 'many-behind-one', 'publicPorts' => null, 'note' => 'Port: 8080; Policy: 198.51.100.0/24']);
});

it('copies one to one with a port as a port forward', function () {
    $nat = ['id' => '1', 'name' => 'web', 'type' => 'static', 'src' => '{"ipaddresses":["9"]}', 'dst' => '{"ipaddresses":["2"]}', 'dst_port' => '80'];

    expect(planFor(['nats' => [$nat]])->add['nats'][0])->toMatchArray(['kind' => 'port-forward', 'publicPorts' => '80', 'privatePorts' => '80']);
});

it('leaves out a second forward of the same port', function () {
    $nat = ['type' => 'destination', 'src' => '{"ipaddresses":["2"]}', 'dst' => '{"ipaddresses":["9"]}', 'src_port' => '53'];
    $plan = planFor(['nats' => [$nat + ['id' => '1', 'name' => 'DNS over UDP'], ['dst_port' => '5353'] + $nat + ['id' => '2', 'name' => 'DNS over TCP']]]);

    expect($plan->add['nats'])->toHaveCount(1)
        ->and(lookAt($plan))->toContain('NAT "DNS over TCP": The same port is already forwarded by "DNS over UDP", and phpIPAM does not say which one is TCP or UDP. Left out.');
});

it('keeps a NAT entry with the public side when its sides are in different sections', function () {
    $nat = ['id' => '1', 'name' => 'workshop', 'type' => 'static', 'src' => '{"ipaddresses":["10"]}', 'dst' => '{"ipaddresses":["2"]}'];
    $plan = planFor(['nats' => [$nat]]);

    expect($plan->add['nats'][0]['section'])->toBe('Main')
        ->and(lookAt($plan))->toContain('NAT "workshop": Its two sides are in different sections. It goes to Main.');
});

it('gives sections names that fit and differ', function () {
    $long = str_repeat('Customers of the north ', 4);
    $plan = planFor(['sections' => [['id' => '1', 'name' => "{$long}A"], ['id' => '2', 'name' => "{$long}B"], ['id' => '3', 'name' => 'MAIN']], 'blocks' => [], 'addresses' => [], 'nats' => []]);

    expect($plan->add['sections'])->toHaveCount(2)
        ->and(array_map(mb_strlen(...), $plan->add['sections']))->each->toBeLessThanOrEqual(60)
        ->and($plan->add['sections'][1])->toEndWith(' 2')
        ->and($plan->present['sections'])->toBe(1);
});

it('takes names that differ only by an accent for one name, as the database does', function (string $name, string $other) {
    $counts = copyAll([
        'sections' => [['id' => '1', 'name' => $name], ['id' => '2', 'name' => $other]], 'blocks' => [], 'addresses' => [], 'nats' => [],
        'places' => [['id' => '1', 'name' => $name], ['id' => '2', 'name' => $other]],
        'vlans' => [['id' => '1', 'number' => '100', 'domainId' => '1', 'name' => 'A'], ['id' => '2', 'number' => '100', 'domainId' => '2', 'name' => 'B']],
    ]);

    expect($counts)->toMatchArray(['sections' => 2, 'vlans' => 1])
        ->and(Section::query()->orderBy('id')->pluck('name')->all())->toBe(['Main', $name, "{$other} 2"]);
})->with([['Büro', 'Buro'], ['Straße', 'STRASSE'], ['São Paulo', 'Sao Paulo']]);

it('keeps names in other scripts apart', function () {
    expect(copyAll(['sections' => [['id' => '1', 'name' => 'दिल्ली'], ['id' => '2', 'name' => 'दिल्ला']], 'blocks' => [], 'addresses' => [], 'nats' => []])['sections'])->toBe(2)
        ->and(Section::query()->orderBy('id')->pluck('name')->all())->toBe(['Main', 'दिल्ली', 'दिल्ला']);
});

it('cuts a note that is too long and says so', function () {
    $plan = planFor(['addresses' => [['id' => '1', 'subnetId' => '2', 'ip' => '203.0.113.9', 'note' => str_repeat('long ', 500)]], 'nats' => []]);

    expect(mb_strlen((string) $plan->add['addresses'][0]['note']))->toBe(2000)
        ->and(lookAt($plan))->toContain('203.0.113.9: Its note is too long. The end is left out.');
});

it('adds only what is missing the second time and overwrites nothing', function () {
    copyAll();
    Block::query()->where('name', 'Servers')->sole()->update(['name' => 'Renamed here']);
    Address::query()->where('hostname', 'dns-1')->sole()->update(['hostname' => 'changed here']);
    Address::query()->where('hostname', 'cgnat-1')->sole()->delete();

    $plan = planFor();

    expect(array_map(count(...), $plan->add))->toBe(['sections' => 0, 'vlans' => 0, 'blocks' => 0, 'addresses' => 1, 'nats' => 0])
        ->and($plan->present)->toBe(['sections' => 3, 'vlans' => 2, 'blocks' => 7, 'addresses' => 9, 'nats' => 3]);

    app(RunImport::class)->handle($plan);

    expect(Block::query()->where('name', 'Renamed here')->count())->toBe(1)
        ->and(Address::query()->where('hostname', 'changed here')->count())->toBe(1)
        ->and(Address::query()->where('hostname', 'cgnat-1')->count())->toBe(1);
});

it('saves nothing when one row fails', function () {
    $plan = planFor();
    $broken = new ImportPlan([...$plan->add, 'nats' => [...$plan->add['nats'], ['section' => 'Nowhere'] + $plan->add['nats'][0]]], $plan->present, $plan->look);

    expect(fn () => app(RunImport::class)->handle($broken))->toThrow(UnexpectedValueException::class)
        ->and(Section::query()->count())->toBe(1)
        ->and(Block::query()->count() + Address::query()->count() + Vlan::query()->count() + Nat::query()->count())->toBe(0);
});

it('marks imported addresses in ISPGrid\'s ranges', function () {
    ispgridRange('203.0.113.64/28', gateway: '203.0.113.65');
    takeOutInIspgrid('203.0.113.68');

    expect(array_values(array_filter(lookAt(planFor()), fn (string $line): bool => str_contains($line, '"Check"'))))->toBe([
        '203.0.113.66: ISPGrid gives this address to customers. It is copied, and marked "Check".',
        '203.0.113.67: ISPGrid gives this address to customers. It is copied, and marked "Check".',
        '203.0.113.69: ISPGrid gives this address to customers. It is copied, and marked "Check".',
        '203.0.113.70: ISPGrid gives this address to customers. It is copied, and marked "Check".',
    ]);
});

it('writes one line in the history', function () {
    $this->actingAs(staffWith('edit-ipam'));

    copyAll();

    expect(History::for(['imported' => true])->map(fn (array $entry): string => "{$entry['what']} {$entry['item']}: {$entry['details']}")->all())
        ->toBe(['IPAM data brought over phpIPAM: Sections: 2, VLANs: 2, Blocks: 7, Addresses: 10, NAT entries: 3']);
});

it('survives the trip through the cache', function () {
    $plan = planFor();

    expect(ImportPlan::unpack($plan->pack()))->toEqual($plan);
});
