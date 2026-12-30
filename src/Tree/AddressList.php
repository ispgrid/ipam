<?php

namespace Ispgrid\Ipam\Tree;

use App\Support\Addons\IpInventoryAddress;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Span;
use Ispgrid\Ipam\Words;

/**
 * The addresses of one block or range in order: what is recorded here, what ISPGrid gives to customers, what NAT uses,
 * and each stretch of free addresses as one row. A block with blocks inside shows only its own addresses, those in none of them.
 *
 * @phpstan-type Entry array{id: ?int, ispgrid: ?IpInventoryAddress, gateway: bool}
 * @phpstan-type Row array{key: string, address: string, state: string, color: string, name: string, login: string, href: ?string, device: string, note: string, nat: list<string>, customer: bool, id: ?int, add: string, free: bool}
 */
final class AddressList
{
    public const PER_PAGE = 100;

    /**
     * Rows before their text is made: the bytes of an address, or a free stretch.
     *
     * @var list<string|array{Address, Address, bool}>
     */
    private array $outline = [];

    /**
     * @var array<string, Entry>
     */
    private array $entries = [];

    /**
     * ISPGrid's ranges among these addresses.
     *
     * @var list<Node>
     */
    private array $ranges;

    /**
     * The NAT entries that touch these addresses.
     *
     * @var list<Nat>
     */
    private array $nats;

    /**
     * The first and last address of each of their sides, worked out once for all rows.
     *
     * @var list<array{string, string, Nat}>
     */
    private array $sides = [];

    /**
     * The full names of the customers on the page that is shown.
     *
     * @var array<int, string> by account id
     */
    private array $customers = [];

    /**
     * @param  bool  $names  whether the reader may see which customer has an address
     */
    public function __construct(private readonly Section $section, private readonly Node $node, private readonly IspgridRanges $ispgrid, private readonly bool $names)
    {
        $this->ranges = match (true) {
            $node->hasBlocks => [],
            $node->range !== null => [$node],
            default => $node->children,
        };

        $this->nats = array_values(Nat::touching($section, $node->span)->all());

        foreach ($this->nats as $nat) {
            foreach ($nat->sides as $side) {
                $this->sides[] = [$side->first->bytes, $side->last->bytes, $nat];
            }
        }

        $this->collect();
        $this->outline();
    }

    public function count(): int
    {
        return count($this->outline);
    }

    /**
     * @return list<Row>
     */
    public function page(int $page): array
    {
        $slice = array_slice($this->outline, (max(1, $page) - 1) * self::PER_PAGE, self::PER_PAGE);
        $ids = array_filter(array_map(fn (string|array $row): ?int => is_string($row) ? $this->entries[$row]['id'] : null, $slice));
        $records = AddressRecord::query()->findMany($ids)->keyBy('id');
        $this->customers = $this->names
            ? $this->ispgrid->names(array_filter(array_map(fn (string|array $row): ?IpInventoryAddress => is_string($row) ? $this->entries[$row]['ispgrid'] : null, $slice)))
            : [];

        return array_map(function (string|array $row) use ($records): array {
            if (is_array($row)) {
                return $this->free(...$row);
            }

            $entry = $this->entries[$row];
            $address = Address::fromBytes($row);
            $record = $entry['id'] === null ? null : $records->get($entry['id']);

            $details = $record === null ? $this->unrecorded($address, $entry) : $this->recorded($address, $record, $entry['ispgrid']);

            return ['nat' => $this->natOf($address)] + $details;
        }, $slice);
    }

    /**
     * Where the NAT entries lead to from this address.
     *
     * @return list<string>
     */
    private function natOf(Address $address): array
    {
        $texts = [];

        foreach ($this->sides as [$first, $last, $nat]) {
            // Bytes of another length are of the other family.
            if (strlen($first) === strlen($address->bytes) && strcmp($first, $address->bytes) <= 0 && strcmp($last, $address->bytes) >= 0) {
                $texts[$nat->id] ??= (string) $nat->seenFrom($address);
            }
        }

        return array_values($texts);
    }

