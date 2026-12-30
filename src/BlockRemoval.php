<?php

namespace Ispgrid\Ipam;

use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\Block as BlockRecord;
use Ispgrid\Ipam\Net\Address;

/**
 * What deleting a block means. Blocks inside it always stay, and so do its addresses when a block is above it. Without
 * one they would be in no block at all, so they go too, and staff must say so.
 */
final readonly class BlockRemoval
{
    /**
     * @param  array<int, string>  $addresses  id => address and name, only those in no smaller block
     */
    private function __construct(public BlockRecord $block, public ?BlockRecord $above, public array $addresses) {}

    public static function of(BlockRecord $block): self
    {
        $inside = BlockRecord::query()
            ->where('section_id', $block->section_id)
            ->where('family', $block->family)
            ->where('first', '>=', $block->first->bytes)
            ->where('last', '<=', $block->last->bytes)
            ->where('prefix', '>', $block->prefix)
            ->orderBy('first')
            ->orderBy('prefix')
            ->toBase()
            ->get(['first', 'last'])
            ->all();
        $rows = AddressRecord::query()
            ->where('section_id', $block->section_id)
            ->where('family', $block->family)
            ->whereBetween('address', [$block->first->bytes, $block->last->bytes])
            ->orderBy('address')
            ->toBase()
            ->get(['id', 'address', 'hostname']);
        $addresses = [];
        $next = 0;

        // Both lists are in order, so one walk is enough.
        foreach ($rows as $row) {
            while (isset($inside[$next]) && strcmp($inside[$next]->last, $row->address) < 0) {
                $next++;
            }

            if (! isset($inside[$next]) || strcmp($inside[$next]->first, $row->address) > 0) {
                $addresses[(int) $row->id] = trim(Address::fromBytes($row->address)." {$row->hostname}");
            }
        }

        return new self($block, $block->above(), $addresses);
    }

    /**
     * Whether addresses are deleted with the block.
     */
    public function takesAddresses(): bool
    {
        return $this->above === null && $this->addresses !== [];
    }

    public function run(): void
    {
        DB::connection('ipam')->transaction(function (): void {
            $gone = $this->takesAddresses() ? $this->addresses : [];

            foreach (array_chunk(array_keys($gone), 1000) as $ids) {
                AddressRecord::query()->whereKey($ids)->delete();
            }

            History::record('block-deleted', (string) $this->block->network(), [
                ...$this->block->details(),
                'Addresses' => self::shortList($gone),
            ], [], ['section' => $this->block->section_id, 'block' => (string) $this->block->network()]);
            $this->block->delete();
        });
    }

    /**
     * @param  array<int, string>  $addresses
     */
    private static function shortList(array $addresses): string
    {
        $more = count($addresses) - 100;

        return implode(', ', array_slice($addresses, 0, 100)).($more > 0 ? " +{$more}" : '');
    }
}
