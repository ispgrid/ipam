<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;

function ipamMigration(): object
{
    return require __DIR__.'/../../database/migrations/2026_12_30_000001_create_ipam_tables.php';
}

it('creates its own database with its tables', function () {
    expect(DB::connection('ipam')->getDatabaseName())->toStartWith('ispgrid_ipam_test');

    foreach (['sections', 'vlans', 'blocks', 'addresses', 'nats', 'nat_sides'] as $table) {
        expect(Schema::connection('ipam')->hasTable($table))->toBeTrue();
    }
});

it('starts with one section that shows the ranges of ISPGrid', function () {
    DB::connection('ipam')->table('sections')->delete();

    ipamMigration()->up();

    expect(Section::query()->sole()->only(['name', 'is_ispgrid']))->toBe(['name' => 'Main', 'is_ispgrid' => true]);
});

it('runs again without harm', function () {
    Section::query()->sole()->update(['name' => 'Core network']);

    ipamMigration()->up();

    expect(Section::query()->pluck('name')->all())->toBe(['Core network']);
});

it('reads back the addresses it stored', function (string $network, int $family) {
    $block = Block::add(Section::ispgrid(), block($network), ['name' => 'Customers'])->fresh();

    expect((string) $block->network())->toBe($network)
        ->and((string) $block->last)->toBe((string) block($network)->last)
        ->and($block->family)->toBe($family);
})->with([
    'IPv4' => ['203.0.113.0/24', 4],
    'IPv4 whose bytes are no text' => ['10.200.255.0/24', 4],
    'IPv6' => ['2001:db8:ff00::/40', 6],
]);

it('refuses the same thing twice in one place', function (Closure $add) {
    $add();

    expect($add)->toThrow(UniqueConstraintViolationException::class);
})->with([
    'block' => [fn () => Block::add(Section::ispgrid(), block('10.0.0.0/24'), ['name' => 'POP A'])],
    'address' => [fn () => Address::add(Section::ispgrid(), address('10.0.0.1'), ['state' => AddressState::Used])],
    'VLAN' => [fn () => Vlan::query()->create(['number' => 100, 'place' => 'POP A', 'name' => 'Customers'])],
    'section' => [fn () => Section::query()->create(['name' => 'POP B'])],
]);

it('refuses a second section for the ranges of ISPGrid', function () {
    Section::query()->create(['name' => 'POP B', 'is_ispgrid' => true]);
})->throws(UniqueConstraintViolationException::class);

it('allows the same private block and address in two sections', function () {
    $sections = [Section::ispgrid(), Section::query()->create(['name' => 'POP B'])];

    foreach ($sections as $section) {
        Block::add($section, block('10.0.0.0/24'), ['name' => 'Management']);
        Address::add($section, address('10.0.0.1'), ['state' => AddressState::Gateway]);
    }

    expect(Block::query()->count())->toBe(2)
        ->and(Address::query()->count())->toBe(2)
        ->and(Section::query()->where('is_ispgrid', true)->count())->toBe(1);
});
