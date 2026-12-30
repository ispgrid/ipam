<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use Illuminate\Database\Eloquent\Collection;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Tree\BlockTree;
use Ispgrid\Ipam\Tree\TreeRows;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The add-on's first page: the blocks of a section inside each other. The forms are components of their own.
 */
new #[Title('IPAM')] class extends Component
{
    use AuthorizesEveryRequest;

    #[Url]
    public string $section = '';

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

    #[On('blocks-changed')]
    #[On('block-deleted')]
    public function refreshBlocks(): void
    {
        unset($this->rows);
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

    #[Computed]
    public function mayEdit(): bool
    {
        return auth()->user()?->can(Abilities::EDIT) ?? false;
    }
};
