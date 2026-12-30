<?php

use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Search;
use Livewire\Livewire;

/**
 * @return list<string> "Kind | title | text" of every row
 */
function found(string $text, string ...$boxes): array
{
    $result = app(Search::class)->find($text, staffWith(Abilities::VIEW, ...$boxes));

    return array_map(fn (array $row): string => "{$row['kind']} | {$row['title']} | {$row['text']}", $result['rows']);
}

it('finds an address with its blocks and NAT', function (string $text) {
    $vlan = Vlan::query()->create(['number' => 200, 'place' => 'POP A']);
    addBlock('203.0.113.0/24', ['name' => 'Public']);
    addBlock('203.0.113.64/27', ['name' => 'Servers', 'vlan_id' => $vlan->id]);
    addAddress('203.0.113.90', ['hostname' => 'cgnat-1', 'note' => 'Rack 2']);
    Nat::add(Section::ispgrid(), ['kind' => Kind::ManyBehindOne, 'name' => 'CGNAT, POP A'], [span('100.64.0.0/22')], [span('203.0.113.90')]);

    expect(found($text))->toBe([
        'Address | 203.0.113.90 | Used, cgnat-1, Rack 2',
        'Sits in | 203.0.113.64/27 | Servers, VLAN 200, inside 203.0.113.0/24',
        'NAT | 100.64.0.0/22 → 203.0.113.90 | Many behind one, CGNAT, POP A',
    ]);
})->with(['203.0.113.90', ' 203.0.113.90 ', '203.0.113.90/32']);

it('finds an IPv6 address in any spelling', function () {
    addBlock('2001:db8::/64', ['name' => 'Servers']);
    addAddress('2001:db8::5', ['state' => AddressState::Reserved]);

    expect(found('2001:DB8:0:0::0005'))->toBe(['Address | 2001:db8::5 | Reserved', 'Sits in | 2001:db8::/64 | Servers']);
});

it('says that an address is free', function () {
    addBlock('10.0.0.0/24', ['name' => 'Office']);

    expect(found('10.0.0.9'))->toBe(['Address | 10.0.0.9 | Free', 'Sits in | 10.0.0.0/24 | Office'])
        ->and(found('10.0.1.9'))->toBe([]);
});

it('says who has an address of ISPGrid', function () {
    addBlock('203.0.113.0/24', ['name' => 'Public']);
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1', name: 'Static customers');
    giveToCustomer('203.0.113.2', 'ravi.kumar');
    $sits = 'Sits in | 203.0.113.0/26 | Static customers, inside 203.0.113.0/24';

    expect(found('203.0.113.2', 'view-customers'))->toBe(['Customer | 203.0.113.2 | ravi.kumar, From ISPGrid', $sits])
        ->and(found('203.0.113.2'))->toBe(['Customer | 203.0.113.2 | From ISPGrid', $sits])
        ->and(found('203.0.113.1'))->toBe(['Address | 203.0.113.1 | Gateway, From ISPGrid', $sits])
        ->and(found('203.0.113.9'))->toBe(['Address | 203.0.113.9 | Free, For ISPGrid\'s customers', $sits]);
});

it('finds blocks and what is in them by a block or the start of an address', function () {
    addBlock('203.0.113.0/24', ['name' => 'Public']);
    addBlock('203.0.113.64/27', ['name' => 'Servers']);
    addBlock('198.51.100.0/24', ['name' => 'Other']);
    ispgridRange('203.0.113.0/26', name: 'Static customers');
    addAddress('203.0.113.90', ['hostname' => 'cgnat-1']);

    $inside = ['Block | 203.0.113.0/24 | Public', 'Block | 203.0.113.0/26 | Static customers, ISPGrid', 'Block | 203.0.113.64/27 | Servers', 'Address | 203.0.113.90 | Used, cgnat-1'];

    expect(found('203.0.113.0/24'))->toBe($inside)
        ->and(found('203.0.113'))->toBe($inside)
        ->and(found('203.0.113.'))->toBe($inside)
        ->and(found('203.0'))->toBe($inside)
        ->and(found('203.0.113.80/28'))->toBe(['Sits in | 203.0.113.64/27 | Servers, inside 203.0.113.0/24', 'Address | 203.0.113.90 | Used, cgnat-1']);
});

it('finds by name, hostname, device, note and VLAN number', function () {
    $vlan = Vlan::query()->create(['number' => 200, 'place' => 'POP A', 'name' => 'Servers', 'note' => 'Behind the olt']);
    addBlock('10.10.0.0/24', ['name' => 'OLT management', 'vlan_id' => $vlan->id]);
    addBlock('10.20.0.0/24', ['name' => 'Cameras', 'device' => 'olt-9']);
    addAddress('10.10.0.80', ['hostname' => 'olt-1']);
    addAddress('10.10.0.81', ['hostname' => 'switch', 'note' => 'Uplink of olt-1']);
    addAddress('10.10.0.82', ['hostname' => 'printer']);
    ispgridRange('203.0.113.0/26', name: 'Customers of OLT 3');
    Nat::add(Section::ispgrid(), ['kind' => Kind::OneToOne, 'device' => 'olt-1'], [span('10.10.0.80')], [span('203.0.113.99')]);

    expect(found('olt'))->toBe([
        'Block | 10.10.0.0/24 | OLT management, VLAN 200',
        'Block | 10.20.0.0/24 | Cameras, olt-9',
        'Block | 203.0.113.0/26 | Customers of OLT 3, ISPGrid',
        'Address | 10.10.0.80 | Used, olt-1',
        'Address | 10.10.0.81 | Used, switch, Uplink of olt-1',
        'VLAN | 200, POP A | Servers, Behind the olt, 10.10.0.0/24',
        'NAT | 10.10.0.80 → 203.0.113.99 | One to one, olt-1',
    ])->and(found('200'))->toBe(['VLAN | 200, POP A | Servers, Behind the olt, 10.10.0.0/24'])
        ->and(found('20'))->toBe([]);
});