    private function collect(): void
    {
        $span = $this->node->span;
        $rows = AddressRecord::query()->toBase()
            ->where('section_id', $this->section->id)
            ->where('family', $span->first->family())
            ->whereBetween('address', [$span->first->bytes, $span->last->bytes])
            ->orderBy('address')
            ->pluck('address', 'id');
        $blocks = $this->node->hasBlocks ? array_values(array_filter($this->node->children, fn (Node $child): bool => $child->network !== null)) : [];
        $next = 0;

        foreach ($this->own($rows->all()) as $bytes => $id) {
            $bytes = (string) $bytes;

            while (isset($blocks[$next]) && strcmp($blocks[$next]->span->last->bytes, $bytes) < 0) {
                $next++;
            }

            if (! isset($blocks[$next]) || strcmp($blocks[$next]->span->first->bytes, $bytes) > 0) {
                $this->entries[$bytes] = ['id' => $id, 'ispgrid' => null, 'gateway' => false];
            }
        }

        foreach ($this->ranges as $range) {
            $gateway = Address::parse((string) $range->range?->gateway);

            if ($gateway !== null && $this->node->span->contains($gateway)) {
                $this->entries[$gateway->bytes] = ['id' => $this->entries[$gateway->bytes]['id'] ?? null, 'ispgrid' => null, 'gateway' => true];
            }

            foreach ($this->ispgrid->addresses($range->span) as $known) {
                $bytes = Address::parse($known->address)->bytes ?? '';
                $this->entries[$bytes] = ['id' => $this->entries[$bytes]['id'] ?? null, 'ispgrid' => $known, 'gateway' => false];
            }
        }

        // SORT_STRING: PHP reads some of these bytes as numbers.
        ksort($this->entries, SORT_STRING);
    }

    /**
     * What is recorded here and the public addresses of NAT entries, in order.
     *
     * @param  array<int, string>  $recorded  the bytes of the addresses, by id
     * @return array<string, ?int> the id of the record, by the bytes of the address
     */
    private function own(array $recorded): array
    {
        $own = array_flip($recorded);

        foreach ($this->nats as $nat) {
            foreach ($nat->sides->where('side', NatSide::PUBLIC) as $side) {
                foreach ($side->addresses(Nat::COUNTED) as $bytes) {
                    if ($this->node->span->contains(Address::fromBytes($bytes))) {
                        $own[$bytes] ??= null;
                    }
                }
            }
        }

        // SORT_STRING: PHP reads some of these bytes as numbers.
        ksort($own, SORT_STRING);

        return $own;
    }

    private function outline(): void
    {
        $usable = $this->node->usable;
        $showFree = ! $this->node->hasBlocks && ! $this->node->whole;
        $from = $usable->first;

        foreach (array_keys($this->entries) as $bytes) {
            $bytes = (string) $bytes;

            if ($showFree && $from !== null && strcmp($from->bytes, $bytes) < 0 && $usable->contains($address = Address::fromBytes($bytes))) {
                $this->addFree($from, $address->previous() ?? $from);
            }

            if ($from !== null && strcmp($from->bytes, $bytes) <= 0) {
                $from = Address::fromBytes($bytes)->next();
            }

            $this->outline[] = $bytes;
        }

        if ($showFree && $from !== null && $from->compare($usable->last) <= 0) {
            $this->addFree($from, $usable->last);
        }
    }

    /**
     * A free stretch, cut where a range of ISPGrid begins or ends: its free addresses are for customers.
     */
    private function addFree(Address $first, Address $last): void
    {
        foreach ($this->ranges as $range) {
            if ($range->usable->first->compare($last) > 0 || $range->usable->last->compare($first) < 0) {
                continue;
            }

            if ($range->usable->first->compare($first) > 0) {
                $this->outline[] = [$first, $range->usable->first->previous() ?? $first, false];
                $first = $range->usable->first;
            }

            $end = $range->usable->last->compare($last) < 0 ? $range->usable->last : $last;
            $this->outline[] = [$first, $end, true];
            $next = $end->next();

            if ($next === null || $next->compare($last) > 0) {
                return;
            }

            $first = $next;
        }

        $this->outline[] = [$first, $last, false];
    }

