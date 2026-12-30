<?php

namespace Ispgrid\Ipam\Tree;

use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Span;

/**
 * Many addresses, each once and in order, so counting them in a block takes a few steps however many there are.
 */
final readonly class AddressSet
{
    /**
     * @param  array<int, list<string>>  $sorted  the bytes of the addresses, per family (4 and 6)
     */
    private function __construct(private array $sorted) {}

    /**
     * @param  list<Address>  $addresses
     */
    public static function of(array $addresses): self
    {
        return self::ofBytes(array_map(fn (Address $address): string => $address->bytes, $addresses));
    }

    /**
     * @param  list<string>  $bytes  as in Address::$bytes, in any order
     */
    public static function ofBytes(array $bytes): self
    {
        $families = [4 => [], 6 => []];

        foreach ($bytes as $one) {
            $families[strlen($one) === 4 ? 4 : 6][] = $one;
        }

        // SORT_STRING: PHP reads some of these bytes as numbers.
        return new self(array_map(function (array $family): array {
            sort($family, SORT_STRING);

            return array_values(array_unique($family, SORT_STRING));
        }, $families));
    }

    public function count(Span $in): int
    {
        return $this->position($in->last, after: true) - $this->position($in->first);
    }

    /**
     * The first address from $from up to and including $last that is not in the set.
     */
    public function firstMissing(Address $from, Address $last): ?Address
    {
        $family = $this->sorted[$from->family()];

        for ($i = $this->position($from); ($family[$i] ?? null) === $from->bytes; $i++) {
            $next = $from->next();

            if ($next === null) {
                return null;
            }

            $from = $next;
        }

        return $from->compare($last) > 0 ? null : $from;
    }

    /**
     * How many addresses come before this one, or up to and including it.
     */
    private function position(Address $address, bool $after = false): int
    {
        $family = $this->sorted[$address->family()];
        $low = 0;
        $high = count($family);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            $order = strcmp($family[$middle], $address->bytes);

            if ($order < 0 || ($after && $order === 0)) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low;
    }
}
