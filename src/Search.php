<?php

namespace Ispgrid\Ipam;

use App\Models\User;
use App\Support\Addons\IpInventoryAddress;
use App\Support\Addons\IpInventoryRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Ispgrid\Ipam\Models\Address as AddressRecord;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Ispgrid\Ipam\Net\Address;
use Ispgrid\Ipam\Net\Span;
use Ispgrid\Ipam\Tree\AddressList;
use Ispgrid\Ipam\Tree\BlockTree;
use Ispgrid\Ipam\Tree\Node;

/**
 * One box for everything, over all sections: an address, a block or the start of an address, a name, device, note,
 * VLAN number or a customer's name or username.
 *
 * @phpstan-type Row array{key: string, kind: string, title: string, text: string, section: string, href: ?string, open: ?array{section: int, within: string, id: int}}
 */
final class Search
{
    /**
     * How many of each kind are shown.
     */
    public const EACH = 20;

    private const NAMED_BLOCKS = 5;

    /**
     * @var list<Row>
     */
    private array $rows = [];

    private bool $more = false;

    /**
     * @var Collection<int, Section>
     */
    private Collection $sections;

    public function __construct(private readonly IspgridRanges $ispgrid)
    {
        $this->sections = new Collection;
    }

    /**
     * @return array{rows: list<Row>, more: bool}
     */
    public function find(string $text, User $user): array
    {
        $this->rows = [];
        $this->more = false;
        $this->sections = Section::query()->orderBy('name')->get()->keyBy('id');
        $text = trim($text);
        $span = Span::parse($text) ?? $this->startOf($text);

        match (true) {
            $text === '' => null,
            $span === null => $this->byText($text, $user),
            $span->first->compare($span->last) === 0 => $this->sections->each(fn (Section $section) => $this->address($section, $span->first, $user)),
            default => $this->inside($span),
        };

        return ['rows' => $this->rows, 'more' => $this->more];
    }

    /**
     * "203.0" while somebody is still typing means everything that starts with it.
     */
    private function startOf(string $text): ?Span
    {
        if (preg_match('/^\d{1,3}\.(?:\d{1,3}(?:\.\d{1,3})?)?\.?$/D', $text) !== 1) {
            return null;
        }

        $parts = explode('.', rtrim($text, '.'));
        $end = fn (string $fill): string => implode('.', array_pad($parts, 4, $fill));

        return Span::parse("{$end('0')}-{$end('255')}");
    }

    /**
     * One address: who has it, where it sits and which NAT uses it.
     */
    private function address(Section $section, Address $address, User $user): void
    {
        $one = Span::between($address, $address);
        $range = array_find($this->ranges($section), fn (IpInventoryRange $range): bool => $this->span($range)->contains($address));
        $block = BlockTree::holding($section, $address);
        $node = new Node($one, null, null, $range, [], 0, false, false, $one, 0, 1);
        $row = (new AddressList($section, $node, $this->ispgrid, $this->seesCustomers($user)))->page(1)[0];

        if ($row['free'] && $range === null && $block === null) {
            return;
        }

        $within = $block?->network()->span() ?? ($range === null ? $one : $this->span($range));
        $this->add(
            $section,
            $row['customer'] ? __('Customer') : __('Address'),
            (string) $address,
            [$row['customer'] ? '' : ($row['free'] ? __('Free') : $row['state']), $row['name'], $row['login'], $row['device'], $row['note']],
            $row['href'],
            $row['id'] === null ? null : ['section' => $section->id, 'within' => (string) $within, 'id' => $row['id']],
        );
        $this->sitsIn($section, $one, $block, $range);
        $this->nats(Nat::touching($section, $one));
    }

    /**
     * What is inside a block, or the block that holds it.
     */
    private function inside(Span $span): void
    {
        foreach ($this->sections as $section) {
            $ranges = array_filter($this->ranges($section), fn (IpInventoryRange $range): bool => $span->contains($this->span($range)));
            $blocks = $this->within(Block::query(), $section, $span, 'first', 'last')->with('vlan')->limit(self::EACH + 1)->get();
            $holding = BlockTree::holding($section, $span);

            if ($holding !== null && ! $span->contains($holding->network())) {
                $this->sitsIn($section, $span, $holding, null);
            }

            $this->blocks($section, $blocks, array_values($ranges));
            $this->addresses($this->within(AddressRecord::query(), $section, $span, 'address', 'address')->limit(self::EACH + 1)->get());
        }
    }