    /**
     * @return Row
     */
    private function free(Address $first, Address $last, bool $forCustomers): array
    {
        $count = Span::between($first, $last)->count();

        return self::row((string) $first, [
            'address' => Words::stretch($first, $last),
            'state' => $count === null ? __('Free') : __(':count free', ['count' => number_format($count)]),
            'note' => $forCustomers ? __('For ISPGrid\'s customers') : '',
            'free' => true,
        ]);
    }

    /**
     * An address that nobody recorded here: ISPGrid or a NAT entry knows it.
     *
     * @param  Entry  $entry
     * @return Row
     */
    private function unrecorded(Address $address, array $entry): array
    {
        $known = $entry['ispgrid'];

        return self::row((string) $address, match (true) {
            $known === null && ! $entry['gateway'] => ['state' => __('Used'), 'add' => (string) $address],
            $known === null => ['state' => __('Gateway'), 'color' => 'blue', 'note' => __('From ISPGrid')],
            $known->state === IpInventoryAddress::TAKEN_OUT => ['state' => __('Free'), 'note' => __('Taken out in ISPGrid, so it can be used here'), 'add' => (string) $address],
            $known->accountId === null => ['state' => __('Used'), 'note' => __('Marked as used in ISPGrid')],
            default => [
                'state' => __('Customer'),
                'customer' => true,
                'color' => 'green',
                'name' => $this->names ? ($this->customers[$known->accountId] ?? (string) $known->username) : '',
                'login' => $this->names && isset($this->customers[$known->accountId]) ? (string) $known->username : '',
                'href' => $this->names ? $known->href : null,
                'note' => __('From ISPGrid'),
            ],
        });
    }

    /**
     * An address that is recorded here. When ISPGrid gives it to customers as well, staff must look at it.
     *
     * @return Row
     */
    private function recorded(Address $address, AddressRecord $record, ?IpInventoryAddress $known): array
    {
        $details = [
            'state' => $record->state->label(),
            'color' => match ($record->state->value) {
                'gateway' => 'blue',
                'reserved' => 'amber',
                default => 'zinc',
            },
            'name' => $record->hostname,
            'device' => $record->device,
            'note' => (string) $record->note,
            'id' => $record->id,
        ];

        if ($known?->state !== IpInventoryAddress::TAKEN_OUT && $this->isForCustomers($address)) {
            $details['state'] = __('Check');
            $details['color'] = 'amber';
            $details['note'] = match (true) {
                $known?->accountId === null => __('Written down here, but ISPGrid can give it to a customer'),
                $this->names => __('Written down here, but ISPGrid gave it to :username', ['username' => $this->inWords($known)]),
                default => __('Written down here, but ISPGrid gave it to a customer'),
            };
        }

        return self::row((string) $address, $details);
    }

    /**
     * "Ravi Kumar (ravi.kumar)", or the username when there is no name.
     */
    private function inWords(IpInventoryAddress $known): string
    {
        $name = $this->customers[$known->accountId] ?? '';

        return $name === '' ? (string) $known->username : "{$name} ({$known->username})";
    }

    private function isForCustomers(Address $address): bool
    {
        return array_any($this->ranges, fn (Node $range): bool => $range->usable->contains($address) && (string) $address !== $range->range?->gateway);
    }

    /**
     * @param  array<string, mixed>  $details
     * @return Row
     */
    private static function row(string $address, array $details): array
    {
        return $details + [
            'key' => $address, 'address' => $address, 'state' => '', 'color' => 'zinc', 'name' => '', 'login' => '', 'href' => null,
            'device' => '', 'note' => '', 'nat' => [], 'customer' => false, 'id' => null, 'add' => '', 'free' => false,
        ];
    }
}
