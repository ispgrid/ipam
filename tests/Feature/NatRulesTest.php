<?php

use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Nat\NatRules;
use Ispgrid\Ipam\Nat\Ports;
use Ispgrid\Ipam\Nat\Protocol;

/**
 * @param  list<string>  $private
 * @param  list<string>  $public
 * @return array<string, string>
 */
function natErrors(Kind $kind, array $private, array $public, ?Protocol $protocol = null, ?string $publicPorts = null, ?int $ignore = null, ?Section $section = null): array
{
    return NatRules::errors($section ?? Section::ispgrid(), $kind, array_map(span(...), $private), array_map(span(...), $public), $protocol, $publicPorts === null ? null : Ports::parse($publicPorts), $ignore);
}

it('reads one port or a range', function (string $text, ?string $read) {
    expect(Ports::parse($text)?->__toString())->toBe($read);
})->with([
    ['8443', '8443'], [' 8000 - 8010 ', '8000-8010'], ['80-80', '80'], ['1', '1'], ['65535', '65535'],
    ['0', null], ['65536', null], ['8010-8000', null], ['', null], ['http', null], ['80-90-100', null], ['-80', null], ['80,443', null], ['8.5', null],
]);

it('needs at least one address on each side', function (Kind $kind) {
    expect(array_keys(natErrors($kind, [], [], Protocol::Tcp, '80')))->toBe(['private', 'public']);
})->with([Kind::OneToOne, Kind::ManyBehindOne, Kind::PortForward]);

it('refuses one to one with different sizes', function (array $private, array $public, ?string $message) {
    expect(natErrors(Kind::OneToOne, $private, $public))->toBe($message === null ? [] : ['public' => $message]);
})->with([
    'one address each' => [['10.10.0.5'], ['203.0.113.66'], null],
    'a block each' => [['10.10.0.0/29'], ['203.0.113.64/29'], null],
    'the same size in pieces' => [['10.10.0.0/30', '10.10.1.0/30'], ['203.0.113.64/29'], null],
    'four and one' => [['10.10.0.0/30'], ['203.0.113.66'], 'One to one needs the same number of addresses on both sides: 4 and 1.'],
    'IPv6 blocks of one size' => [['fd00::/48'], ['2001:db8:1::/48'], null],
    'IPv6 blocks of two sizes' => [['fd00::/48'], ['2001:db8:1::/56'], 'One to one needs blocks of the same size on both sides.'],
]);

it('lets many addresses share a few', function () {
    expect(natErrors(Kind::ManyBehindOne, ['100.64.0.0/22', '100.64.8.0/22'], ['203.0.113.90-203.0.113.91']))->toBe([]);
});

it('needs a protocol and a public port to forward', function () {
    expect(array_keys(natErrors(Kind::PortForward, ['10.10.0.20'], ['203.0.113.67'])))->toBe(['protocol', 'publicPorts']);
});

it('refuses a public port that is already forwarded', function (array $public, Protocol $protocol, string $ports, ?string $message) {
    Nat::add(Section::ispgrid(), ['kind' => Kind::PortForward, 'name' => 'Camera server', 'protocol' => Protocol::Tcp, 'publicPorts' => Ports::parse('8440-8443'), 'privatePorts' => Ports::parse('443')], [span('10.10.0.20')], [span('203.0.113.67')]);
    Nat::add(Section::ispgrid(), ['kind' => Kind::PortForward, 'protocol' => Protocol::Both, 'publicPorts' => Ports::parse('53'), 'privatePorts' => Ports::parse('53')], [span('10.10.0.30')], [span('203.0.113.64/29')]);
    Nat::add(Section::ispgrid(), ['kind' => Kind::OneToOne, 'name' => 'dns-1'], [span('10.10.0.5')], [span('203.0.113.70')]);

    expect(natErrors(Kind::PortForward, ['10.10.0.21'], $public, $protocol, $ports))->toBe($message === null ? [] : ['publicPorts' => $message]);
})->with([
    'the same port' => [['203.0.113.67'], Protocol::Tcp, '8443', 'Port 8443 of 203.0.113.67 is already forwarded: Camera server.'],
    'ranges that overlap' => [['203.0.113.67'], Protocol::Tcp, '8442-8450', 'Port 8442 of 203.0.113.67 is already forwarded: Camera server.'],
    'one entry for both protocols' => [['203.0.113.67'], Protocol::Both, '8443', 'Port 8443 of 203.0.113.67 is already forwarded: Camera server.'],
    'blocks that overlap, without a name' => [['203.0.113.68/30'], Protocol::Udp, '53', 'Port 53 of 203.0.113.68 is already forwarded to 10.10.0.30.'],
    'the other protocol' => [['203.0.113.67'], Protocol::Udp, '8443', null],
    'another port' => [['203.0.113.67'], Protocol::Tcp, '8444', null],
    'another address' => [['203.0.113.80'], Protocol::Tcp, '8443', null],
    'an address with one to one' => [['203.0.113.70'], Protocol::Tcp, '80', null],
]);

it('allows the same public port in another section, and in the entry itself', function () {
    $entry = Nat::add(Section::ispgrid(), ['kind' => Kind::PortForward, 'protocol' => Protocol::Tcp, 'publicPorts' => Ports::parse('8443'), 'privatePorts' => Ports::parse('443')], [span('10.10.0.20')], [span('203.0.113.67')]);
    $other = Section::query()->create(['name' => 'POP B']);

    expect(natErrors(Kind::PortForward, ['10.10.0.21'], ['203.0.113.67'], Protocol::Tcp, '8443', section: $other))->toBe([])
        ->and(natErrors(Kind::PortForward, ['10.10.0.21'], ['203.0.113.67'], Protocol::Tcp, '8443', ignore: $entry->id))->toBe([]);
});
