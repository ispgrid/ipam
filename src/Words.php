<?php

namespace Ispgrid\Ipam;

use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Span;

/**
 * Addresses as the screens write them.
 */
final class Words
{
    /**
     * "203.0.113.67 to .81": short when only the last number differs.
     */
    public static function stretch(Address $first, Address $last): string
    {
        if ($first->compare($last) === 0) {
            return (string) $first;
        }

        $short = $first->family() === 4 && substr($first->bytes, 0, 3) === substr($last->bytes, 0, 3);

        return __(':first to :last', ['first' => (string) $first, 'last' => $short ? '.'.ord($last->bytes[3]) : (string) $last]);
    }

    /**
     * "100.64.0.0/22" for a block, else the stretch. Two addresses are easier to read as "203.0.113.90 to .91".
     */
    public static function span(Span $span): string
    {
        return $span->count() === 2 || $span->block() === null ? self::stretch($span->first, $span->last) : (string) $span;
    }
}
