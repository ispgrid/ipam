<?php

use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;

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

it('reads and writes an address in one spelling', function (string $typed, string $written, int $family) {
    $address = Address::parse($typed);

    expect((string) $address)->toBe($written)
        ->and($address->family())->toBe($family)
        ->and((string) Address::fromBytes($address->bytes))->toBe($written);
})->with([
    'IPv4' => ['192.0.2.10', '192.0.2.10', 4],
    'spaces around it' => [' 10.0.0.1 ', '10.0.0.1', 4],
    'IPv6 with capitals and zeros' => ['2001:DB8::0:1', '2001:db8::1', 6],
    'IPv6 written out' => ['2001:0db8:0000:0000:0000:0000:0000:00ff', '2001:db8::ff', 6],
]);

it('refuses what is not an address', function (string $typed) {
    expect(Address::parse($typed))->toBeNull();
})->with([
    'empty' => [''],
    'a name' => ['router'],
    'a leading zero' => ['10.0.0.01'],
    'a number above 255' => ['10.0.0.256'],
    'three parts' => ['10.0.0'],
    'IPv4 written as IPv6' => ['::ffff:10.0.0.1'],
    'an interface at the end' => ['fe80::1%eth0'],
    'a block' => ['10.0.0.0/24'],
]);

it('goes to the next and the previous address', function (string $address, ?string $next, ?string $previous) {
    $next = $next === null ? null : address($next);
    $previous = $previous === null ? null : address($previous);

    expect(address($address)->next())->toEqual($next)
        ->and(address($address)->previous())->toEqual($previous);
})->with([
    'inside a block' => ['192.0.2.9', '192.0.2.10', '192.0.2.8'],
    'over a byte' => ['10.0.0.255', '10.0.1.0', '10.0.0.254'],
    'back over two bytes' => ['10.1.0.0', '10.1.0.1', '10.0.255.255'],
    'the first IPv4 address' => ['0.0.0.0', '0.0.0.1', null],
    'the last IPv4 address' => ['255.255.255.255', null, '255.255.255.254'],
    'IPv6' => ['2001:db8::ffff', '2001:db8::1:0', '2001:db8::fffe'],
    'the last IPv6 address' => ['ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff', null, 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:fffe'],
]);

it('puts addresses in order, IPv4 before IPv6', function () {
    $addresses = array_map(address(...), ['2001:db8::1', '10.0.0.10', '192.0.2.1', '10.0.0.9', '::1']);

    usort($addresses, fn (Address $a, Address $b): int => $a->compare($b));

    expect(array_map(strval(...), $addresses))->toBe(['10.0.0.9', '10.0.0.10', '192.0.2.1', '::1', '2001:db8::1']);
});

it('keeps addresses apart whose bytes read like the same number', function () {
    // As text the bytes are "\n 10" and "\n010", which PHP's own comparison calls equal.
    $lower = address('10.32.49.48');
    $higher = address('10.48.49.48');

    expect($lower->compare($higher))->toBeLessThan(0)
        ->and(block('10.32.0.0/12')->contains($higher))->toBeFalse()
        ->and(span('10.32.49.48-10.48.49.47')->contains($higher))->toBeFalse();
});

it('knows private addresses', function (string $address, bool $isPrivate) {
    expect(address($address)->isPrivate())->toBe($isPrivate);
})->with([
    '10/8' => ['10.255.255.255', true],
    'before 172.16/12' => ['172.15.255.255', false],
    '172.16/12' => ['172.31.0.1', true],
    'after 172.16/12' => ['172.32.0.0', false],
    '192.168/16' => ['192.168.1.1', true],
    'CGNAT' => ['100.64.0.1', true],
    'after CGNAT' => ['100.128.0.0', false],
    'public IPv4' => ['203.0.113.1', false],
    'private IPv6' => ['fd00::1', true],
    'public IPv6' => ['2001:db8::1', false],
]);

it('reads a block and finds its last address', function (string $typed, string $written, string $last) {
    $block = Block::parse($typed);

    expect((string) $block)->toBe($written)
        ->and((string) $block->last)->toBe($last);
})->with([
    'everything' => ['0.0.0.0/0', '0.0.0.0/0', '255.255.255.255'],
    '/20' => ['10.0.16.0/20', '10.0.16.0/20', '10.0.31.255'],
    '/24' => ['192.0.2.0/24', '192.0.2.0/24', '192.0.2.255'],
    '/31' => ['192.0.2.6/31', '192.0.2.6/31', '192.0.2.7'],
    '/32' => ['192.0.2.6/32', '192.0.2.6/32', '192.0.2.6'],
    'IPv6 /33' => ['2001:db8:8000::/33', '2001:db8:8000::/33', '2001:db8:ffff:ffff:ffff:ffff:ffff:ffff'],
    'IPv6 /128' => ['2001:DB8::0:1/128', '2001:db8::1/128', '2001:db8::1'],
    'with spaces' => [' 192.0.2.0 / 24 ', '192.0.2.0/24', '192.0.2.255'],
]);

it('refuses a block with host bits and suggests the right one', function (string $typed, string $suggested) {
    expect(Block::parse($typed))->toBeNull()
        ->and((string) Block::suggest($typed))->toBe($suggested);
})->with([
    'IPv4' => ['10.0.0.5/24', '10.0.0.0/24'],
    'in the middle of a byte' => ['192.0.2.100/27', '192.0.2.96/27'],
    'IPv6' => ['2001:db8:0:1::5/48', '2001:db8::/48'],
]);

it('has no suggestion for what is not a block', function (string $typed) {
    expect(Block::parse($typed))->toBeNull()
        ->and(Block::suggest($typed))->toBeNull();
})->with([
    'empty' => [''],
    'no size' => ['10.0.0.0'],
    'an empty size' => ['10.0.0.0/'],
    'too long for IPv4' => ['10.0.0.0/33'],
    'too long for IPv6' => ['2001:db8::/129'],
    'a mask' => ['10.0.0.0/255.255.255.0'],
    'a negative size' => ['10.0.0.0/-1'],
]);

it('knows what a block contains', function (string $other, bool $contains) {
    $other = Address::parse($other) ?? Block::parse($other) ?? Span::parse($other);

    expect(block('192.0.2.64/26')->contains($other))->toBe($contains);
})->with([
    'its first address' => ['192.0.2.64', true],
    'its last address' => ['192.0.2.127', true],
    'the address before' => ['192.0.2.63', false],
    'the address after' => ['192.0.2.128', false],
    'itself' => ['192.0.2.64/26', true],
    'a smaller block' => ['192.0.2.96/27', true],
    'a larger block' => ['192.0.2.0/24', false],
    'a range inside' => ['192.0.2.70-192.0.2.80', true],
    'a range that ends outside' => ['192.0.2.70-192.0.2.130', false],
    'IPv6' => ['2001:db8::1', false],
]);

it('splits a block in two', function () {
    expect(array_map(strval(...), block('192.0.2.0/24')->halves()))->toBe(['192.0.2.0/25', '192.0.2.128/25'])
        ->and(array_map(strval(...), block('2001:db8::/32')->halves()))->toBe(['2001:db8::/33', '2001:db8:8000::/33']);
});

it('counts the addresses of a block', function (string $block, ?string $count) {
    expect(block($block)->addresses())->toBe($count);
})->with([
    ['192.0.2.0/24', '256'],
    ['192.0.2.1/32', '1'],
    ['0.0.0.0/0', '4294967296'],
    ['2001:db8::/65', '9223372036854775808'],
    ['2001:db8::/64', '18446744073709551616'],
    ['2001:db8::/63', null],
]);

it('leaves the first and last address out unless every address can be used', function (string $block, bool $everyAddress, string $usable) {
    expect((string) block($block)->usable($everyAddress))->toBe($usable);
})->with([
    '/24' => ['192.0.2.0/24', false, '192.0.2.1-192.0.2.254'],
    '/30' => ['192.0.2.4/30', false, '192.0.2.5-192.0.2.6'],
    '/30 with every address' => ['192.0.2.4/30', true, '192.0.2.4/30'],
    '/31' => ['192.0.2.4/31', false, '192.0.2.4/31'],
    '/32' => ['192.0.2.4/32', false, '192.0.2.4'],
    'IPv6' => ['2001:db8::/64', false, '2001:db8::/64'],
]);

it('reads one address, a block and a first-to-last range', function (string $typed, string $written, ?int $count) {
    $span = Span::parse($typed);

    expect((string) $span)->toBe($written)
        ->and($span->count())->toBe($count);
})->with([
    'one address' => ['192.0.2.10', '192.0.2.10', 1],
    'a block' => ['192.0.2.0/27', '192.0.2.0/27', 32],
    'a range' => ['192.0.2.10 - 192.0.2.20', '192.0.2.10-192.0.2.20', 11],
    'a range that is a block' => ['192.0.2.0-192.0.2.31', '192.0.2.0/27', 32],
    'a range over bytes' => ['10.0.0.200-10.0.2.3', '10.0.0.200-10.0.2.3', 316],
    'an IPv6 range' => ['2001:db8::1-2001:db8::1:0', '2001:db8::1-2001:db8::1:0', 65536],
    'too many to count' => ['2001:db8::/64', '2001:db8::/64', null],
]);

it('refuses what is not a range', function (string $typed) {
    expect(Span::parse($typed))->toBeNull();
})->with([
    'empty' => [''],
    'last before first' => ['192.0.2.20-192.0.2.10'],
    'IPv4 to IPv6' => ['192.0.2.10-2001:db8::1'],
    'one end missing' => ['192.0.2.10-'],
    'three ends' => ['192.0.2.1-192.0.2.2-192.0.2.3'],
    'a block with host bits' => ['192.0.2.10/24'],
]);

it('knows whether two ranges touch', function (string $other, bool $touches) {
    expect(span('192.0.2.10-192.0.2.20')->touches(span($other)))->toBe($touches);
})->with([
    'the same' => ['192.0.2.10-192.0.2.20', true],
    'one shared address' => ['192.0.2.20-192.0.2.30', true],
    'around it' => ['192.0.2.0/24', true],
    'right after it' => ['192.0.2.21-192.0.2.30', false],
    'right before it' => ['192.0.2.1-192.0.2.9', false],
    'IPv6' => ['2001:db8::/32', false],
]);
