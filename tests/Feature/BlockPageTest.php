<?php

use App\Models\Ip;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function blockPage(Block $block): Testable
{
    return Livewire::test('ipam::block', ['block' => $block->id]);
}

it('opens from the list, for staff with the box only', function () {
    $block = addBlock('10.0.0.0/24', ['name' => 'Servers']);
    $range = ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');

    $this->actingAs(staffWith(Abilities::VIEW));
    $this->get('/ipam')->assertSee("/ipam/blocks/{$block->id}\"", false)->assertSee("/ipam/ranges/{$range->id}\"", false);
    $this->get("/ipam/blocks/{$block->id}")->assertOk()->assertSee('10.0.0.0/24')->assertSee('Servers');
    $this->get("/ipam/ranges/{$range->id}")->assertOk()->assertSee('203.0.113.0/26')->assertSee(route('ip-ranges.show', $range), false);
    $this->get('/ipam/blocks/999999')->assertNotFound();
    $this->get('/ipam/ranges/999999')->assertNotFound();

    $this->actingAs(staffWith());
    $this->get("/ipam/blocks/{$block->id}")->assertForbidden();
    $this->get("/ipam/ranges/{$range->id}")->assertForbidden();
});

it('shows what is known about a block', function () {
    $vlan = Vlan::query()->create(['number' => 200, 'place' => 'POP A']);
    addBlock('203.0.113.0/24');
    $block = addBlock('203.0.113.64/27', ['name' => 'Servers', 'vlan_id' => $vlan->id, 'device' => 'core-1', 'note' => 'Rack 2']);
    addAddress('203.0.113.65', ['state' => AddressState::Gateway, 'hostname' => 'core-1']);
    $this->actingAs(staffWith(Abilities::VIEW));

    blockPage($block)->assertSeeInOrder([
        '203.0.113.0/24', '203.0.113.64/27', 'Servers', 'Rack 2',
        'How full', '1 of 30 used', 'Next free', '203.0.113.66', 'VLAN', '200, POP A', 'Router or device', 'core-1',
    ]);
});

it('shows free stretches as one row', function () {
    $block = addBlock('203.0.113.64/27');
    addAddress('203.0.113.65', ['state' => AddressState::Gateway, 'hostname' => 'core-1']);
    addAddress('203.0.113.66', ['hostname' => 'dns-1', 'device' => 'rack-2', 'note' => 'Main resolver']);
    addAddress('203.0.113.82', ['state' => AddressState::Reserved, 'hostname' => 'olt-3']);
    addAddress('203.0.113.84');
    $this->actingAs(staffWith(Abilities::VIEW));

    blockPage($block)->assertSeeInOrder([
        '203.0.113.65', 'Gateway', 'core-1',
        '203.0.113.66', 'Used', 'dns-1', 'rack-2', 'Main resolver',
        '203.0.113.67 to .81', '15 free',
        '203.0.113.82', 'Reserved', 'olt-3',
        '203.0.113.83', '1 free',
        '203.0.113.84',
        '203.0.113.85 to .94', '10 free',
    ])->assertDontSee('203.0.113.95');
});

it('shows IPv6 stretches without a number', function () {
    $block = addBlock('2001:db8::/64');
    addAddress('2001:db8::53', ['hostname' => 'dns-1']);
    $this->actingAs(staffWith(Abilities::VIEW));

    blockPage($block)->assertSee('1 used')
        ->assertSeeInOrder(['2001:db8:: to 2001:db8::52', '83 free', '2001:db8::53', 'dns-1', '2001:db8::54 to 2001:db8::ffff:ffff:ffff:ffff', 'Free']);
});

it('shows a hundred rows a page', function () {
    $block = addBlock('10.0.0.0/23', ['every_address' => true]);

    foreach (range(0, 119) as $host) {
        addAddress("10.0.0.{$host}", ['hostname' => "host-{$host}."]);
    }

    $this->actingAs(staffWith(Abilities::VIEW));

    blockPage($block)->assertSee('host-99.')->assertDontSee('host-100.')->assertDontSee('392 free')
        ->call('gotoPage', 2)->assertSee('host-100.')->assertSee('10.0.0.120 to 10.0.1.255')->assertSee('392 free')->assertDontSee('host-99.');
});

