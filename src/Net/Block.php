<?php

namespace Ispgrid\Ipam\Net;

use LogicException;
use Stringable;

/**
 * A block of addresses with its size, such as 192.0.2.0/24 or 2001:db8::/32. Two blocks either contain each other or
 * do not touch.
 */
final readonly class Block implements Stringable
{
    private function __construct(public Address $first, public Address $last, public int $prefix) {}

    /**
     * Null when the text is not a block, or its address is not the first one of the block (10.0.0.5/24).
     */
    public static function parse(string $text): ?self
    {
        [$address, $prefix] = self::read($text) ?? [null, 0];

        if ($address === null) {
            return null;
        }

        $block = self::around($address, $prefix);

        return $block->first->bytes === $address->bytes ? $block : null;
    }

    /**
     * The block that the text means: 10.0.0.5/24 gives 10.0.0.0/24. Null when it is not an address with a size.
     */
    public static function suggest(string $text): ?self
    {
        [$address, $prefix] = self::read($text) ?? [null, 0];

        return $address === null ? null : self::around($address, $prefix);
    }

    /**
     * The block of this size that holds the address.
     */
    public static function around(Address $address, int $prefix): self
    {
        $length = strlen($address->bytes);
        $mask = str_repeat("\xff", intdiv($prefix, 8));

        if ($prefix % 8 !== 0) {
            $mask .= chr((0xFF << (8 - $prefix % 8)) & 0xFF);
        }

        $mask = str_pad($mask, $length, "\0");

        return new self(
            Address::fromBytes($address->bytes & $mask),
            Address::fromBytes($address->bytes | ~$mask),
            $prefix,
        );
    }

    public function span(): Span
    {
        return Span::between($this->first, $this->last);
    }

    public function contains(self|Address|Span $other): bool
    {
        return $this->span()->contains($other);
    }

    /**
     * @return array{self, self}
     */
    public function halves(): array
    {
        if ($this->prefix === $this->first->bits()) {
            throw new LogicException("One address cannot be split: {$this}.");
        }

        return [self::around($this->first, $this->prefix + 1), self::around($this->last, $this->prefix + 1)];
    }

    /**
     * How many addresses it has, as text because an IPv6 block has more than PHP can count. Null above 2^64.
     */
    public function addresses(): ?string
    {
        $bits = $this->first->bits() - $this->prefix;

        return match (true) {
            $bits > 64 => null,
            $bits === 64 => '18446744073709551616',
            default => sprintf('%u', 1 << $bits),
        };
    }

    /**
     * The addresses a device can have. IPv4 leaves out the first (the network) and the last (broadcast), unless every
     * address can be used or the block is a /31 or /32. IPv6 has neither.
     */
    public function usable(bool $everyAddress): Span
    {
        $first = $this->first->next();
        $last = $this->last->previous();

        return $everyAddress || $this->prefix > 30 || $this->first->family() === 6 || $first === null || $last === null
            ? $this->span()
            : Span::between($first, $last);
    }

    public function __toString(): string
    {
        return "{$this->first}/{$this->prefix}";
    }

    /**
     * @return ?array{Address, int}
     */
    private static function read(string $text): ?array
    {
        if (preg_match('#^\s*([0-9a-fA-F.:]+)\s*/\s*(0|[1-9][0-9]{0,2})\s*$#', $text, $matches) !== 1) {
            return null;
        }

        $address = Address::parse($matches[1]);
        $prefix = (int) $matches[2];

        return $address === null || $prefix > $address->bits() ? null : [$address, $prefix];
    }
}
