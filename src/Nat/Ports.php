<?php

namespace Ispgrid\Ipam\Nat;

use Stringable;

/**
 * One port, or the ports from the first to the last.
 */
final readonly class Ports implements Stringable
{
    private const LAST = 65535;

    private function __construct(public int $first, public int $last) {}

    /**
     * Reads "8443" or "8000-8010". Null when a port is not 1 to 65535, or the range ends before it starts.
     */
    public static function parse(string $text): ?self
    {
        if (preg_match('/^\s*(\d{1,5})\s*(?:-\s*(\d{1,5})\s*)?$/D', $text, $found) !== 1) {
            return null;
        }

        return self::between((int) $found[1], (int) ($found[2] ?? $found[1]));
    }

    public static function between(int $first, int $last): ?self
    {
        return $first < 1 || $last > self::LAST || $first > $last ? null : new self($first, $last);
    }

    public function touches(self $other): bool
    {
        return $this->first <= $other->last && $this->last >= $other->first;
    }

    public function label(): string
    {
        return $this->first === $this->last ? (string) $this->first : __(':first to :last', ['first' => $this->first, 'last' => $this->last]);
    }

    public function __toString(): string
    {
        return $this->first === $this->last ? (string) $this->first : "{$this->first}-{$this->last}";
    }
}
