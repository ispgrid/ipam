<?php

namespace Ispgrid\Ipam\Import;

/**
 * What the import will do, before anything is saved. Plain arrays, so it can wait in the cache while staff look at it.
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
     * @param  array{add: Add, present: array<string, int>, look: list<array{what: string, why: string}>}  $plan
     */
    public static function fromArray(array $plan): self
    {
        return new self($plan['add'], $plan['present'], $plan['look']);
    }

    /**
     * @return array{add: Add, present: array<string, int>, look: list<array{what: string, why: string}>}
     */
    public function toArray(): array
    {
        return ['add' => $this->add, 'present' => $this->present, 'look' => $this->look];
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
