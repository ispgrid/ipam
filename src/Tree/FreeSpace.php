<?php

namespace Ispgrid\Ipam\Tree;

use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Block;
use Ispgrid\Ipam\Net\Span;

/**
 * What is still free in a block. A block that something touches is split in two until each half is free or taken.
 */
final class FreeSpace
{
    /**
     * The free pieces, largest first.
     *
     * @param  list<Span>  $taken
     * @return list<Block>
     */
    public static function pieces(Block $in, array $taken, int $limit = PHP_INT_MAX): array
    {
        $pieces = [];
        $level = [[$in, $taken]];

        // One size after the other, so the largest come first and a huge IPv6 block stops at the limit.
        while ($level !== [] && count($pieces) < $limit) {
            $next = [];

            foreach ($level as [$block, $near]) {
                $touching = self::touching($block, $near);

                if ($touching === []) {
                    $pieces[] = $block;
                } elseif (! self::covered($block, $touching)) {
                    foreach ($block->halves() as $half) {
                        $next[] = [$half, $touching];
                    }
                }
            }

            $level = $next;
        }

        return array_slice($pieces, 0, $limit);
    }

    /**
     * The first block of this size where nothing is taken and no address is recorded. Null when there is none, or
     * the size is not smaller than the block itself.
     *
     * @param  list<Span>  $taken
     */
    public static function first(Block $in, int $prefix, array $taken, AddressSet $addresses): ?Block
    {
        return $prefix <= $in->prefix || $prefix > $in->first->bits() ? null : self::firstIn($in, $prefix, $taken, $addresses);
    }

    /**
     * The first address that is in none of the taken ranges and not recorded.
     *
     * @param  list<Span>  $taken
     */
    public static function nextAddress(Span $in, array $taken, AddressSet $addresses): ?Address
    {
        $taken = array_filter($taken, fn (Span $span): bool => $span->touches($in));
        usort($taken, fn (Span $a, Span $b): int => $a->first->compare($b->first));
        $candidate = $addresses->firstMissing($in->first, $in->last);

        foreach ($taken as $span) {
            if ($candidate === null) {
                return null;
            }

            if ($span->contains($candidate)) {
                $after = $span->last->next();
                $candidate = $after === null ? null : $addresses->firstMissing($after, $in->last);
            }
        }

        return $candidate;
    }

    /**
     * @param  list<Span>  $taken
     */
    private static function firstIn(Block $in, int $prefix, array $taken, AddressSet $addresses): ?Block
    {
        $touching = self::touching($in, $taken);

        if ($touching === [] && $addresses->count($in->span()) === 0) {
            return Block::around($in->first, $prefix);
        }

        if ($in->prefix === $prefix || self::covered($in, $touching)) {
            return null;
        }

        [$low, $high] = $in->halves();

        return self::firstIn($low, $prefix, $touching, $addresses) ?? self::firstIn($high, $prefix, $touching, $addresses);
    }

    /**
     * @param  list<Span>  $taken
     * @return list<Span>
     */
    private static function touching(Block $block, array $taken): array
    {
        return array_values(array_filter($taken, fn (Span $span): bool => $span->touches($block)));
    }

    /**
     * @param  list<Span>  $touching
     */
    private static function covered(Block $block, array $touching): bool
    {
        return array_any($touching, fn (Span $span): bool => $span->contains($block));
    }
}
