<?php

use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
