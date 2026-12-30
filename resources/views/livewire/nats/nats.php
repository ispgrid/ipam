<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\Section;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The tab NAT of the first page: the entries of one section.
 */
new class extends Component
{
    use AuthorizesEveryRequest, WithPagination;

    #[Locked]
    public int $sectionId;

    public function mount(int $section): void
    {
        $this->authorizeAccess();
        $this->sectionId = Section::query()->findOrFail($section)->id;
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::VIEW);
    }

    #[On('nats-changed')]
    public function refreshNats(): void
    {
        unset($this->nats);
    }

    /**
     * @return LengthAwarePaginator<int, Nat>
     */
    #[Computed]
    public function nats(): LengthAwarePaginator
    {
        return Nat::query()->where('section_id', $this->sectionId)->with('sides')->inOrder()->paginate(100);
    }

    #[Computed]
    public function mayEdit(): bool
    {
        return auth()->user()?->can(Abilities::EDIT) ?? false;
    }
};