    private function byText(string $text, User $user): void
    {
        foreach ($this->sections as $section) {
            $ranges = array_filter($this->ranges($section), fn (IpInventoryRange $range): bool => mb_stripos($range->name, $text) !== false);
            $blocks = $this->matching(Block::query()->where('section_id', $section->id), $text, 'name', 'device', 'note');
            $this->blocks($section, $blocks->with('vlan')->orderBy('family')->orderBy('first')->orderBy('prefix')->limit(self::EACH + 1)->get(), array_values($ranges));
        }

        $this->addresses($this->matching(AddressRecord::query(), $text, 'hostname', 'device', 'note')->orderBy('family')->orderBy('address')->limit(self::EACH + 1)->get());

        if ($this->seesCustomers($user)) {
            $this->customers($text);
        }

        $this->vlans(Vlan::query()
            ->where(fn (Builder $vlans) => $this->matching($vlans, $text, 'place', 'name', 'note')->when(ctype_digit($text), fn (Builder $any) => $any->orWhere('number', (int) $text)))
            ->with('blocks')->orderBy('number')->orderBy('place')->limit(self::EACH + 1)->get());
        $this->nats($this->matching(Nat::query(), $text, 'name', 'device', 'note')->with('sides')->inOrder()->limit(self::EACH + 1)->get());
    }

    /**
     * @param  Collection<int, Block>  $blocks
     * @param  list<IpInventoryRange>  $ranges
     */
    private function blocks(Section $section, Collection $blocks, array $ranges): void
    {
        $lines = [];

        foreach ($blocks as $block) {
            $lines[(string) $block->network()] = ['span' => $block->network()->span(), 'block' => $block, 'range' => null];
        }

        foreach ($ranges as $range) {
            $key = (string) $this->span($range);
            $lines[$key] = ['span' => $this->span($range), 'block' => $lines[$key]['block'] ?? null, 'range' => $range];
        }

        usort($lines, fn (array $a, array $b): int => $a['span']->first->compare($b['span']->first) ?: $b['span']->last->compare($a['span']->last));

        foreach ($this->first($lines) as $line) {
            $this->add($section, __('Block'), (string) $line['span'], $this->aboutBlock($line['block'], $line['range']), $this->page($line['block'], $line['range']));
        }
    }

    /**
     * @param  Collection<int, AddressRecord>  $records
     */
    private function addresses(Collection $records): void
    {
        foreach ($this->first($records->all()) as $record) {
            $this->add(
                $this->sections[$record->section_id],
                __('Address'),
                (string) $record->address,
                [$record->state->label(), $record->hostname, $record->device, $record->note],
                open: ['section' => $record->section_id, 'within' => (string) (BlockTree::holding($this->sections[$record->section_id], $record->address)?->network() ?? $record->address), 'id' => $record->id],
            );
        }
    }

    private function customers(string $text): void
    {
        $section = $this->sections->firstOrFail(fn (Section $section): bool => $section->is_ispgrid);
        $all = Span::parse('0.0.0.0-255.255.255.255');
        $known = array_filter($all === null ? [] : $this->ispgrid->addresses($all), fn (IpInventoryAddress $one): bool => $one->accountId !== null);
        $names = $this->ispgrid->names($known);
        $known = array_filter($known, fn (IpInventoryAddress $one): bool => mb_stripos((string) $one->username, $text) !== false || mb_stripos($names[$one->accountId] ?? '', $text) !== false);

        foreach ($this->first(array_values($known)) as $one) {
            $this->add($section, __('Customer'), $one->address, [$names[$one->accountId] ?? '', $one->username, __('From ISPGrid')], $one->href);
        }
    }

    /**
     * @param  Collection<int, Vlan>  $vlans
     */
    private function vlans(Collection $vlans): void
    {
        foreach ($this->first($vlans->all()) as $vlan) {
            $names = $vlan->blocks->map(fn (Block $block): string => (string) $block->network());
            $more = $names->count() - self::NAMED_BLOCKS;
            $blocks = $names->take(self::NAMED_BLOCKS)->implode(', ');

            $this->add(null, __('VLAN'), $vlan->label(), [
                $vlan->name,
                $vlan->note,
                $more > 0 ? __(':blocks and :count more', ['blocks' => $blocks, 'count' => $more]) : $blocks,
            ], route('ipam.index', ['tab' => 'vlans']));
        }
    }

