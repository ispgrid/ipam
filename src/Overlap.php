<?php

namespace Ispgrid\Ipam;

use App\Support\Addons\IpInventoryAddress;
use App\Support\Addons\IpInventoryRange;
use Illuminate\Support\Collection;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Address as NetAddress;
use Ispgrid\Ipam\Net\Span;
use stdClass;

/**
 * An IP range of ISPGrid that is also written down in another section than the one that shows the ranges. IPAM compares
 * addresses within one section only, so nothing else would tell staff that customers can get addresses in use there.
 */
final readonly class Overlap
{
    /**
     * @param  ?int  $blockId  the block to look at there, null when it is several or none
     * @param  int  $addresses  how many addresses for customers are written down there
     */
    private function __construct(public IpInventoryRange $range, public Span $span, public Section $section, public ?int $blockId, public int $addresses) {}

    /**
     * A block alone counts only while the section with ISPGrid's ranges has none around the range: after that, two
     * sections would each point to the other. Private addresses may be in two places on purpose, public ones may not.
     *
     * @return list<self>
     */
    public static function all(): array
    {
        [$own, $others] = Section::query()->orderBy('name')->get()->partition(fn (Section $section): bool => $section->is_ispgrid);

        if ($others->isEmpty()) {
            return [];
        }

        $ispgrid = app(IspgridRanges::class);
        // ISPGrid's ranges are IPv4. The smallest block comes first.
        $blocks = Block::query()->toBase()->where('family', 4)->orderByDesc('prefix')->get(['id', 'section_id', 'first', 'last']);
        $overlaps = [];

        foreach ($ispgrid->ranges() as $range) {
            $span = Span::parse("{$range->first}-{$range->last}");

            if ($span === null) {
                continue;
            }

            $touching = $blocks->filter(fn (stdClass $block): bool => strcmp($block->first, $span->last->bytes) <= 0 && strcmp($block->last, $span->first->bytes) >= 0);
            $around = $touching->filter(fn (stdClass $block): bool => strcmp($block->first, $span->first->bytes) <= 0 && strcmp($block->last, $span->last->bytes) >= 0);

            $hasPlace = $around->whereIn('section_id', $own->modelKeys())->isNotEmpty();

            if ($hasPlace && $span->first->isPrivate()) {
                continue;
            }

            $addresses = self::addresses($ispgrid, $range, $span, $others);

            foreach ($others as $section) {
                $there = $touching->where('section_id', $section->id);
                $count = $addresses[$section->id] ?? 0;

                if ($count > 0 || (! $hasPlace && $there->isNotEmpty())) {
                    $block = $around->firstWhere('section_id', $section->id) ?? ($there->count() === 1 ? $there->first() : null);
                    $overlaps[] = new self($range, $span, $section, $block?->id, $count);
                }
            }
        }

        return $overlaps;
    }

    /**
     * Where staff see what is written down there.
     */
    public function href(): string
    {
        return $this->blockId === null ? route('ipam.index', ['section' => $this->section->id]) : route('ipam.blocks.show', $this->blockId);
    }

    /**
     * How many of the range's addresses for customers each section has written down.
     *
     * @param  Collection<int, Section>  $sections
     * @return array<int, int> by section id
     */
    private static function addresses(IspgridRanges $ispgrid, IpInventoryRange $range, Span $span, Collection $sections): array
    {
        $written = Address::query()->toBase()
            ->whereIn('section_id', $sections->pluck('id'))
            ->whereBetween('address', [$span->first->bytes, $span->last->bytes])
            ->where('family', 4)
            ->get(['section_id', 'address']);

        if ($written->isEmpty()) {
            return [];
        }

        $takenOut = array_filter($ispgrid->addresses($span), fn (IpInventoryAddress $address): bool => $address->state === IpInventoryAddress::TAKEN_OUT);
        $notForCustomers = array_map(
            fn (string $address): ?string => NetAddress::parse($address)?->bytes,
            [...array_column($takenOut, 'address'), (string) $range->gateway],
        );

        return $written->reject(fn (stdClass $row): bool => in_array($row->address, $notForCustomers, true))->countBy('section_id')->all();
    }
}
