<?php

use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Overlap;
use Livewire\Livewire;

/**
 * @return list<string> "range | section | addresses written down there" of every overlap
 */
function overlaps(): array
{
    return array_map(fn (Overlap $one): string => "{$one->span} | {$one->section->name} | {$one->addresses}", Overlap::all());
}

it('finds a range of ISPGrid that is also in another section', function () {
    $pools = Section::query()->create(['name' => 'Public pools']);
    $wide = addBlock('203.0.113.0/24', [], $pools);
    $block = addBlock('203.0.113.64/27', [], $pools);
    addAddress('203.0.113.63', [], $pools);
    addAddress('203.0.113.70', [], $pools);
    addAddress('203.0.113.71', [], $pools);
    addAddress('203.0.113.72', [], $pools);
    ispgridRange('203.0.113.64/27');
    ispgridRange('198.51.100.0/28', name: 'Elsewhere');
    // Not for customers any more, so nothing to look at.
    takeOutInIspgrid('203.0.113.72');

    expect(overlaps())->toBe(['203.0.113.64/27 | Public pools | 2'])
        ->and(Overlap::all()[0]->href())->toBe(route('ipam.blocks.show', $block))
        ->and(Overlap::all()[0]->href())->not->toBe(route('ipam.blocks.show', $wide));
});

it('finds one that only shares some addresses, in each section', function () {
    addBlock('203.0.113.0/28', [], Section::query()->create(['name' => 'POP A']));
    addAddress('203.0.113.20', [], $loose = Section::query()->create(['name' => 'POP B']));
    addBlock('203.0.113.128/25', [], Section::query()->create(['name' => 'POP C']));
    addBlock('2001:db8::/32', [], Section::query()->create(['name' => 'POP D']));
    ispgridRange('203.0.113.0/26');

    expect(overlaps())->toBe(['203.0.113.0/26 | POP A | 0', '203.0.113.0/26 | POP B | 1'])
        ->and(Overlap::all()[1]->href())->toBe(route('ipam.index', ['section' => $loose->id]));
});

it('finds nothing in the section that shows the ranges', function () {
    addBlock('203.0.113.0/24');
    addAddress('203.0.113.5');
    ispgridRange('203.0.113.0/26');
    Section::query()->create(['name' => 'POP A']);

    expect(overlaps())->toBe([]);
});

it('goes by the addresses once the range has its own block where it shows', function (string $network, string $address, array $after) {
    addBlock($network, [], $other = Section::query()->create(['name' => 'POP B']));
    ispgridRange($network);
    expect(overlaps())->toBe(["{$network} | POP B | 0"]);

    // Now it has a place, and nothing in the other section is in use.
    addBlock($network);
    expect(overlaps())->toBe([]);

    // Private addresses may be in two places on purpose. Public ones may not.
    addAddress($address, [], $other);
    expect(overlaps())->toBe($after);
})->with([
    'private' => ['10.20.0.0/26', '10.20.0.5', []],
    'behind the NAT of an ISP' => ['100.64.0.0/26', '100.64.0.5', []],
    'public' => ['203.0.113.0/26', '203.0.113.5', ['203.0.113.0/26 | POP B | 1']],
]);

it('says so on every page where staff would look', function () {
    $pools = Section::query()->create(['name' => 'Public pools']);
    $block = addBlock('203.0.113.64/27', [], $pools);
    $other = addBlock('203.0.113.128/27', [], $pools);
    addAddress('203.0.113.70', [], $pools);
    $range = ispgridRange('203.0.113.64/27', name: 'Static customers');
    $clean = ispgridRange('198.51.100.0/28', name: 'Elsewhere');
    $text = 'ISPGrid can give these addresses to customers, but they are also written down in IPAM.';
    $this->actingAs(staffWith(Abilities::EDIT));

    foreach ([route('ipam.index'), route('ipam.index', ['section' => $pools->id]), "/ipam/ranges/{$range->id}", "/ipam/blocks/{$block->id}", route('ipam.sections')] as $page) {
        $this->get($page)->assertOk()->assertSee($text)
            ->assertSeeInOrder(['203.0.113.64/27', 'Static customers', 'Public pools', '1 address written down'])
            ->assertSee('is marked "Check"')->assertDontSee('Elsewhere,');
    }

    foreach (["/ipam/ranges/{$clean->id}", "/ipam/blocks/{$other->id}"] as $page) {
        $this->get($page)->assertOk()->assertDontSee($text);
    }

    // Showing the ranges there is the answer, and it takes the warning away.
    Livewire::test('ipam::sections')->assertSee($text)->call('showRanges', $pools->id)->assertDontSee($text);
    $this->get("/ipam/ranges/{$range->id}")->assertOk()->assertDontSee($text)->assertSee('Check');
});

it('does not send staff who may only look to a page they cannot open', function () {
    addBlock('203.0.113.64/27', [], Section::query()->create(['name' => 'Public pools']));
    ispgridRange('203.0.113.64/27');
    $this->actingAs(staffWith(Abilities::VIEW));

    $this->get('/ipam')->assertOk()->assertSee('also written down in IPAM')
        ->assertDontSee('is marked "Check"')->assertDontSee(route('ipam.sections'), false);
});
