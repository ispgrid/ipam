<?php

namespace Ispgrid\Ipam\Net;

use Stringable;

/**
 * One IPv4 or IPv6 address. Its bytes (inet_pton) are what the database keeps: in the same family their order is the
 * order of the addresses. Always compare them with compare() or ===, never with < or ==: PHP reads some of them as
 * numbers.
 */
final readonly class Address implements Stringable
{
    private const PRIVATE_BLOCKS = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', 'fc00::/7'];

    private const IPV4_AS_IPV6 = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    private function __construct(public string $bytes) {}

    /**
     * Null when the text is not one address. IPv4 written as IPv6 (::ffff:10.0.0.1) is refused, so an address has
     * one spelling only.
     */
    public static function parse(string $text): ?self
    {
        $text = trim($text);

        if (filter_var($text, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $bytes = (string) inet_pton($text);

        return strlen($bytes) === 16 && str_starts_with($bytes, self::IPV4_AS_IPV6) ? null : new self($bytes);
    }

    /**
     * @param  string  $bytes  4 or 16 bytes, as inet_pton gives them
     */
    public static function fromBytes(string $bytes): self
    {
        return new self($bytes);
    }

    /**
     * 4 or 6.
     */
    public function family(): int
    {
        return strlen($this->bytes) === 4 ? 4 : 6;
    }

    /**
     * How many bits the address has: 32 or 128.
     */
    public function bits(): int
    {
        return strlen($this->bytes) * 8;
    }

    /**
     * Null after the last address.
     */
    public function next(): ?self
    {
        return $this->step("\xff", "\x00", 1);
    }

    /**
     * Null before the first address.
     */
    public function previous(): ?self
    {
        return $this->step("\x00", "\xff", -1);
    }

    /**
     * Below 0 when this address comes first, 0 when they are the same. IPv4 comes before IPv6.
     */
    public function compare(self $other): int
    {
        return [strlen($this->bytes), strcmp($this->bytes, $other->bytes)] <=> [strlen($other->bytes), 0];
    }

    /**
     * Private use (RFC 1918 and IPv6 unique local) or CGNAT (100.64.0.0/10).
     */
    public function isPrivate(): bool
    {
        foreach (self::PRIVATE_BLOCKS as $block) {
            if (Block::parse($block)?->contains($this)) {
                return true;
            }
        }

        return false;
    }

    public function __toString(): string
    {
        return (string) inet_ntop($this->bytes);
    }

    /**
     * One address on or back: bytes at $full turn into $empty and carry over to the byte before.
     */
    private function step(string $full, string $empty, int $by): ?self
    {
        $bytes = $this->bytes;

        for ($i = strlen($bytes) - 1; $i >= 0; $i--) {
            if ($bytes[$i] !== $full) {
                $bytes[$i] = chr(ord($bytes[$i]) + $by);

                return new self($bytes);
            }

            $bytes[$i] = $empty;
        }

        return null;
    }
}