    /**
     * @param  Collection<int, Nat>  $nats
     */
    private function nats(Collection $nats): void
    {
        foreach ($this->first($nats->all()) as $nat) {
            $this->add(
                $this->sections[$nat->section_id],
                __('NAT'),
                "{$nat->text(NatSide::PRIVATE)} → {$nat->text(NatSide::PUBLIC)}",
                [$nat->kind->label(), $nat->name, $nat->device, $nat->note],
                route('ipam.index', ['tab' => 'nat', 'section' => $nat->section_id]),
            );
        }
    }

    /**
     * The smallest block or range that holds these addresses.
     */
    private function sitsIn(Section $section, Span $span, ?Block $block, ?IpInventoryRange $range): void
    {
        // The range is the smaller one unless the block is inside it.
        if ($range !== null && $block !== null && $this->span($range)->contains($block->network()) && (string) $this->span($range) !== (string) $block->network()) {
            $range = null;
        }

        if ($block === null && $range === null) {
            return;
        }

        $here = $range === null ? $block?->network()->span() : $this->span($range);
        $isBlock = $block !== null && (string) $here === (string) $block->network();
        $above = $isBlock ? $block->above() : $block;

        $this->add($section, __('Sits in'), (string) $here, [
            ...$this->aboutBlock($isBlock ? $block : null, $range, withNote: false, marked: false),
            $above === null ? '' : __('inside :block', ['block' => (string) $above->network()]),
        ], $this->page($isBlock ? $block : null, $range));
    }

    /**
     * @return list<?string>
     */
    private function aboutBlock(?Block $block, ?IpInventoryRange $range, bool $withNote = true, bool $marked = true): array
    {
        return [
            $block?->name ?: $range?->name,
            $block?->vlan === null ? '' : __('VLAN :number', ['number' => $block->vlan->number]),
            $block?->device,
            $withNote ? $block?->note : '',
            $marked && $range !== null ? 'ISPGrid' : '',
        ];
    }

    private function page(?Block $block, ?IpInventoryRange $range): string
    {
        return $block !== null ? route('ipam.blocks.show', $block->id) : route('ipam.ranges.show', (int) $range?->id);
    }

    /**
     * @param  list<?string>  $text  what is known, in order; empty parts are left out
     * @param  ?array{section: int, within: string, id: int}  $open  what the window of an address needs
     */
    private function add(?Section $section, string $kind, string $title, array $text, ?string $href = null, ?array $open = null): void
    {
        $this->rows[] = [
            'key' => count($this->rows).'-'.$title,
            'kind' => $kind,
            'title' => $title,
            'text' => implode(', ', array_map(fn (string $part): string => Str::limit($part, 120), array_filter($text, fn (?string $part): bool => (string) $part !== ''))),
            'section' => $section !== null && $this->sections->count() > 1 ? $section->name : '',
            'href' => $href,
            'open' => $open,
        ];
    }

    /**
     * @template TItem
     *
     * @param  array<int, TItem>  $items
     * @return array<int, TItem>
     */
    private function first(array $items): array
    {
        $this->more = $this->more || count($items) > self::EACH;

        return array_slice($items, 0, self::EACH);
    }

    /**
     * Only rows with this text in one of the columns, where % and _ mean themselves.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function matching(Builder $query, string $text, string ...$columns): Builder
    {
        return $query->where(function (Builder $any) use ($text, $columns): void {
            foreach ($columns as $column) {
                $any->orWhere($column, 'like', '%'.addcslashes($text, '\\%_').'%');
            }
        });
    }

    /**
     * Only rows that lie in these addresses.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function within(Builder $query, Section $section, Span $span, string $first, string $last): Builder
    {
        return $query->where('section_id', $section->id)->where('family', $span->first->family())
            ->where($first, '>=', $span->first->bytes)->where($last, '<=', $span->last->bytes)->orderBy($first);
    }

    /**
     * @return list<IpInventoryRange>
     */
    private function ranges(Section $section): array
    {
        return $section->is_ispgrid ? $this->ispgrid->ranges() : [];
    }

    private function span(IpInventoryRange $range): Span
    {
        return Span::parse($range->cidr ?? "{$range->first}-{$range->last}") ?? Span::parse('0.0.0.0') ?? throw new \LogicException;
    }

    private function seesCustomers(User $user): bool
    {
        return $user->can('view-customers');
    }
}
