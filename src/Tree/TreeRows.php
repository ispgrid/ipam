<?php

namespace Ispgrid\Ipam\Tree;

/**
 * The tree as the lines of the Blocks page: one for each block or range, and one below a block's own blocks that says
 * what is free in it.
 */
final class TreeRows
{
    private const PIECES = 20;

    /**
     * @return list<array{key: string, depth: int, network: string, href: string, name: string, vlan: string, ispgrid: bool, fullness: string, share: ?int, free: ?string, inside: string}>
     */
    public static function of(BlockTree $tree): array
    {
        $rows = [];

        foreach ($tree->roots as $root) {
            self::add($rows, $root, 0);
        }

        return $rows;
    }

    /**
     * Only the lines inside this one, for its own page.
     *
     * @return list<array<string, mixed>>
     */
    public static function inside(Node $node): array
    {
        $rows = [];

        if ($node->hasBlocks) {
            self::add($rows, $node, -1);
            array_shift($rows);
        }

        return $rows;
    }

    /**
     * How full a line is, in words.
     */
    public static function fullness(Node $node): string
    {
        $counts = ['used' => number_format($node->used), 'total' => number_format((int) $node->total)];

        return match (true) {
            $node->whole => __('Used as a whole'),
            $node->total === null && $node->hasBlocks => trans_choice(':count block inside|:count blocks inside', $node->used, ['count' => $counts['used']]),
            $node->total === null => __(':used used', $counts),
            $node->hasBlocks => __(':used of :total in blocks', $counts),
            default => __(':used of :total used', $counts),
        };
    }

    /**
     * The page of a line: a recorded block's, or the one that shows an IP range of ISPGrid.
     */
    public static function href(Node $node): string
    {
        return $node->block !== null
            ? route('ipam.blocks.show', $node->block->id)
            : route('ipam.ranges.show', (int) $node->range?->id);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function add(array &$rows, Node $node, int $depth): void
    {
        $network = (string) $node->span;
        $rows[] = [
            'key' => $network,
            'depth' => $depth,
            'network' => $network,
            'href' => self::href($node),
            'name' => $node->name(),
            'vlan' => $node->block?->vlan === null ? '' : __('VLAN :number', ['number' => $node->block->vlan->number]),
            'ispgrid' => $node->range !== null,
            'fullness' => self::fullness($node),
            'share' => $node->share(),
            'free' => null,
            'inside' => '',
        ];

        foreach ($node->children as $child) {
            self::add($rows, $child, $depth + 1);
        }

        if ($node->hasBlocks && ! $node->whole && $node->network !== null && $node->total !== null && $node->used < $node->total) {
            $pieces = FreeSpace::pieces($node->network, $node->taken(), self::PIECES + 1);
            $free = $node->total - $node->used;
            $rows[] = [
                'key' => "free-{$network}",
                'depth' => $depth + 1,
                'href' => '',
                'network' => trans_choice(':count address free|:count addresses free', $free, ['count' => number_format($free)]),
                'name' => '',
                'vlan' => '',
                'ispgrid' => false,
                'fullness' => '',
                'share' => null,
                'free' => implode(', ', array_slice($pieces, 0, self::PIECES)).(count($pieces) > self::PIECES ? ' '.__('and more') : ''),
                'inside' => $network,
            ];
        }
    }
}
