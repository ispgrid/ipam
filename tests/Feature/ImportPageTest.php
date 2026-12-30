<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\Import\ImportPlan;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

require_once __DIR__.'/../Phpipam.php';

function importPage(): Testable
{
    return Livewire::test('ipam::import')->set('url', 'https://ipam.example.net')->set('appId', 'ispgrid')->set('code', 'made-up-code');
}

it('opens only with Edit IPAM', function () {
    $this->actingAs(staffWith(Abilities::VIEW));
    $this->get('/ipam/import')->assertForbidden();
    $this->get('/ipam')->assertDontSee('/ipam/import"', false);

    $this->actingAs(staffWith(Abilities::EDIT));
    $this->get('/ipam/import')->assertOk()->assertSee('Bring data over from phpIPAM');
    $this->get('/ipam')->assertSee('/ipam/import"', false);
    $this->get('/ipam/sections')->assertSee('/ipam/import"', false);

    // With blocks of its own the overview no longer offers it.
    addBlock('10.0.0.0/24');
    $this->get('/ipam')->assertDontSee('/ipam/import"', false);
});

it('reads, shows and copies', function () {
    fakePhpIpam();
    $this->actingAs(staffWith(Abilities::EDIT));

    $page = importPage()->call('read')->assertHasNoErrors()
        ->assertSeeInOrder(['Nothing is saved yet.', 'Sections', '2', 'Blocks', '7', 'Addresses', '10', 'VLANs', '2', 'NAT', '3'])
        ->assertSee('Please look at these 6')->assertSee('Its address was deleted in phpIPAM. Left out.')
        ->assertSet('code', '');

    expect(Block::query()->count())->toBe(0)->and(Section::query()->count())->toBe(1);

    $page->call('copy')->assertSee('Copied: 2 sections, 7 blocks, 10 addresses, 2 VLANs and 3 NAT entries.')
        ->assertSee('ISPGrid\'s ranges show in the section Main.');

    expect(Block::query()->count())->toBe(7)->and(Address::query()->count())->toBe(10);

    // Again from the start: everything is here.
    importPage()->call('read')->assertSee('Everything is already here.')->assertDontSee('Copy to ISPGrid');
});

it('says after the copy when ISPGrid gives out addresses of what came over', function () {
    fakePhpIpam();
    // phpIPAM's blocks are in its section Main.
    Section::ispgrid()->update(['name' => 'Customers']);
    ispgridRange('203.0.113.64/27', name: 'Static pool');
    $this->actingAs(staffWith(Abilities::EDIT));

    importPage()->call('read')->call('copy')->assertHasNoErrors()
        ->assertSeeInOrder(['Copied: 3 sections', 'also written down in IPAM', '203.0.113.64', 'Static pool', 'Main', '7 addresses written down', 'show in the section Customers'])
        ->assertSee('is marked "Check"');
});

it('says what is wrong and stays on the first step', function () {
    fakePhpIpam(['sections' => fn () => phpIpamSaysNo(403, 'Invalid token')]);
    $this->actingAs(staffWith(Abilities::EDIT));

    importPage()->call('read')->assertSee('phpIPAM refused the app code.')->assertSee('Read phpIPAM')->assertDontSee('Nothing is saved yet.');
    Livewire::test('ipam::import')->call('read')->assertHasErrors(['url', 'appId', 'code']);
});

it('says when phpIPAM gives nothing', function () {
    fakePhpIpam(array_fill_keys(['sections', 'addresses/all', 'vlan', 'l2domains', 'vrf', 'devices', 'tools/nat'], fn () => phpIpamSaysNo(404, 'Nothing found')));
    $this->actingAs(staffWith(Abilities::EDIT));

    importPage()->call('read')->assertSee('phpIPAM gave nothing.')->assertDontSee('Nothing is saved yet.');
});

it('keeps the code nowhere', function () {
    fakePhpIpam();
    $staff = staffWith(Abilities::EDIT);
    $this->actingAs($staff);

    importPage()->call('read');

    $plan = ImportPlan::unpack(Cache::get("ipam:import:{$staff->id}"));
    expect(json_encode($plan))->toContain('dns-1')->not->toContain('made-up-code');
});

it('copies only what this member of staff has looked at', function () {
    fakePhpIpam();
    $this->actingAs(staffWith(Abilities::EDIT));
    $page = importPage()->call('read');

    $this->travel(61)->minutes();
    $page->call('copy')->assertSee('Too much time has passed. Read phpIPAM again.')->assertSee('Read phpIPAM');

    $this->actingAs(staffWith(Abilities::EDIT));
    Livewire::test('ipam::import')->call('copy')->assertSee('Too much time has passed. Read phpIPAM again.');

    expect(Block::query()->count())->toBe(0);
});

it('saves nothing when somebody added the same in the meantime', function () {
    fakePhpIpam();
    $this->actingAs(staffWith(Abilities::EDIT));
    $page = importPage()->call('read');

    addBlock('100.64.0.0/22');
    $page->call('copy')->assertSee('Somebody changed something here in the meantime. Nothing was saved. Read phpIPAM again.');

    expect(Block::query()->count())->toBe(1)->and(Address::query()->count())->toBe(0);
});

it('saves nothing when a section was renamed in the meantime', function () {
    fakePhpIpam();
    $this->actingAs(staffWith(Abilities::EDIT));
    $page = importPage()->call('read');

    Section::ispgrid()->update(['name' => 'Office']);
    $page->call('copy')->assertSee('Somebody changed something here in the meantime. Nothing was saved. Read phpIPAM again.');

    expect(Block::query()->count())->toBe(0)->and(Section::query()->count())->toBe(1);
});

it('keeps a large plan small while it waits', function () {
    $rows = array_map(fn (int $id): array => ['id' => $id, 'subnetId' => 6, 'ip' => long2ip(ip2long('10.10.0.0') + $id), 'hostname' => "host-{$id}", 'description' => 'Customer router', 'tag' => 2], range(1, 2_000));
    fakePhpIpam(['addresses/all' => fn () => Http::response(['code' => 200, 'success' => true, 'data' => $rows])]);
    $staff = staffWith(Abilities::EDIT);
    $this->actingAs($staff);

    $page = importPage()->call('read')->assertSee('2,000');

    // The database keeps at most 16 MB in one place: enough for more than 100,000 addresses.
    expect(strlen(serialize(Cache::get("ipam:import:{$staff->id}"))))->toBeLessThan(80 * 2_000);
    $page->call('copy')->assertSee('2,000 addresses');
});

it('stops when the box is taken away', function () {
    fakePhpIpam();
    $staff = staffWith(Abilities::EDIT);
    $this->actingAs($staff);
    $page = importPage()->call('read');

    $staff->roles->first()->syncPermissions([Abilities::VIEW]);
    $this->actingAs($staff->fresh());

    $page->call('copy')->assertForbidden();
    expect(Block::query()->count())->toBe(0);
});

it('asks phpIPAM nothing without the box', function () {
    Http::fake();
    $this->actingAs(staffWith(Abilities::VIEW));

    Livewire::test('ipam::import')->assertForbidden();
    Http::assertNothingSent();
});
