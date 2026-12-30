<?php

namespace Ispgrid\Ipam\Tree;

use App\Support\Addons\IpInventoryAddress;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;

/**
 * The blocks of a section inside each other, with ISPGrid's IP ranges in their place. Two blocks either contain each
 * other or do not touch, so the tree follows from the numbers and is never stored.
 */
final readonly class BlockTree
{
    /**
     * @param  list<Node>  $roots
     * @param  AddressSet  $used  recorded here, given to a customer, the gateway of a range, or public in a NAT entry
     */
    private function __construct(public array $roots, private AddressSet $used) {}

    public static function for(Section $section): self
    {
        $ispgrid = app(IspgridRanges::class);
        $ranges = $section->is_ispgrid ? $ispgrid->ranges() : [];
        $gateways = array_column($ranges, 'gateway');
        $states = [IpInventoryAddress::GIVEN_OUT => [], IpInventoryAddress::TAKEN_OUT => []];

        foreach ($ranges === [] ? [] : $ispgrid->addresses(Block::around(Address::fromBytes("\0\0\0\0"), 0)->span()) as $address) {
            $states[$address->state][] = $address->address;
        }

        $recorded = AddressRecord::query()->toBase()->where('section_id', $section->id)->pluck('address')->all();
        $used = AddressSet::ofBytes([...$recorded, ...Nat::publicAddresses($section), ...self::bytes($gateways), ...self::bytes($states[IpInventoryAddress::GIVEN_OUT])]);
        $builder = new TreeBuilder($used, AddressSet::ofBytes([...self::bytes($gateways), ...self::bytes($states[IpInventoryAddress::TAKEN_OUT])]));
        $blocks = BlockRecord::query()->where('section_id', $section->id)->with('vlan')->get();

        return new self($builder->build(array_values($blocks->all()), $ranges), $used);
    }

    /**
     * The smallest recorded block that holds all of these addresses.
     */
    public static function holding(Section $section, Address|Span $what): ?BlockRecord
    {
        [$first, $last] = $what instanceof Address ? [$what, $what] : [$what->first, $what->last];

        return BlockRecord::query()
            ->where('section_id', $section->id)
            ->where('family', $first->family())
            ->where('first', '<=', $first->bytes)
            ->where('last', '>=', $last->bytes)
            ->orderByDesc('prefix')
            ->first();
    }

    /**
     * Every line in reading order.
     *
     * @return list<Node>
     */
    public function nodes(): array
    {
        return array_merge(...array_map(fn (Node $root): array => $root->lines(), $this->roots));
    }

    public function node(Block $network): ?Node
    {
        $nodes = $this->roots;

        while ($nodes !== []) {
            $node = array_find($nodes, fn (Node $node): bool => $node->network?->contains($network) ?? false);

            if ($node === null || (string) $node->network === (string) $network) {
                return $node;
            }

            $nodes = $node->children;
        }

        return null;
    }

    /**
     * The line of an IP range of ISPGrid, by its id there.
     */
    public function range(int $id): ?Node
    {
        return array_find($this->nodes(), fn (Node $node): bool => $node->range?->id === $id);
    }

    /**
     * The line right above this one.
     */
    public function above(Node $node): ?Node
    {
        $above = null;
        $nodes = $this->roots;

        while (($next = array_find($nodes, fn (Node $one): bool => $one !== $node && $one->span->contains($node->span) && in_array($node, $one->lines(), true))) !== null) {
            $above = $next;
            $nodes = $next->children;
        }

        return $above;
    }

    /**
     * The first address of this line that nobody uses. Addresses of an IP range of ISPGrid are never offered.
     */
    public function nextAddress(Node $node): ?Address
    {
        return $node->whole || $node->range !== null ? null : FreeSpace::nextAddress($node->usable, $node->taken(), $this->used);
    }

    /**
     * The first free place inside this line for a block of this size.
     */
    public function firstPlace(Node $in, int $prefix): ?Block
    {
        return $in->whole || $in->network === null || $in->range !== null
            ? null
            : FreeSpace::first($in->network, $prefix, $in->taken(), $this->used);
    }

    /**
     * @param  list<?string>  $addresses
     * @return list<string>
     */
    private static function bytes(array $addresses): array
    {
        $parsed = array_map(fn (?string $address): ?string => Address::parse((string) $address)?->bytes, $addresses);

        return array_values(array_filter($parsed, fn (?string $bytes): bool => $bytes !== null));
    }
}
