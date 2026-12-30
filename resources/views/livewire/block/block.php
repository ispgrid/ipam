<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use Illuminate\Database\Eloquent\Collection as Records;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Overlap;
use Ispgrid\Ipam\Tree\AddressList;
use Ispgrid\Ipam\Tree\BlockTree;
use Ispgrid\Ipam\Tree\Node;
use Ispgrid\Ipam\Tree\TreeRows;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One block: a recorded one, or an IP range of ISPGrid that nobody recorded here.
 */
new class extends Component
{
    use AuthorizesEveryRequest, WithPagination;

    /**
     * How many NAT entries the page lists. The tab NAT has them all.
     */
    public const NATS = 50;

    #[Locked]
    public ?int $blockId = null;

    #[Locked]
    public ?int $rangeId = null;

    #[Locked]
    public int $sectionId;

    public function mount(?int $block = null, ?int $range = null): void
    {
        $this->authorizeAccess();
        $this->blockId = $block;
        $this->rangeId = $range;
        $this->sectionId = $block === null ? Section::ispgrid()->id : Block::query()->findOrFail($block)->section_id;
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::VIEW);
    }

    #[On('blocks-changed')]
    #[On('addresses-changed')]
    #[On('nats-changed')]
    public function refreshPage(): void
    {
        unset($this->tree, $this->node, $this->list, $this->rows, $this->addresses, $this->nats, $this->nextFree, $this->facts, $this->history);
    }

    #[On('block-deleted')]
    public function leave(): void
    {
        $this->redirectRoute('ipam.index', ['section' => $this->sectionId], navigate: true);
    }

    #[Computed]
    public function section(): Section
    {
        return Section::query()->findOrFail($this->sectionId);
    }

    #[Computed]
    public function tree(): BlockTree
    {
        return BlockTree::for($this->section);
    }

    #[Computed]
    public function node(): Node
    {
        $node = $this->blockId === null
            ? $this->tree->range((int) $this->rangeId)
            : $this->tree->node(Block::query()->findOrFail($this->blockId)->network());

        return $node ?? abort(404);
    }

    /**
     * The line above this one: its network and page.
     *
     * @return ?array{network: string, href: string}
     */
    #[Computed]
    public function above(): ?array
    {
        $above = $this->tree->above($this->node);

        return $above === null ? null : ['network' => (string) $above->span, 'href' => TreeRows::href($above)];
    }

    /**
     * @return list<array{label: string, value: string, mono: bool}>
     */
    #[Computed]
    public function facts(): array
    {
        $node = $this->node;
        $fact = fn (string $label, string $value, bool $mono = false): array => ['label' => $label, 'value' => $value === '' ? __('None') : $value, 'mono' => $mono && $value !== ''];
        $facts = [$fact(__('How full'), TreeRows::fullness($node))];

        if ($node->range !== null) {
            $facts[] = $fact(__('Customers'), number_format($node->range->givenOut));
            $facts[] = $fact(__('Gateway'), (string) $node->range->gateway, mono: true);
            $facts[] = $fact(__('Kind'), $node->range->kind === 'ipoe' ? 'IPoE' : 'PPPoE');
        } else {
            $facts[] = $fact(__('Next free'), (string) $this->tree->nextAddress($node), mono: true);
        }

        if ($node->range === null || $node->block?->vlan !== null) {
            $facts[] = $fact(__('VLAN'), (string) $node->block?->vlan?->label());
        }

        if ($node->range === null || (string) $node->block?->device !== '') {
            $facts[] = $fact(__('Router or device'), (string) $node->block?->device);
        }

        return $facts;
    }

    /**
     * The blocks inside.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function rows(): array
    {
        return TreeRows::inside($this->node);
    }

    #[Computed]
    public function list(): AddressList
    {
        return new AddressList($this->section, $this->node, app(IspgridRanges::class), auth()->user()?->can('view-customers') ?? false);
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    #[Computed]
    public function addresses(): LengthAwarePaginator
    {
        return new LengthAwarePaginator($this->list->page($this->getPage()), $this->list->count(), AddressList::PER_PAGE, $this->getPage());
    }

    /**
     * The NAT entries that touch this block.
     *
     * @return Records<int, Nat>
     */
    #[Computed]
    public function nats(): Records
    {
        return Nat::touching($this->section, $this->node->span);
    }

    /**
     * The address that "Add address" starts with.
     */
    #[Computed]
    public function nextFree(): string
    {
        return (string) $this->tree->nextAddress($this->node);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function history(): Collection
    {
        return History::for(['section' => $this->sectionId, 'block' => (string) $this->node->span]);
    }

    #[Computed]
    public function ispgridIsTooOld(): bool
    {
        return $this->section->is_ispgrid && ! app(IspgridRanges::class)->available();
    }

    /**
     * Those of this range, or of the ranges among this block's addresses when it is in another section.
     *
     * @return list<Overlap>
     */
    #[Computed]
    public function overlaps(): array
    {
        return array_values(array_filter(Overlap::all(), fn (Overlap $one): bool => $this->node->range !== null
            ? $one->range->id === $this->node->range->id
            : $one->section->id === $this->sectionId && $one->span->touches($this->node->span)));
    }

    #[Computed]
    public function mayEdit(): bool
    {
        return auth()->user()?->can(Abilities::EDIT) ?? false;
    }

    public function render(): mixed
    {
        return $this->view()->title((string) $this->node->span);
    }
};
