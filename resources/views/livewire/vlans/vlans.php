<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use App\Livewire\Concerns\ShowsToasts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The tab VLANs of the first page. VLANs belong to a place, not to a section, so they are the same in every section.
 */
new class extends Component
{
    use AuthorizesEveryRequest, ShowsToasts, WithPagination;

    /**
     * How many blocks a refusal names.
     */
    private const NAMED = 5;

    /**
     * The VLAN that is changed, null for a new one.
     */
    #[Locked]
    public ?int $editingId = null;

    public string $number = '';

    public string $place = '';

    public string $name = '';

    public string $note = '';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::VIEW);
    }

    /**
     * @return LengthAwarePaginator<int, Vlan>
     */
    #[Computed]
    public function vlans(): LengthAwarePaginator
    {
        return Vlan::query()
            ->with(['blocks' => fn ($blocks) => $blocks->orderBy('family')->orderBy('first')->orderBy('prefix')->with('section')])
            ->orderBy('number')->orderBy('place')
            ->paginate(100);
    }

    /**
     * Whether the name of the section stands behind a block.
     */
    #[Computed]
    public function hasSections(): bool
    {
        return Section::query()->count() > 1;
    }

    #[On('vlan-form')]
    public function create(): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $this->dispatch('modal-open', name: 'ipam-vlan-form');
    }

    public function edit(int $vlanId): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $vlan = Vlan::query()->findOrFail($vlanId);
        $this->editingId = $vlan->id;
        $this->number = (string) $vlan->number;
        $this->place = $vlan->place;
        $this->name = $vlan->name;
        $this->note = (string) $vlan->note;
        $this->dispatch('modal-open', name: 'ipam-vlan-form');
    }

    public function save(): void
    {
        $this->authorize(Abilities::EDIT);
        $vlan = $this->editingId === null ? new Vlan : Vlan::query()->findOrFail($this->editingId);

        foreach (['number', 'place', 'name', 'note'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $outside = __('A VLAN number is 1 to 4094.');
        $this->validate([
            'number' => ['bail', 'required', 'integer', 'between:1,4094', fn (string $attribute, string $value, Closure $fail) => $this->checkNumber($vlan, $fail)],
            'place' => ['string', 'max:60'],
            'name' => ['string', 'max:100'],
            'note' => ['string', 'max:2000'],
        ], ['number.required' => $outside, 'number.integer' => $outside, 'number.between' => $outside]);

        $new = ! $vlan->exists;
        $old = $new ? [] : $vlan->details();
        $vlan->fill(['number' => (int) $this->number, 'place' => $this->place, 'name' => $this->name, 'note' => $this->note === '' ? null : $this->note]);

        try {
            DB::connection('ipam')->transaction(function () use ($vlan, $new, $old): void {
                $vlan->save();
                History::record($new ? 'vlan-added' : 'vlan-changed', $vlan->label(), $old, $vlan->details(), []);
            });
        } catch (UniqueConstraintViolationException) {
            $this->addError('number', __('VLAN :vlan was just added by someone else.', ['vlan' => $vlan->label()]));

            return;
        }

        $this->toast($new ? __('VLAN :number added.', ['number' => $vlan->number]) : __('VLAN :number saved.', ['number' => $vlan->number]));
        $this->dispatch('modal-close', name: 'ipam-vlan-form');
        $this->resetForm();
    }

    public function delete(int $vlanId): void
    {
        $this->authorize(Abilities::EDIT);

        [$vlan, $blocks] = DB::connection('ipam')->transaction(function () use ($vlanId): array {
            $vlan = Vlan::query()->lockForUpdate()->findOrFail($vlanId);
            $blocks = $vlan->blocks()->orderBy('family')->orderBy('first')->orderBy('prefix')->get()
                ->map(fn (Block $block): string => (string) $block->network());

            if ($blocks->isEmpty()) {
                $vlan->delete();
                History::record('vlan-deleted', $vlan->label(), $vlan->details(), [], []);
            }

            return [$vlan, $blocks];
        });

        unset($this->vlans);

        if ($blocks->isEmpty()) {
            $this->toast(__('VLAN :number deleted.', ['number' => $vlan->number]));

            return;
        }

        $more = $blocks->count() - self::NAMED;
        $names = $blocks->take(self::NAMED)->implode(', ');

        $this->toast(__('VLAN :vlan is still used by :blocks. Change those blocks first.', [
            'vlan' => $vlan->label(),
            'blocks' => $more > 0 ? __(':blocks and :count more', ['blocks' => $names, 'count' => $more]) : $names,
        ]), 'danger');
    }

    #[Computed]
    public function mayEdit(): bool
    {
        return auth()->user()?->can(Abilities::EDIT) ?? false;
    }

    private function checkNumber(Vlan $vlan, Closure $fail): void
    {
        $same = Vlan::query()->where('number', (int) $this->number)->where('place', $this->place)->whereKeyNot($vlan->id)->first();

        if ($same !== null) {
            $fail($same->name === ''
                ? __('VLAN :vlan is already here.', ['vlan' => $same->label()])
                : __('VLAN :vlan is already here: :name.', ['vlan' => $same->label(), 'name' => $same->name]));
        }
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'number', 'place', 'name', 'note');
        $this->resetErrorBag();
        unset($this->vlans);
    }
};
