<?php

namespace Ispgrid\Ipam\Import;

/**
 * What the import will do, before anything is saved. It waits in the cache while staff look at it.
 *
 * @phpstan-type VlanRow array{number: int, place: string, name: string, note: ?string}
 * @phpstan-type BlockRow array{section: string, network: string, name: string, vlan: ?array{number: int, place: string}, device: string, everyAddress: bool, whole: bool, note: ?string}
 * @phpstan-type AddressRow array{section: string, address: string, state: string, hostname: string, device: string, note: ?string}
 * @phpstan-type NatRow array{section: string, kind: string, name: string, device: string, note: ?string, private: list<string>, public: list<string>, protocol: ?string, publicPorts: ?string, privatePorts: ?string}
 * @phpstan-type Add array{sections: list<string>, vlans: list<VlanRow>, blocks: list<BlockRow>, addresses: list<AddressRow>, nats: list<NatRow>}
 */
final readonly class ImportPlan
{
    /**
     * @param  Add  $add  what is new
     * @param  array<string, int>  $present  how many are here already, by the same keys
     * @param  list<array{what: string, why: string}>  $look  what staff should look at
     */
    public function __construct(public array $add, public array $present, public array $look) {}

    /**
     * As short text: ISPGrid's cache is a table that takes only text, and at most 16 MB in one place.
     */
    public function pack(): string
    {
        return base64_encode((string) gzcompress(json_encode([$this->add, $this->present, $this->look], JSON_THROW_ON_ERROR)));
    }

    /**
     * Null when it is not a packed plan, as when the cache no longer has it.
     */
    public static function unpack(mixed $packed): ?self
    {
        return is_string($packed) ? new self(...json_decode((string) gzuncompress((string) base64_decode($packed, true)), true, flags: JSON_THROW_ON_ERROR)) : null;
    }

    public function addsNothing(): bool
    {
        return array_filter($this->add) === [];
    }

    /**
     * phpIPAM had nothing to give at all.
     */
    public function isEmpty(): bool
    {
        return $this->addsNothing() && array_filter($this->present) === [] && $this->look === [];
    }
}
