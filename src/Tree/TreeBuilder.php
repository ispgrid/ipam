<?php

namespace Ispgrid\Ipam\Tree;

use App\Support\Addons\IpInventoryRange;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;

/**
 * Puts blocks and ISPGrid's IP ranges inside each other by their numbers and works out how full each is.
 */
final readonly class TreeBuilder
{
    /**
     * @param  AddressSet  $used  every address that counts as used
     * @param  AddressSet  $notForCustomers  the gateways of ISPGrid's ranges, and what was taken out there
     */
    public function __construct(private AddressSet $used, private AddressSet $notForCustomers) {}

    /**
     * @param  list<BlockRecord>  $blocks
     * @param  list<IpInventoryRange>  $ranges
     * @return list<Node>
     */
    public function build(array $blocks, array $ranges): array
    {
        $lines = [];
        $loose = [];

        foreach ($blocks as $block) {
            $network = $block->network();
            $lines[(string) $network] = ['network' => $network, 'block' => $block, 'range' => null];
        }

        foreach ($ranges as $range) {
            $network = $range->cidr === null ? null : Block::parse($range->cidr);

            if ($network !== null) {
                $lines[(string) $network] = ['network' => $network, 'block' => $lines[(string) $network]['block'] ?? null, 'range' => $range];
            } elseif (($span = Span::parse("{$range->first}-{$range->last}")) !== null) {
                $loose[] = ['span' => $span, 'range' => $range];
            }
        }

        // A block comes right before the ones inside it.
        usort($lines, fn (array $a, array $b): int => $a['network']->first->compare($b['network']->first) ?: $a['network']->prefix <=> $b['network']->prefix);

        return $this->nest($lines, $loose, 0);
    }

    /**
     * @param  list<array{network: Block, block: ?BlockRecord, range: ?IpInventoryRange}>  $lines  in reading order
     * @param  list<array{span: Span, range: IpInventoryRange}>  $loose  first-to-last ranges, which hold no blocks
     * @return list<Node>
     */
    private function nest(array $lines, array $loose, int $depth): array
    {
        $nodes = [];

        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];
            $inside = [];

            while (isset($lines[$i + 1]) && $line['network']->contains($lines[$i + 1]['network'])) {
                $inside[] = $lines[++$i];
            }

            $looseInside = array_values(array_filter($loose, fn (array $one): bool => $line['network']->contains($one['span'])));
            $loose = array_values(array_filter($loose, fn (array $one): bool => ! $line['network']->contains($one['span'])));
            $nodes[] = $this->block($line, $inside !== [], $this->nest($inside, $looseInside, $depth + 1), $depth);
        }

        if ($loose !== []) {
            array_push($nodes, ...array_map(fn (array $one): Node => $this->loose($one['span'], $one['range'], $depth), $loose));
            usort($nodes, fn (Node $a, Node $b): int => $a->span->first->compare($b->span->first));
        }

        return $nodes;
    }

    /**
     * @param  array{network: Block, block: ?BlockRecord, range: ?IpInventoryRange}  $line
     * @param  list<Node>  $children
     */
    private function block(array $line, bool $hasBlocks, array $children, int $depth): Node
    {
        ['network' => $network, 'block' => $block, 'range' => $range] = $line;
        $usable = $network->usable($block?->every_address || ($range !== null && $this->usesEveryAddress($network, $range)));
        $isIpv4 = $network->first->family() === 4;
        $size = $isIpv4 ? (int) $network->span()->count() : null;

        return new Node(
            span: $network->span(),
            network: $network,
            block: $block,
            range: $range,
            children: $children,
            depth: $depth,
            hasBlocks: $hasBlocks,
            whole: (bool) $block?->whole,
            usable: $usable,
            used: match (true) {
                ! $hasBlocks => $this->used->count($usable),
                $size === null => count($children),
                default => $size - $this->free($network, $children),
            },
            total: $hasBlocks || $size === null ? $size : $usable->count(),
        );
    }

    private function loose(Span $span, IpInventoryRange $range, int $depth): Node
    {
        return new Node(
            span: $span,
            network: null,
            block: null,
            range: $range,
            children: [],
            depth: $depth,
            hasBlocks: false,
            whole: false,
            usable: $span,
            used: $this->used->count($span),
            total: $span->count(),
        );
    }

    /**
     * @param  list<Node>  $children
     */
    private function free(Block $network, array $children): int
    {
        $taken = array_map(fn (Node $child): Span => $child->span, $children);

        return (int) array_sum(array_map(fn (Block $piece): int => (int) $piece->span()->count(), FreeSpace::pieces($network, $taken)));
    }

    /**
     * Whether ISPGrid gives out the first and last address of this range too, as a PPPoE range does.
     */
    private function usesEveryAddress(Block $network, IpInventoryRange $range): bool
    {
        return $range->total + $this->notForCustomers->count($network->span()) > $network->span()->count() - 2;
    }
}
