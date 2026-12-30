<?php

namespace Ispgrid\Ipam\Tree;

use App\Support\Addons\IpInventoryRange;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;

/**
 * One line of the tree: a recorded block, an IP range of ISPGrid, or both when they have the same network.
 */
final readonly class Node
{
    /**
     * @param  ?Block  $network  null for a first-to-last range of ISPGrid
     * @param  list<Node>  $children
     * @param  bool  $hasBlocks  blocks are inside: then "used" is the space in them, not single addresses
     * @param  bool  $whole  used as a whole: full, and nothing in it is offered
     * @param  Span  $usable  the addresses a device can have
     * @param  int  $used  IPv4 with blocks inside: addresses in them. IPv6 with blocks inside: how many blocks
     * @param  ?int  $total  null for IPv6, which has too many to say how full it is
     */
    public function __construct(
        public Span $span,
        public ?Block $network,
        public ?BlockRecord $block,
        public ?IpInventoryRange $range,
        public array $children,
        public int $depth,
        public bool $hasBlocks,
        public bool $whole,
        public Span $usable,
        public int $used,
        public ?int $total,
    ) {}

    public function name(): string
    {
        return $this->block?->name ?: (string) $this->range?->name;
    }

    /**
     * How full in percent: 100 only when nothing is left. Null for IPv6.
     */
    public function share(): ?int
    {
        return match (true) {
            $this->whole => 100,
            $this->total === null => null,
            $this->used >= $this->total => 100,
            default => min(99, (int) round(100 * $this->used / $this->total)),
        };
    }

    /**
     * This line and all lines inside it, in reading order.
     *
     * @return list<Node>
     */
    public function lines(): array
    {
        return [$this, ...array_merge(...array_map(fn (Node $child): array => $child->lines(), $this->children))];
    }

    /**
     * What is taken by the lines right below this one.
     *
     * @return list<Span>
     */
    public function taken(): array
    {
        return array_map(fn (Node $child): Span => $child->span, $this->children);
    }
}
