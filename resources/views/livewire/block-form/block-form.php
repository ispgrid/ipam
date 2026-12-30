<?php

use App\Livewire\Concerns\AuthorizesEveryRequest;
use App\Livewire\Concerns\ShowsToasts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Ispgrid\Ipam\Abilities;
use Ispgrid\Ipam\BlockRemoval;
use Ispgrid\Ipam\History;
use Ispgrid\Ipam\Models\Block;
use Ispgrid\Ipam\Models\Section;
use Ispgrid\Ipam\Models\Vlan;
use Ispgrid\Ipam\Net\Block as Network;
use Ispgrid\Ipam\Tree\BlockTree;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The windows that add, change and delete a block. A page opens them with the events "block-form" and "block-delete",
 * and hears "blocks-changed" or "block-deleted" when something was saved.
 */
new class extends Component
{
    use AuthorizesEveryRequest, ShowsToasts;

    #[Locked]
    public ?int $sectionId = null;

    /**
     * The block that is changed or deleted, null for a new one.
     */
    #[Locked]
    public ?int $blockId = null;

    /**
     * The block that a new one goes into: then sizes are offered, each with its first free place.
     */
    #[Locked]
    public string $inside = '';

    public string $size = '';

    public string $network = '';

    public string $name = '';

    public string $vlan = '';

    public string $device = '';

    public bool $everyAddress = false;

    public bool $whole = false;

    public string $note = '';

    public bool $withAddresses = false;

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        $this->authorize(Abilities::EDIT);
    }

    #[On('block-form')]
    public function open(int $section, string $inside = '', string $network = '', ?int $block = null): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $this->sectionId = Section::query()->findOrFail($section)->id;

        if ($block !== null) {
            $this->fillFrom(Block::query()->where('section_id', $section)->findOrFail($block));
        } elseif (($parent = Network::parse($inside)) !== null) {
            $this->inside = (string) $parent;
            $this->chooseSize($parent);
        } else {
            $this->network = $network;
        }

        $this->dispatch('modal-open', name: 'ipam-block-form');
    }

    public function updatedSize(): void
    {
        $this->resetErrorBag('network');
        $this->network = (string) $this->firstPlace((int) $this->size);

        if ($this->network === '') {
            $this->addError('network', __('No room for a :size in :block.', ['size' => '/'.(int) $this->size, 'block' => $this->inside]));
        }
    }

    public function save(): void
    {
        $this->authorize(Abilities::EDIT);
        $section = Section::query()->findOrFail($this->sectionId);
        $block = $this->blockId === null ? null : Block::query()->findOrFail($this->blockId);

        foreach (['network', 'name', 'device', 'note'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $this->validate([
            'network' => $block !== null ? [] : ['required', 'string', fn (string $attribute, string $value, Closure $fail) => $this->checkNetwork($section, $value, $fail)],
            'name' => ['string', 'max:100'],
            'vlan' => ['nullable', 'integer', 'exists:ipam.vlans,id'],
            'device' => ['string', 'max:100'],
            'everyAddress' => ['boolean'],
            'whole' => ['boolean'],
            'note' => ['string', 'max:2000'],
        ], attributes: ['network' => __('Block')]);

        $details = [
            'name' => $this->name,
            'vlan_id' => $this->vlan === '' ? null : (int) $this->vlan,
            'device' => $this->device,
            'every_address' => $this->everyAddress,
            'whole' => $this->whole,
            'note' => $this->note === '' ? null : $this->note,
        ];

        if ($block !== null) {
            $this->change($block, $details);
        } elseif (! $this->add($section, $this->network, $details)) {
            $this->addError('network', __(':block was just added by someone else.', ['block' => $this->network]));

            return;
        }

        $this->toast($block === null ? __('Block added.') : __('Block saved.'));
        $this->dispatch('blocks-changed');
        $this->dispatch('modal-close', name: 'ipam-block-form');
        $this->resetForm();
    }

    #[On('block-delete')]
    public function openDeletion(int $block): void
    {
        $this->authorize(Abilities::EDIT);
        $this->resetForm();
        $this->blockId = Block::query()->findOrFail($block)->id;
        $this->dispatch('modal-open', name: 'ipam-block-delete');
    }

    public function delete(): void
    {
        $this->authorize(Abilities::EDIT);
        $removal = $this->removal ?? abort(404);

        if ($removal->takesAddresses() && ! $this->withAddresses) {
            $this->addError('withAddresses', __('Tick this to go on, or add a larger block around it first.'));

            return;
        }

        $removal->run();
        $this->toast(__('Block deleted.'));
        $this->dispatch('modal-close', name: 'ipam-block-delete');
        $this->dispatch('block-deleted');
        $this->resetForm();
    }

    #[Computed]
    public function removal(): ?BlockRemoval
    {
        $block = $this->blockId === null ? null : Block::query()->find($this->blockId);

        return $block === null ? null : BlockRemoval::of($block);
    }

    /**
     * What stays and what goes, in words.
     */
    #[Computed]
    public function removalText(): string
    {
        $count = count($this->removal->addresses ?? []);
        $above = $this->removal?->above;

        return match (true) {
            $count === 0 => __('Only the block goes. It has no addresses of its own.'),
            $above === null => __('No block is above it, so its own addresses would be in no block. Smaller blocks inside it stay.'),
            default => trans_choice(
                'Only the block goes. Its :count address stays, in :block above it.|Only the block goes. Its :count addresses stay, in :block above it.',
                $count,
                ['count' => number_format($count), 'block' => (string) $above->network()],
            ),
        };
    }

    #[Computed]
    public function withAddressesLabel(): string
    {
        $count = count($this->removal->addresses ?? []);

        return trans_choice('Delete its :count address too|Delete its :count addresses too', $count, ['count' => number_format($count)]);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function sizes(): array
    {
        $parent = Network::parse($this->inside);

        if ($parent === null) {
            return [];
        }

        $sizes = $parent->first->family() === 4
            ? range($parent->prefix + 1, 32)
            : [...range($parent->prefix + 1, max($parent->prefix + 1, 64)), 112, 120, 126, 127, 128];
        $options = [];

        foreach ($sizes as $size) {
            if ($size > $parent->prefix && $size <= $parent->first->bits()) {
                $options[$size] = $parent->first->family() === 6 ? "/{$size}" : trans_choice(
                    ':size, :count address|:size, :count addresses',
                    2 ** (32 - $size),
                    ['size' => "/{$size}", 'count' => number_format(2 ** (32 - $size))],
                );
            }
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function vlans(): array
    {
        return Vlan::query()->orderBy('number')->orderBy('place')->get()
            ->mapWithKeys(fn (Vlan $vlan): array => [$vlan->id => trim($vlan->label().($vlan->name === '' ? '' : ": {$vlan->name}"))])->all();
    }

    private function fillFrom(Block $block): void
    {
        $this->blockId = $block->id;
        $this->network = (string) $block->network();
        $this->name = $block->name;
        $this->vlan = (string) $block->vlan_id;
        $this->device = $block->device;
        $this->everyAddress = $block->every_address;
        $this->whole = $block->whole;
        $this->note = (string) $block->note;
    }

    /**
     * Starts with the usual size for this parent, or the next smaller one that still has room.
     */
    private function chooseSize(Network $parent): void
    {
        $usual = $parent->first->family() === 4
            ? ($parent->prefix < 24 ? 24 : min(32, $parent->prefix + 4))
            : match (true) {
                $parent->prefix < 48 => 48,
                $parent->prefix < 64 => 64,
                default => 128,
            };

        foreach (array_keys($this->sizes) as $size) {
            if ($size >= $usual && ($place = $this->firstPlace($size)) !== null) {
                $this->size = (string) $size;
                $this->network = (string) $place;

                return;
            }
        }

        $this->size = (string) $usual;
        $this->updatedSize();
    }

    private function firstPlace(int $size): ?Network
    {
        $parent = Network::parse($this->inside);
        $node = $parent === null ? null : $this->tree->node($parent);

        return $node === null ? null : $this->tree->firstPlace($node, $size);
    }

    #[Computed]
    public function tree(): BlockTree
    {
        return BlockTree::for(Section::query()->findOrFail($this->sectionId));
    }

    private function checkNetwork(Section $section, string $value, Closure $fail): void
    {
        $network = Network::parse($value);

        if ($network === null) {
            $meant = Network::suggest($value);
            $fail($meant === null
                ? __('Write a block like 192.0.2.0/28 or 2001:db8::/48.')
                : __('A :size cannot start there. Did you mean :block?', ['size' => "/{$meant->prefix}", 'block' => (string) $meant]));

            return;
        }

        $same = Block::query()->where('section_id', $section->id)->where('first', $network->first->bytes)->where('prefix', $network->prefix)->first();

        if ($same !== null) {
            $fail($same->name === ''
                ? __(':block is already here.', ['block' => (string) $network])
                : __(':block is already here: :name.', ['block' => (string) $network, 'name' => $same->name]));
        }
    }

    /**
     * False when somebody else added the same block in the meantime.
     *
     * @param  array<string, mixed>  $details
     */
    private function add(Section $section, string $network, array $details): bool
    {
        $network = Network::parse($network) ?? abort(422);

        try {
            DB::connection('ipam')->transaction(function () use ($section, $network, $details): void {
                $block = Block::add($section, $network, $details);
                History::record('block-added', (string) $network, [], $block->details(), ['section' => $section->id, 'block' => (string) $network]);
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function change(Block $block, array $details): void
    {
        DB::connection('ipam')->transaction(function () use ($block, $details): void {
            $old = $block->details();
            $block->update($details);
            History::record('block-changed', (string) $block->network(), $old, $block->details(), ['section' => $block->section_id, 'block' => (string) $block->network()]);
        });
    }

    private function resetForm(): void
    {
        $this->reset();
        $this->resetErrorBag();
        unset($this->removal, $this->sizes, $this->tree);
    }
};