it('shows the blocks inside, and only the addresses that are in none of them', function () {
    $block = addBlock('10.0.0.0/24');
    addBlock('10.0.0.0/26', ['name' => 'Office']);
    addAddress('10.0.0.5', ['hostname' => 'in-office']);
    addAddress('10.0.0.200', ['hostname' => 'outside']);
    $this->actingAs(staffWith(Abilities::EDIT));

    blockPage($block)->assertSee('64 of 256 in blocks')->assertSee('Office')->assertSee('192 addresses free')->assertSee('Add block here')
        ->assertSee('outside')->assertDontSee('in-office')->assertDontSee('10.0.0.201 to');
});

it('lists what is recorded in a block that is used as a whole, and nothing as free', function () {
    $block = addBlock('100.64.0.0/22', ['whole' => true]);
    addAddress('100.64.0.1', ['hostname' => 'cgnat-1']);
    $this->actingAs(staffWith(Abilities::VIEW));

    blockPage($block)->assertSee('Used as a whole')->assertSee('cgnat-1')->assertDontSee('100.64.0.2 to');
});

it('shows a customer\'s static IP by itself', function () {
    $range = ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');
    $account = giveToCustomer('203.0.113.2', 'ravi.kumar');
    Ip::query()->where('address', '203.0.113.3')->sole()->update(['is_used' => true]);
    takeOutInIspgrid('203.0.113.4');
    $this->actingAs(staffWith(Abilities::VIEW, 'view-customers'));

    Livewire::test('ipam::block', ['range' => $range->id])
        ->assertSeeInOrder(['How full', '3 of 14 used', 'Customers', '1', 'Gateway', '203.0.113.1', 'Kind', 'IPoE'])
        ->assertSee('Customers get these addresses from ISPGrid.')
        ->assertSeeInOrder([
            '203.0.113.1', 'Gateway', 'From ISPGrid',
            '203.0.113.2', 'Customer', 'ravi.kumar', 'From ISPGrid',
            '203.0.113.3', 'Used', 'Marked as used in ISPGrid',
            '203.0.113.4', 'Free', 'Taken out in ISPGrid, so it can be used here',
            '203.0.113.5 to .14', '10 free', 'For ISPGrid\'s customers',
        ])
        ->assertSee(route('customers.show', $account), false);
});

it('shows a customer by name, with the username under it', function () {
    $range = ispgridRange('203.0.113.0/28');
    $account = giveToCustomer('203.0.113.2', 'ravi.kumar', ' Ravi Kumar ');
    giveToCustomer('203.0.113.3', 'meena.stores');
    $this->actingAs(staffWith(Abilities::VIEW, 'view-customers'));

    $page = Livewire::test('ipam::block', ['range' => $range->id])
        ->assertSeeInOrder([route('customers.show', $account), 'Ravi Kumar', 'ravi.kumar', '203.0.113.3', 'meena.stores'], false);

    expect(substr_count($page->html(), 'meena.stores'))->toBe(1);
});

it('hides the name and username without View customers, also in the page data', function () {
    $range = ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');
    addBlock('203.0.113.0/28', ['name' => 'Both']);
    giveToCustomer('203.0.113.2', 'ravi.kumar', 'Ravi Kumar');
    giveToCustomer('203.0.113.3', 'meena.stores', 'Meena Gupta');
    addAddress('203.0.113.3', ['hostname' => 'old-mail']);

    $this->actingAs(staffWith(Abilities::VIEW));

    $this->get("/ipam/ranges/{$range->id}")->assertOk()
        ->assertSee('203.0.113.2')->assertSee('Customer')->assertSee('old-mail')
        ->assertDontSee('ravi.kumar', false)->assertDontSee('meena.stores', false)
        ->assertDontSee('Ravi Kumar', false)->assertDontSee('Meena Gupta', false);
});

