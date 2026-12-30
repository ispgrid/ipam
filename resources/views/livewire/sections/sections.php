<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use App\Livewire\Concerns\ShowsToasts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Overlap;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Sections')] class extends Component
{
    use AuthorizesEveryRequest, ShowsToasts;

    /**
     * The section that is renamed, null for a new one.
     */
    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::EDIT);
    }

    /**
     * @return Collection<int, Section>
     */
    #[Computed]
    public function sections(): Collection
    {
        return Section::query()->withCount('blocks')->orderBy('name')->get();
    }

    /**
     * @return list<Overlap>
     */
    #[Computed]
    public function overlaps(): array
    {
        return Overlap::all();
    }

    public function create(): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $this->dispatch('modal-open', name: 'ipam-section-form');
    }

    public function edit(int $sectionId): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $section = Section::query()->findOrFail($sectionId);
        $this->editingId = $section->id;
        $this->name = $section->name;
        $this->dispatch('modal-open', name: 'ipam-section-form');
    }

    public function save(): void
    {
        $this->authorize(Abilities::EDIT);
        $section = $this->editingId === null ? new Section : Section::query()->findOrFail($this->editingId);
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:60', Rule::unique('ipam.sections', 'name')->ignore($section->id)]]);

        $old = $section->exists ? $section->name : null;

        try {
            DB::connection('ipam')->transaction(function () use ($section, $old): void {
                $section->fill(['name' => $this->name])->save();
                History::record($old === null ? 'section-added' : 'section-changed', $section->name, ['Name' => $old], ['Name' => $section->name], ['section' => $section->id]);
            });
        } catch (UniqueConstraintViolationException) {
            $this->addError('name', __(':name was just added by someone else.', ['name' => $this->name]));

            return;
        }

        $this->toast($old === null ? __('Section added.') : __('Section saved.'));
        $this->dispatch('modal-close', name: 'ipam-section-form');
        $this->resetForm();
    }

    /**
     * Shows ISPGrid's IP ranges in this section instead of the one that has them now.
     */
    public function showRanges(int $sectionId): void
    {
        $this->authorize(Abilities::EDIT);

        $section = DB::connection('ipam')->transaction(function () use ($sectionId): Section {
            $sections = Section::query()->lockForUpdate()->get();
            $chosen = $sections->findOrFail($sectionId);

            if ($chosen->is_ispgrid) {
                return $chosen;
            }

            foreach ($sections->filter(fn (Section $section): bool => $section->is_ispgrid) as $before) {
                $before->update(['is_ispgrid' => false]);
                History::record('section-changed', $before->name, ["ISPGrid's ranges" => 'Yes'], [], ['section' => $before->id]);
            }

            $chosen->update(['is_ispgrid' => true]);
            History::record('section-changed', $chosen->name, [], ["ISPGrid's ranges" => 'Yes'], ['section' => $chosen->id]);

            return $chosen;
        });

        unset($this->sections, $this->overlaps);
        $this->toast(__('ISPGrid\'s ranges now show in :name.', ['name' => $section->name]));
    }

    public function delete(int $sectionId): void
    {
        $this->authorize(Abilities::EDIT);

        $refused = DB::connection('ipam')->transaction(function () use ($sectionId): ?string {
            $section = Section::query()->lockForUpdate()->findOrFail($sectionId)->loadCount(['blocks', 'addresses', 'nats']);

            if ($section->blocks_count + $section->addresses_count + $section->nats_count > 0) {
                return __(':name is not empty: :blocks, :addresses, :nats.', [
                    'name' => $section->name,
                    'blocks' => trans_choice(':count block|:count blocks', $section->blocks_count, ['count' => number_format($section->blocks_count)]),
                    'addresses' => trans_choice(':count address|:count addresses', $section->addresses_count, ['count' => number_format($section->addresses_count)]),
                    'nats' => trans_choice(':count NAT entry|:count NAT entries', $section->nats_count, ['count' => number_format($section->nats_count)]),
                ]);
            }

            if ($section->is_ispgrid) {
                return __('ISPGrid\'s ranges show in :name. Choose another section for them first.', ['name' => $section->name]);
            }

            $section->delete();
            History::record('section-deleted', $section->name, ['Name' => $section->name], [], ['section' => $section->id]);

            return null;
        });

        unset($this->sections);
        $refused === null ? $this->toast(__('Section deleted.')) : $this->toast($refused, 'danger');
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name');
        $this->resetErrorBag();
        unset($this->sections);
    }
};
