<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use App\Livewire\Concerns\ShowsToasts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Nat;
use Ispgrid\Ipam\Models\NatSide;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Nat\Kind;
use Ispgrid\Ipam\Nat\NatRules;
use Ispgrid\Ipam\Nat\Ports;
use Ispgrid\Ipam\Nat\Protocol;
use Ispgrid\Ipam\Net\Span;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The window of one NAT entry. A page opens it with the event "nat-form" and hears "nats-changed".
 */
new class extends Component
{
    use AuthorizesEveryRequest, ShowsToasts;

    #[Locked]
    public ?int $sectionId = null;

    /**
     * The entry that is changed, null for a new one.
     */
    #[Locked]
    public ?int $natId = null;

    public string $kind = 'port-forward';

    public string $private = '';

    public string $public = '';

    public string $protocol = 'tcp';

    public string $publicPorts = '';

    public string $privatePorts = '';

    public string $name = '';

    public string $device = '';

    public string $note = '';

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::EDIT);
    }

    #[On('nat-form')]
    public function open(int $section, ?int $id = null): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $this->sectionId = Section::query()->findOrFail($section)->id;

        if ($id !== null) {
            $entry = Nat::query()->where('section_id', $section)->findOrFail($id);
            $this->natId = $entry->id;
            $this->kind = $entry->kind->value;
            $this->private = $this->written($entry->spans(NatSide::PRIVATE));
            $this->public = $this->written($entry->spans(NatSide::PUBLIC));
            $this->protocol = $entry->protocol->value ?? 'tcp';
            $this->publicPorts = (string) $entry->publicPorts();
            $this->privatePorts = (string) $entry->privatePorts();
            $this->name = $entry->name;
            $this->device = $entry->device;
            $this->note = (string) $entry->note;
        }

        $this->dispatch('modal-open', name: 'ipam-nat-form');
    }

    public function save(): void
    {
        $this->authorize(Abilities::EDIT);

        foreach (['name', 'device', 'note'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $forwards = $this->kind === Kind::PortForward->value;
        $ports = function (string $attribute, string $value, Closure $fail): void {
            if (Ports::parse($value) === null) {
                $fail(NatRules::portMessage());
            }
        };
        $sides = function (string $attribute, string $value, Closure $fail): void {
            $wrong = array_find($this->pieces($value), fn (string $piece): bool => Span::parse($piece) === null);

            if ($wrong !== null) {
                $fail(__(':text is not an address, a block or a range.', ['text' => $wrong]));
            }
        };

        $this->validate([
            'kind' => ['required', Rule::enum(Kind::class)],
            'private' => ['bail', 'string', 'max:1000', $sides],
            'public' => ['bail', 'string', 'max:1000', $sides],
            'protocol' => $forwards ? ['required', Rule::enum(Protocol::class)] : [],
            'publicPorts' => $forwards && trim($this->publicPorts) !== '' ? [$ports] : [],
            'privatePorts' => $forwards && trim($this->privatePorts) !== '' ? [$ports] : [],
            'name' => ['string', 'max:100'],
            'device' => ['string', 'max:100'],
            'note' => ['string', 'max:2000'],
        ]);

        $errors = DB::connection('ipam')->transaction(function (): array {
            // Two people who forward the same port take turns here, so the second one is refused.
            $section = Section::query()->lockForUpdate()->findOrFail($this->sectionId);

            return $this->store($section, $this->natId === null ? null : Nat::query()->findOrFail($this->natId));
        });

        if ($errors !== []) {
            foreach ($errors as $field => $message) {
                $this->addError($field, $message);
            }

            return;
        }

        $this->done($this->natId === null ? __('NAT entry added.') : __('NAT entry saved.'));
    }

    public function delete(): void
    {
        $this->authorize(Abilities::EDIT);
        $entry = Nat::query()->with('sides')->findOrFail($this->natId);

        DB::connection('ipam')->transaction(function () use ($entry): void {
            $entry->delete();
            History::record('nat-deleted', $entry->title(), $entry->details(), [], ['section' => $entry->section_id, 'nat' => $entry->id]);
        });

        $this->done(__('NAT entry deleted.'));
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function kinds(): array
    {
        return array_column(array_map(fn (Kind $kind): array => [$kind->value, $kind->label().($kind === Kind::ManyBehindOne ? ' (CGNAT)' : '')], Kind::cases()), 1, 0);
    }

    #[Computed]
    public function chosenKind(): Kind
    {
        return Kind::tryFrom($this->kind) ?? Kind::PortForward;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function protocols(): array
    {
        return array_column(array_map(fn (Protocol $protocol): array => [$protocol->value, $protocol->label()], Protocol::cases()), 1, 0);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function history(): Collection
    {
        return $this->natId === null ? collect() : History::for(['section' => (int) $this->sectionId, 'nat' => $this->natId]);
    }

    /**
     * @return array<string, string> what is wrong, by field; empty when it is saved
     */
    private function store(Section $section, ?Nat $entry): array
    {
        $kind = Kind::from($this->kind);
        $private = $this->spans($this->private);
        $public = $this->spans($this->public);
        $protocol = Protocol::tryFrom($this->protocol);
        $publicPorts = Ports::parse($this->publicPorts);
        $errors = NatRules::errors($section, $kind, $private, $public, $protocol, $publicPorts, $entry?->id);

        if ($errors !== []) {
            return $errors;
        }

        $details = [
            'kind' => $kind,
            'name' => $this->name,
            'device' => $this->device,
            'note' => $this->note === '' ? null : $this->note,
            'protocol' => $protocol,
            'publicPorts' => $publicPorts,
            'privatePorts' => Ports::parse($this->privatePorts),
        ];
        $old = $entry?->details() ?? [];
        $saved = $entry === null ? Nat::add($section, $details, $private, $public) : $entry->rewrite($details, $private, $public);

        History::record($old === [] ? 'nat-added' : 'nat-changed', $saved->title(), $old, $saved->details(), ['section' => $section->id, 'nat' => $saved->id]);

        return [];
    }

    /**
     * What is written between the commas, with "a - b" as "a-b".
     *
     * @return list<string>
     */
    private function pieces(string $text): array
    {
        $pieces = array_map(trim(...), explode(',', (string) preg_replace('/\s*-\s*/', '-', $text)));

        return array_values(array_filter($pieces, fn (string $piece): bool => $piece !== ''));
    }

    /**
     * @return list<Span>
     */
    private function spans(string $text): array
    {
        return array_map(fn (string $piece): Span => Span::parse($piece) ?? abort(422), $this->pieces($text));
    }

    /**
     * @param  list<Span>  $spans
     */
    private function written(array $spans): string
    {
        return implode(', ', array_map(fn (Span $span): string => $span->count() === 2 ? "{$span->first}-{$span->last}" : (string) $span, $spans));
    }

    private function done(string $message): void
    {
        $this->toast($message);
        $this->dispatch('nats-changed');
        $this->dispatch('modal-close', name: 'ipam-nat-form');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset();
        $this->resetErrorBag();
        unset($this->history, $this->chosenKind);
    }
};
