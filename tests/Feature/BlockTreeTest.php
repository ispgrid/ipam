<?php

use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Tree\BlockTree;
use Ispgrid\Ipam\Tree\Node;

/**
 * The tree as text, one line each: indented, with its mark and how full it is.
 *
 * @return list<string>
 */
function lines(?Section $section = null): array
{
    return array_map(fn (Node $node): string => str_repeat('  ', $node->depth).$node->span
        .($node->range === null ? '' : ' ISPGrid')
        .($node->block === null ? '' : ' own')
        .($node->whole ? ' whole' : " {$node->used}/".($node->total ?? '?'))
        .($node->hasBlocks ? ' in blocks' : ''), BlockTree::for($section ?? Section::ispgrid())->nodes());
}

it('nests blocks by their numbers, whatever order they were added in', function () {
    foreach (['203.0.113.96/30', '2001:db8:ff::/64', '203.0.113.0/24', '203.0.113.64/27', '10.0.0.0/8', '203.0.113.96/27', '2001:db8::/32'] as $network) {
        addBlock($network);
    }

    expect(lines())->toBe([
        '10.0.0.0/8 own 0/16777214',
        '203.0.113.0/24 own 64/256 in blocks',
        '  203.0.113.64/27 own 0/30',
        '  203.0.113.96/27 own 4/32 in blocks',
        '    203.0.113.96/30 own 0/2',
        '2001:db8::/32 own 1/? in blocks',
        '  2001:db8:ff::/64 own 0/?',
    ]);
});

it('keeps sections apart', function () {
    $other = Section::query()->create(['name' => 'POP B']);
    addBlock('10.0.0.0/24');
    addAddress('10.0.0.1');
    addBlock('10.0.0.0/25', section: $other);

    expect(lines())->toBe(['10.0.0.0/24 own 1/254'])
        ->and(lines($other))->toBe(['10.0.0.0/25 own 0/126']);
});

it('moves addresses to a smaller block when one is added, and back when it is deleted', function () {
    addBlock('10.0.0.0/24');
    addAddress('10.0.0.70');
    $section = Section::ispgrid();

    $smaller = addBlock('10.0.0.64/27');

    expect(lines())->toBe(['10.0.0.0/24 own 32/256 in blocks', '  10.0.0.64/27 own 1/30'])
        ->and(BlockTree::holding($section, address('10.0.0.70'))->is($smaller))->toBeTrue();

    $smaller->delete();

    expect(lines())->toBe(['10.0.0.0/24 own 1/254'])
        ->and((string) BlockTree::holding($section, address('10.0.0.70'))->network())->toBe('10.0.0.0/24');
});

it('finds the smallest block that holds an address or a range', function () {
    addBlock('10.0.0.0/8');
    addBlock('10.0.0.0/24');
    addBlock('10.0.0.0/24', section: Section::query()->create(['name' => 'POP B']));
    $holding = fn (string $what): ?Block => BlockTree::holding(Section::ispgrid(), span($what));

    expect((string) $holding('10.0.0.10-10.0.0.20')->network())->toBe('10.0.0.0/24')
        ->and((string) $holding('10.0.0.200-10.0.1.5')->network())->toBe('10.0.0.0/8')
        ->and($holding('192.0.2.1'))->toBeNull()
        ->and($holding('2001:db8::1'))->toBeNull();
});

it('counts every address of a block when each can be used', function () {
    addBlock('100.64.0.0/29', ['every_address' => true]);
    addAddress('100.64.0.0');
    addAddress('100.64.0.7');

    expect(lines())->toBe(['100.64.0.0/29 own 2/8']);
});

it('does not count what is recorded on the first or last address of a block that leaves them out', function () {
    addBlock('10.0.0.0/30');
    addAddress('10.0.0.0');
    addAddress('10.0.0.1');

    expect(lines())->toBe(['10.0.0.0/30 own 1/2']);
});

it('counts a block used as a whole as full and offers nothing from it', function () {
    addBlock('100.64.0.0/22', ['whole' => true]);
    $tree = BlockTree::for(Section::ispgrid());
    $node = $tree->node(block('100.64.0.0/22'));

    expect(lines())->toBe(['100.64.0.0/22 own whole'])
        ->and($node->share())->toBe(100)
        ->and($tree->nextAddress($node))->toBeNull()
        ->and($tree->firstPlace($node, 24))->toBeNull();
});

