<?php

namespace Ispgrid\Ipam\Net;

use Stringable;

/**
 * The addresses from the first to the last, both included. It need not be a block.
 */
final readonly class Span implements Stringable
{
    private function __construct(public Address $first, public Address $last) {}

    /**
     * Reads one address, a block (192.0.2.0/24) or a first-to-last range (192.0.2.10-192.0.2.20). Null when it is
     * none of them, or the last address comes before the first.
     */
    public static function parse(string $text): ?self
    {
        $block = Block::parse($text);

        if ($block !== null) {
            return $block->span();
        }

        $ends = array_map(Address::parse(...), explode('-', $text));
        $first = $ends[0];
        $last = $ends[count($ends) - 1];

        if (count($ends) > 2 || $first === null || $last === null) {
            return null;
        }

        return $first->family() !== $last->family() || $first->compare($last) > 0 ? null : new self($first, $last);
    }

    /**
     * @param  Address  $last  of the same family, not before $first
     */
    public static function between(Address $first, Address $last): self
    {
        return new self($first, $last);
    }

    /**
     * How many addresses, or null when there are more than PHP can count.
     */
    public function count(): ?int
    {
        $count = 0;

        foreach (str_split($this->last->bytes) as $i => $byte) {
            $count = $count * 256 + ord($byte) - ord($this->first->bytes[$i]);

            // Beyond this the next byte would no longer fit in 63 bits.
            if ($count > PHP_INT_MAX >> 9 && $i < strlen($this->last->bytes) - 1) {
                return null;
            }
        }

        return $count + 1;
    }

    public function contains(self|Address|Block $other): bool
    {
        [$first, $last] = $other instanceof Address ? [$other, $other] : [$other->first, $other->last];

        return $this->first->family() === $first->family()
            && $this->first->compare($first) <= 0
            && $this->last->compare($last) >= 0;
    }

    /**
     * Whether they share at least one address.
     */
    public function touches(self|Block $other): bool
    {
        return $this->first->family() === $other->first->family()
            && $this->first->compare($other->last) <= 0
            && $this->last->compare($other->first) >= 0;
    }

    /**
     * The block with exactly these addresses, if there is one.
     */
    public function block(): ?Block
    {
        $different = ltrim($this->first->bytes ^ $this->last->bytes, "\0");
        $bits = $different === '' ? 0 : (strlen($different) - 1) * 8 + strlen(decbin(ord($different[0])));
        $block = Block::around($this->first, $this->first->bits() - $bits);

        return $block->first->bytes === $this->first->bytes && $block->last->bytes === $this->last->bytes ? $block : null;
    }

    public function __toString(): string
    {
        return $this->first->bytes === $this->last->bytes
            ? (string) $this->first
            : (string) ($this->block() ?? "{$this->first}-{$this->last}");
    }
}
