<?php

use Ispgrid\Ipam\Tree\AddressSet;
use Ispgrid\Ipam\Tree\FreeSpace;

/**
 * @return list<string>
 */
function pieces(string $in, array $taken, int $limit = 20): array
{
    return array_map(strval(...), FreeSpace::pieces(block($in), array_map(span(...), $taken), $limit));
}

function firstPlace(string $in, int $prefix, array $taken = [], array $addresses = []): ?string
{
    $place = FreeSpace::first(block($in), $prefix, array_map(span(...), $taken), AddressSet::of(array_map(address(...), $addresses)));

    return $place === null ? null : (string) $place;
}

function nextFree(string $in, array $taken = [], array $addresses = []): ?string
{
    $address = FreeSpace::nextAddress(span($in), array_map(span(...), $taken), AddressSet::of(array_map(address(...), $addresses)));

    return $address === null ? null : (string) $address;
}

it('lists the free pieces largest first', function () {
    expect(pieces('203.0.113.0/24', ['203.0.113.0/26', '203.0.113.64/27', '203.0.113.96/30']))
        ->toBe(['203.0.113.128/25', '203.0.113.112/28', '203.0.113.104/29', '203.0.113.100/30']);
});

it('works around a range that is not a block', function () {
    expect(pieces('192.0.2.0/28', ['192.0.2.3-192.0.2.8']))
        ->toBe(['192.0.2.12/30', '192.0.2.0/31', '192.0.2.10/31', '192.0.2.2/32', '192.0.2.9/32']);
});

it('has one piece when nothing is taken, and none when all of it is', function () {
    expect(pieces('192.0.2.0/24', []))->toBe(['192.0.2.0/24'])
        ->and(pieces('192.0.2.0/24', ['192.0.2.0/25', '192.0.2.128/25']))->toBe([])
        ->and(pieces('192.0.2.0/25', ['192.0.2.0/24']))->toBe([]);
});

it('stops at the limit, also in a huge IPv6 block', function () {
    expect(pieces('2001:db8::/32', ['2001:db8::1'], limit: 3))->toBe(['2001:db8:8000::/33', '2001:db8:4000::/34', '2001:db8:2000::/35']);
});

it('finds the first place for a block of a size', function (int $prefix, ?string $place) {
    expect(firstPlace('203.0.113.0/24', $prefix, ['203.0.113.0/26', '203.0.113.64/27', '203.0.113.96/30']))->toBe($place);
})->with([
    [25, '203.0.113.128/25'],
    [26, '203.0.113.128/26'],
    [28, '203.0.113.112/28'],
    [30, '203.0.113.100/30'],
    'as large as the block itself' => [24, null],
    'larger than the block' => [23, null],
]);

it('skips places where an address is recorded', function () {
    expect(firstPlace('192.0.2.0/24', 27, ['192.0.2.0/27'], ['192.0.2.40', '192.0.2.70']))->toBe('192.0.2.96/27')
        ->and(firstPlace('2001:db8::/32', 48, [], ['2001:db8::1']))->toBe('2001:db8:1::/48')
        ->and(firstPlace('192.0.2.0/30', 31, [], ['192.0.2.1', '192.0.2.2']))->toBeNull();
});

it('finds the next free address', function () {
    expect(nextFree('192.0.2.1-192.0.2.6', addresses: ['192.0.2.1', '192.0.2.2', '192.0.2.4']))->toBe('192.0.2.3')
        ->and(nextFree('192.0.2.1-192.0.2.6', ['192.0.2.0/30'], ['192.0.2.4']))->toBe('192.0.2.5')
        ->and(nextFree('192.0.2.1-192.0.2.6', ['192.0.2.4/30', '192.0.2.0/30']))->toBeNull()
        ->and(nextFree('192.0.2.4', addresses: ['192.0.2.4']))->toBeNull()
        ->and(nextFree('2001:db8::/64', addresses: ['2001:db8::', '2001:db8::1']))->toBe('2001:db8::2');
});
