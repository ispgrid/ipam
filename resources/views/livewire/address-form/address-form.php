<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use App\Livewire\Concerns\ShowsToasts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\IspgridRanges;
use Ispgrid\Ipam\Models\Address;
use Ispgrid\Ipam\Models\AddressState;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Net\Address as Number;
use Ispgrid\Ipam\Net\Span;
use Ispgrid\Ipam\Tree\BlockTree;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The window of one address: what is written down about it and its history. A page opens it with the event
 * "address-form" and hears "addresses-changed". Changing something needs Edit IPAM.
 */
new class extends Component
{
    use AuthorizesEveryRequest, ShowsToasts;

    #[Locked]
    public ?int $sectionId = null;

    /**
     * The recorded address that is open, null for a new one.
     */
    #[Locked]
    public ?int $addressId = null;

    /**
     * The block or range of the page: a new address must be in it.
     */
    #[Locked]
    public string $within = '';

    public string $address = '';

    public string $state = 'used';

    public string $hostname = '';

    public string $device = '';

    public string $note = '';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::VIEW);
    }

    #[On('address-form')]
    public function open(int $section, string $within, string $address = '', ?int $id = null): void
    {
        $this->authorize($id === null ? Abilities::EDIT : Abilities::VIEW);
        $this->resetForm();
        $this->sectionId = Section::query()->findOrFail($section)->id;
        $this->within = (string) (Span::parse($within) ?? abort(404));
        $this->address = $address;

        if ($id !== null) {
            $record = Address::query()->where('section_id', $section)->findOrFail($id);
            $this->addressId = $record->id;
            $this->address = (string) $record->address;
            $this->state = $record->state->value;
            $this->hostname = $record->hostname;
            $this->device = $record->device;
            $this->note = (string) $record->note;
        }

        $this->dispatch('modal-open', name: 'ipam-address-form');
    }

    public function save(): void
    {
        $this->authorize(Abilities::EDIT);
        $section = Section::query()->findOrFail($this->sectionId);
        $record = $this->addressId === null ? null : Address::query()->findOrFail($this->addressId);

        foreach (['address', 'hostname', 'device', 'note'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $this->validate([
            'address' => $record !== null ? [] : ['required', 'string', fn (string $attribute, string $value, Closure $fail) => $this->checkAddress($section, $value, $fail)],
            'state' => ['required', Rule::enum(AddressState::class)],
            'hostname' => ['string', 'max:255'],
            'device' => ['string', 'max:100'],
            'note' => ['string', 'max:2000'],
        ], attributes: ['address' => __('Address'), 'hostname' => __('Name')]);

        $details = [
            'state' => AddressState::from($this->state),
            'hostname' => $this->hostname,
            'device' => $this->device,
            'note' => $this->note === '' ? null : $this->note,
        ];
        $number = $record->address ?? Number::parse($this->address) ?? abort(422);

        if ($record !== null) {
            $this->change($section, $record, $details);
        } elseif (! $this->add($section, $number, $details)) {
            $this->addError('address', __(':address was just added by someone else.', ['address' => (string) $number]));

            return;
        }

        $this->done($record === null ? __(':address added.', ['address' => (string) $number]) : __(':address saved.', ['address' => (string) $number]));
    }

    public function delete(): void
    {
        $this->authorize(Abilities::EDIT);
        $section = Section::query()->findOrFail($this->sectionId);
        $record = Address::query()->findOrFail($this->addressId);

        DB::connection('ipam')->transaction(function () use ($section, $record): void {
            $record->delete();
            History::record('address-deleted', (string) $record->address, $record->details(), [], $this->about($section, $record->address));
        });

        $nat = Nat::touching($section, Span::between($record->address, $record->address))
            ->first(fn (Nat $entry): bool => array_any($entry->spans(NatSide::PUBLIC), fn (Span $span): bool => $span->contains($record->address)));

        $this->done($nat === null
            ? __(':address deleted. It is free again.', ['address' => (string) $record->address])
            : __(':address deleted. A NAT entry still uses it: :name.', ['address' => (string) $record->address, 'name' => $nat->title()]));
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function states(): array
    {
        return array_column(array_map(fn (AddressState $state): array => [$state->value, $state->label()], AddressState::cases()), 1, 0);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function history(): Collection
    {
        return $this->addressId === null ? collect() : History::for(['section' => (int) $this->sectionId, 'address' => $this->address]);
    }

    /**
     * The NAT entries of the open address: the kind, where it leads to and the name.
     *
     * @return list<array{kind: string, other: string, name: string}>
     */
    #[Computed]
    public function nats(): array
    {
        $number = $this->addressId === null ? null : Number::parse($this->address);

        if ($number === null) {
            return [];
        }

        $entries = Nat::touching(Section::query()->findOrFail($this->sectionId), Span::between($number, $number));

        return array_values($entries->map(function (Nat $entry) use ($number): array {
            $isPublic = array_any($entry->spans(NatSide::PUBLIC), fn (Span $span): bool => $span->contains($number));

            return ['kind' => $entry->kind->label(), 'other' => $entry->text($isPublic ? NatSide::PRIVATE : NatSide::PUBLIC), 'name' => $entry->name];
        })->all());
    }

    #[Computed]
    public function mayEdit(): bool
    {
        return auth()->user()?->can(Abilities::EDIT) ?? false;
    }

    private function checkAddress(Section $section, string $value, Closure $fail): void
    {
        $number = Number::parse($value);
        $within = Span::parse($this->within) ?? abort(422);

        if ($number === null) {
            $fail(__('This is not an IP address.'));

            return;
        }

        $block = BlockTree::holding($section, $number);
        $same = Address::query()->where('section_id', $section->id)->where('address', $number->bytes)->first();
        $text = ['address' => (string) $number];

        $message = match (true) {
            ! $within->contains($number) => __(':address is not in :block.', $text + ['block' => $this->within]),
            $same !== null && $same->hostname === '' => __(':address is already here.', $text),
            $same !== null => __(':address is already here: :name.', $text + ['name' => $same->hostname]),
            app(IspgridRanges::class)->reserves($section, $number) => __('Customers get this address from ISPGrid. To use it for something else, take it out on Network, IP ranges first.'),
            $block !== null && ! $block->network()->usable($block->every_address)->contains($number) => __(':address is the first or last address of :block, which devices cannot use.', $text + ['block' => (string) $block->network()]),
            default => null,
        };

        if ($message !== null) {
            $fail($message);
        }
    }

    /**
     * False when somebody else added the same address in the meantime.
     *
     * @param  array<string, mixed>  $details
     */
    private function add(Section $section, Number $number, array $details): bool
    {
        try {
            DB::connection('ipam')->transaction(function () use ($section, $number, $details): void {
                $record = Address::add($section, $number, $details);
                History::record('address-added', (string) $number, [], $record->details(), $this->about($section, $number));
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function change(Section $section, Address $record, array $details): void
    {
        DB::connection('ipam')->transaction(function () use ($section, $record, $details): void {
            $old = $record->details();
            $record->update($details);
            History::record('address-changed', (string) $record->address, $old, $record->details(), $this->about($section, $record->address));
        });
    }

    /**
     * Where the history shows an entry: the address, and the block it is in now.
     *
     * @return array{section: int, block: string, address: string}
     */
    private function about(Section $section, Number $number): array
    {
        return [
            'section' => $section->id,
            'block' => (string) (BlockTree::holding($section, $number)?->network() ?? $this->within),
            'address' => (string) $number,
        ];
    }

    private function done(string $message): void
    {
        $this->toast($message);
        $this->dispatch('addresses-changed');
        $this->dispatch('modal-close', name: 'ipam-address-form');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset();
        $this->resetErrorBag();
        unset($this->history, $this->nats);
    }
};