it('finds a customer\'s static IP by username, not without View customers', function () {
    ispgridRange('203.0.113.0/26');
    giveToCustomer('203.0.113.2', 'ravi.kumar');
    giveToCustomer('203.0.113.3', 'meena.stores');

    expect(found('RAVI', 'view-customers'))->toBe(['Customer | 203.0.113.2 | ravi.kumar, From ISPGrid'])
        ->and(found('ravi'))->toBe([]);
});

it('finds a customer\'s static IP by full name', function () {
    ispgridRange('203.0.113.0/26');
    giveToCustomer('203.0.113.2', 'cust-7', 'Ravi Kumar');
    giveToCustomer('203.0.113.3', 'cust-8', 'Meena Gupta');

    expect(found('ravi k', 'view-customers'))->toBe(['Customer | 203.0.113.2 | Ravi Kumar, cust-7, From ISPGrid'])
        ->and(found('203.0.113.3', 'view-customers')[0])->toBe('Customer | 203.0.113.3 | Meena Gupta, cust-8, From ISPGrid')
        ->and(found('ravi k'))->toBe([])
        ->and(implode(' ', found('203.0.113.3')))->not->toContain('Meena');
});

it('searches every section and names it', function () {
    $other = Section::query()->create(['name' => 'POP B']);
    addBlock('10.0.0.0/24', ['name' => 'Office']);
    addBlock('10.0.0.0/24', ['name' => 'Workshop'], $other);
    ispgridRange('203.0.113.0/26');

    expect(array_column(app(Search::class)->find('10.0.0.9', staffWith(Abilities::VIEW))['rows'], 'section'))->toBe(['Main', 'Main', 'POP B', 'POP B'])
        // ISPGrid's ranges are in one section only.
        ->and(array_unique(array_column(app(Search::class)->find('203.0.113.9', staffWith(Abilities::VIEW))['rows'], 'section')))->toBe(['Main']);
});

it('treats % and _ as plain text', function () {
    addAddress('10.0.0.1', ['hostname' => 'a_b']);
    addAddress('10.0.0.2', ['hostname' => 'axb']);
    addAddress('10.0.0.3', ['hostname' => '100%']);

    expect(found('a_b'))->toBe(['Address | 10.0.0.1 | Used, a_b'])
        ->and(found('%'))->toBe(['Address | 10.0.0.3 | Used, 100%'])
        ->and(found('\\'))->toBe([]);
});

it('shows twenty of each and says that there are more', function () {
    foreach (range(1, 21) as $host) {
        addAddress("10.0.0.{$host}", ['hostname' => "olt-{$host}"]);
    }

    $staff = staffWith(Abilities::VIEW);
    $all = app(Search::class)->find('olt', $staff);

    expect($all['rows'])->toHaveCount(20)->and($all['more'])->toBeTrue()
        ->and(app(Search::class)->find('olt-2', $staff)['more'])->toBeFalse();
});

it('works with an ISPGrid that is too old', function () {
    addBlock('10.0.0.0/24', ['name' => 'Office']);
    $this->app->bind(IspgridRanges::class, fn () => new IspgridRanges(null));

    expect(found('10.0.0.9', 'view-customers'))->toHaveCount(2)->and(found('office', 'view-customers'))->toHaveCount(1);
});

it('shows what it finds instead of the tabs, and says when nothing matches', function () {
    $block = addBlock('10.0.0.0/24', ['name' => 'Office']);
    $record = addAddress('10.0.0.5', ['hostname' => 'printer']);
    $this->actingAs(staffWith(Abilities::VIEW));

    $page = Livewire::test('ipam::overview')->set('search', '10.0.0.5')
        ->assertSeeInOrder(['Address', '10.0.0.5', 'Used, printer', 'Sits in', 'Office'])->assertSee('10.0.0.0/24')
        ->assertSee(route('ipam.blocks.show', $block), false)
        ->assertDontSee('VLANs');
    $page->set('search', 'scanner')->assertSee('Nothing found for "scanner".')
        ->set('search', '  ')->assertDontSee('Nothing found')->assertSee('VLANs');

    $this->get('/ipam?q=printer')->assertOk()->assertSee("id: {$record->id}", false);
});

it('says to type more when there is too much', function () {
    foreach (range(1, 21) as $host) {
        addAddress("10.0.0.{$host}", ['hostname' => 'olt']);
    }
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::overview')->set('search', 'olt')->assertSee('There is more. Type more to narrow it down.');
});