it('marks an address that is recorded here and in ISPGrid\'s range', function () {
    $range = ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');
    giveToCustomer('203.0.113.3', 'meena.stores', 'Meena Gupta');
    takeOutInIspgrid('203.0.113.5');
    addAddress('203.0.113.1', ['state' => AddressState::Gateway, 'hostname' => 'core-1']);
    addAddress('203.0.113.3', ['hostname' => 'printer']);
    addAddress('203.0.113.4', ['hostname' => 'old-mail']);
    addAddress('203.0.113.5', ['hostname' => 'camera']);
    $this->actingAs(staffWith(Abilities::VIEW, 'view-customers'));

    Livewire::test('ipam::block', ['range' => $range->id])->assertSeeInOrder([
        '203.0.113.1', 'Gateway', 'core-1',
        '203.0.113.3', 'Check', 'printer', 'ISPGrid gave it to', 'Meena Gupta (meena.stores)',
        '203.0.113.4', 'Check', 'old-mail', 'Written down here, but ISPGrid can give it to a customer',
        '203.0.113.5', 'Used', 'camera',
    ]);
});

it('shows a first-to-last range inside a block with the block\'s own addresses', function () {
    $block = addBlock('198.51.100.0/27');
    $range = ispgridRange('198.51.100.10-198.51.100.20', name: 'PPPoE static');
    giveToCustomer('198.51.100.12', 'ravi.kumar');
    addAddress('198.51.100.1', ['hostname' => 'core-1']);
    $this->actingAs(staffWith(Abilities::VIEW, 'view-customers'));

    blockPage($block)->assertSee('2 of 30 used')->assertSeeInOrder([
        '198.51.100.1', 'core-1', '198.51.100.2 to .9', '8 free',
        '198.51.100.10 to .11', '2 free', 'For ISPGrid\'s customers', '198.51.100.12', 'ravi.kumar', '198.51.100.13 to .20', '8 free', 'For ISPGrid\'s customers',
        '198.51.100.21 to .30', '10 free',
    ]);

    Livewire::test('ipam::block', ['range' => $range->id])->assertSee('198.51.100.10-198.51.100.20')->assertSee('1 of 11 used')->assertDontSee('core-1');
});

it('says to update ISPGrid when the hook is missing', function () {
    $block = addBlock('10.0.0.0/24');
    $this->app->bind(IspgridRanges::class, fn () => new IspgridRanges(null));
    $this->actingAs(staffWith(Abilities::VIEW));

    blockPage($block)->assertOk()->assertSee('Update ISPGrid to see its IP ranges and customers\' static IPs here.');
});

it('shows the history of the block and of the addresses in it', function () {
    $block = addBlock('10.0.0.0/24');
    $about = ['section' => $block->section_id, 'block' => '10.0.0.0/24'];
    $staff = staffWith(Abilities::VIEW);
    $this->actingAs($staff);
    History::record('block-changed', '10.0.0.0/24', ['Name' => 'Server'], ['Name' => 'Servers'], $about);
    History::record('address-added', '10.0.0.5', [], ['Status' => 'Reserved', 'Name' => 'olt-3'], $about + ['address' => '10.0.0.5']);
    History::record('block-changed', '10.0.1.0/24', ['Name' => 'Other'], ['Name' => 'Else'], ['block' => '10.0.1.0/24'] + $about);

    blockPage($block)->assertSeeInOrder([$staff->name, 'IPAM address added', '10.0.0.5', 'IPAM block changed', 'Name: Server → Servers'])
        ->assertSee('Status: Reserved')->assertSee('Name: olt-3')
        ->assertDontSee('Else');
});

it('goes back to the list when the block was deleted', function () {
    $block = addBlock('10.0.0.0/24');
    $this->actingAs(staffWith(Abilities::EDIT));
    $page = blockPage($block);

    $block->delete();

    $page->dispatch('block-deleted')->assertRedirect(route('ipam.index', ['section' => Section::ispgrid()->id]));
});

it('shows the buttons that change something only with Edit IPAM', function () {
    $block = addBlock('10.0.0.0/24');
    $this->actingAs(staffWith(Abilities::VIEW));
    blockPage($block)->assertDontSee('Add address')->assertDontSee('Edit')->assertDontSee('Delete');

    $this->actingAs(staffWith(Abilities::EDIT));
    blockPage($block)->assertSee('Add address')->assertSee('Edit')->assertSee('Delete');
});
