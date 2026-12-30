<?php

namespace Ispgrid\Ipam;

use App\Models\Account;
use App\Support\Addons\IpInventory;
use App\Support\Addons\IpInventoryAddress;
use App\Support\Addons\IpInventoryRange;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Span;

/**
 * What ISPGrid knows: its IP ranges and which customer has which static IP. It is asked each time and never stored.
 * An ISPGrid older than 0.1.41 cannot answer: then there are no ranges, and the pages say so.
 */
final readonly class IspgridRanges
{
    public function __construct(private ?IpInventory $inventory) {}

    public function available(): bool
    {
        return $this->inventory !== null;
    }

    /**
     * @return list<IpInventoryRange>
     */
    public function ranges(): array
    {
        return $this->inventory?->ranges() ?? [];
    }

    /**
     * The addresses that are not free: given to a customer, or taken out in ISPGrid.
     *
     * @return list<IpInventoryAddress>
     */
    public function addresses(Span $in): array
    {
        return $this->inventory?->addresses((string) $in->first, (string) $in->last) ?? [];
    }

    /**
     * The full names of the customers who have these addresses, left out when a customer has none.
     *
     * @param  array<IpInventoryAddress>  $addresses
     * @return array<int, string> by account id
     */
    public function names(array $addresses): array
    {
        $ids = array_filter(array_map(fn (IpInventoryAddress $address): ?int => $address->accountId, $addresses));

        return Account::query()->whereIntegerInRaw('id', $ids)->pluck('fullname', 'id')
            ->map(fn (?string $name): string => trim((string) $name))
            ->filter(fn (string $name): bool => $name !== '')
            ->all();
    }

    /**
     * Whether ISPGrid could give this address to a customer, or already has. IPAM does not take such an address for
     * something else. Only the section that shows ISPGrid's ranges knows them.
     */
    public function reserves(Section $section, Address $address): bool
    {
        return $section->is_ispgrid && ($this->inventory?->isForCustomers((string) $address) ?? false);
    }
}
