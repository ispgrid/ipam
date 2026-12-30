<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use Illuminate\Database\Eloquent\Collection;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Overlap;
use Ispgrid\Ipam\Search;
use Ispgrid\Ipam\Tree\BlockTree;
use Ispgrid\Ipam\Tree\TreeRows;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The add-on's first page: the blocks of a section inside each other, and tabs for the rest. The other tabs and the
 * forms are components of their own.
 */
new #[Title('IPAM')] class extends Component
{
    use AuthorizesEveryRequest;

    /**
     * With something in it, the page shows what it finds instead of the tabs.
     */
    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $section = '';

    #[Url]
    public string $tab = 'blocks';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    /**
     * Runs when the page opens and again on every later request of the open page.
     */
    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::VIEW);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function tabs(): array
    {
        return ['blocks' => __('Blocks'), 'nat' => __('NAT'), 'vlans' => __('VLANs')];
    }

    /**
     * The tab from the address bar, or the first one.
     */
    #[Computed]
    public function activeTab(): string
    {
        return isset($this->tabs[$this->tab]) ? $this->tab : 'blocks';
    }

    #[On('blocks-changed')]
    #[On('block-deleted')]
    #[On('addresses-changed')]
    public function refreshBlocks(): void
    {
        unset($this->rows, $this->found);
    }

    /**
     * @return ?array{rows: list<array<string, mixed>>, more: bool} null when nobody searches
     */
    #[Computed]
    public function found(): ?array
    {
        $user = auth()->user();

        return trim($this->search) === '' || $user === null ? null : app(Search::class)->find(mb_substr($this->search, 0, 100), $user);
    }

    /**
     * @return Collection<int, Section>
     */
    #[Computed]
    public function sections(): Collection
    {
        return Section::query()->orderBy('name')->get();
    }

    /**
     * The section from the address bar, or the one with ISPGrid's ranges.
     */
    #[Computed]
    public function current(): Section
    {
        return $this->sections->firstWhere('id', (int) $this->section) ?? $this->sections->firstOrFail(fn (Section $section): bool => $section->is_ispgrid);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function sectionOptions(): array
    {
        return $this->sections->count() > 1 ? $this->sections->pluck('name', 'id')->all() : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function rows(): array
    {
        return TreeRows::of(BlockTree::for($this->current));
    }

    #[Computed]
    public function ispgridIsTooOld(): bool
    {
        return $this->current->is_ispgrid && ! app(IspgridRanges::class)->available();
    }

    /**
     * @return list<Overlap>
     */
    #[Computed]
    public function overlaps(): array
    {
        return Overlap::all();
    }

    #[Computed]
    public function mayEdit(): bool
    {
        return auth()->user()?->can(Abilities::EDIT) ?? false;
    }

    /**
     * Nothing was written down here yet, and this member of staff may bring it over from phpIPAM.
     */
    #[Computed]
    public function isNew(): bool
    {
        return $this->mayEdit && Block::query()->doesntExist();
    }
};
