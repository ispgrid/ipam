<?php

use App\Models\Account;
use App\Models\Ip;
use App\Models\IpRange;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;
use Tests\TestCase;

/*
| The tests run inside an ISPGrid checkout, with its TestCase, factories and database. From the checkout:
|   ISPGRID_ADDONS=on php vendor/bin/pest --test-directory=vendor/ispgrid/ipam/tests vendor/ispgrid/ipam/tests
| The IPAM database is its own connection, outside RefreshDatabase's transaction: before each test it is emptied and
| gets the section it has after an install.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        foreach (['nat_sides', 'nats', 'addresses', 'blocks', 'vlans', 'sections'] as $table) {
            DB::connection('ipam')->table($table)->delete();
        }

        Section::query()->create(['name' => 'Main', 'is_ispgrid' => true]);
    })
    ->in(__DIR__);

/**
 * A staff member whose role holds exactly these boxes, and the boxes they need.
 */
function staffWith(string ...$boxes): User
{
    $role = Role::create(['name' => 'Desk '.Str::random(6), 'guard_name' => 'web']);
    $role->givePermissionTo(app(Permissions::class)->withImplied($boxes));

    return User::factory()->role($role->name)->create();
}

function address(string $text): Address
{
    return Address::parse($text) ?? throw new InvalidArgumentException("Not an address: {$text}");
}

function block(string $text): Block
{
    return Block::parse($text) ?? throw new InvalidArgumentException("Not a block: {$text}");
}

function span(string $text): Span
{
    return Span::parse($text) ?? throw new InvalidArgumentException("Not a span: {$text}");
}

/**
 * @param  array<string, mixed>  $details
 */
function addBlock(string $network, array $details = [], ?Section $section = null): BlockRecord
{
    return BlockRecord::add($section ?? Section::ispgrid(), block($network), $details + ['name' => $network]);
}

/**
 * @param  array<string, mixed>  $details
 */
function addAddress(string $address, array $details = [], ?Section $section = null): AddressRecord
{
    return AddressRecord::add($section ?? Section::ispgrid(), address($address), $details + ['state' => AddressState::Used]);
}

/**
 * An IP range in ISPGrid with its inventory, as its page Network, IP ranges makes it: IPoE with a gateway, PPPoE
 * without.
 */
function ispgridRange(string $network, ?string $gateway = null, string $name = 'Static customers', bool $leaveOutEdges = false): IpRange
{
    $factory = $gateway === null ? IpRange::factory()->pppoe() : IpRange::factory();
    $range = $factory->create(['name' => $name, 'network' => $network, 'gateway' => $gateway, 'leave_out_edges' => $leaveOutEdges])->refresh();

    Ip::query()->insert(array_map(
        fn (string $address): array => ['ip_range_id' => $range->id, 'address' => $address],
        array_values(array_diff($range->usableAddresses(), [(string) $gateway])),
    ));

    return $range;
}

function giveToCustomer(string $address, string $username = 'asha', string $fullname = ''): Account
{
    return Account::factory()->create(['username' => $username, 'fullname' => $fullname, 'ip_id' => Ip::query()->where('address', $address)->sole()->id]);
}

function takeOutInIspgrid(string $address): void
{
    Ip::query()->where('address', $address)->sole()->delete();
}