it('shows ISPGrid\'s ranges in their place, and one line when a block has the same network', function () {
    addBlock('203.0.113.0/24');
    addBlock('203.0.113.0/26', ['name' => 'Customers, POP A']);
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');
    ispgridRange('203.0.113.128/27', gateway: '203.0.113.129', name: 'Offices');
    ispgridRange('198.51.100.0/29', name: 'PPPoE static');

    expect(lines())->toBe([
        '198.51.100.0/29 ISPGrid 0/8',
        '203.0.113.0/24 own 96/256 in blocks',
        '  203.0.113.0/26 ISPGrid own 1/62',
        '  203.0.113.128/27 ISPGrid 1/30',
    ]);
});

it('shows ISPGrid\'s ranges in one section only', function () {
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');

    expect(lines(Section::query()->create(['name' => 'POP B'])))->toBe([]);
});

it('puts a first-to-last range in the smallest block that holds all of it', function () {
    addBlock('198.51.100.0/24');
    addBlock('198.51.100.0/27');
    addBlock('198.51.100.128/26');
    ispgridRange('198.51.100.10-198.51.100.20', name: 'Small');
    ispgridRange('198.51.100.120-198.51.100.150', name: 'Across');

    expect(lines())->toBe([
        '198.51.100.0/24 own 104/256 in blocks',
        '  198.51.100.0/27 own 0/30',
        '    198.51.100.10-198.51.100.20 ISPGrid 0/11',
        '  198.51.100.120-198.51.100.150 ISPGrid 0/31',
        '  198.51.100.128/26 own 0/62',
    ]);
});

it('counts an address once when both IPAM and ISPGrid have it', function () {
    ispgridRange('203.0.113.0/28', gateway: '203.0.113.1');
    giveToCustomer('203.0.113.2');
    addAddress('203.0.113.1');
    addAddress('203.0.113.2');
    addAddress('203.0.113.9');

    // The gateway, a customer and one that is only recorded here.
    expect(lines())->toBe(['203.0.113.0/28 ISPGrid 3/14']);
});

it('never offers an address or a place that ISPGrid could give to a customer', function () {
    addBlock('203.0.113.0/27');
    ispgridRange('203.0.113.1-203.0.113.10', name: 'PPPoE static');
    addAddress('203.0.113.11');
    $tree = BlockTree::for(Section::ispgrid());
    $node = $tree->node(block('203.0.113.0/27'));

    expect((string) $tree->nextAddress($node))->toBe('203.0.113.12')
        ->and((string) $tree->firstPlace($node, 29))->toBe('203.0.113.16/29');
});

it('looks for a free address outside the blocks inside', function () {
    addBlock('10.0.0.0/24');
    addBlock('10.0.0.0/28');
    $tree = BlockTree::for(Section::ispgrid());

    expect((string) $tree->nextAddress($tree->node(block('10.0.0.0/24'))))->toBe('10.0.0.16');
});

it('says a block is full only when it is', function () {
    addBlock('10.0.0.0/24');
    $node = fn (): Node => BlockTree::for(Section::ispgrid())->node(block('10.0.0.0/24'));

    expect($node()->share())->toBe(0);

    foreach (range(1, 253) as $host) {
        addAddress("10.0.0.{$host}");
    }

    expect($node()->share())->toBe(99);

    addAddress('10.0.0.254');

    expect($node()->share())->toBe(100);
});

it('has no share for IPv6', function () {
    addBlock('2001:db8::/64');
    addAddress('2001:db8::1');

    expect(BlockTree::for(Section::ispgrid())->node(block('2001:db8::/64')))
        ->used->toBe(1)
        ->total->toBeNull()
        ->share()->toBeNull();
});

it('works without the hook of ISPGrid 0.1.40', function () {
    ispgridRange('203.0.113.0/26', gateway: '203.0.113.1');
    addBlock('203.0.113.0/24');
    $this->app->bind(IspgridRanges::class, fn () => new IspgridRanges(null));

    expect(lines())->toBe(['203.0.113.0/24 own 0/254']);
});
