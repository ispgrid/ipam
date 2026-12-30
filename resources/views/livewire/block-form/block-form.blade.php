<div>
    <x-ui.modal name="ipam-block-form" width="lg">
        <form wire:submit="save" class="grid grid-cols-1 gap-5">
            <x-ui.heading size="lg">{{ $blockId === null ? __('Add block') : __('Change block') }}</x-ui.heading>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                @if ($inside !== '')
                    <x-ui.select wire:model.live="size" :label="__('Size')" :options="$this->sizes" :description="__('Fills in the first free place in :block.', ['block' => $inside])" />
                @endif
                <x-ui.input
                    wire:model="network"
                    :label="__('Block')"
                    :description="$blockId === null ? __('Or type any block, IPv4 or IPv6.') : __('The numbers cannot be edited. Add the right block, then delete this one.')"
                    :readonly="$blockId !== null"
                    dir="ltr"
                    class="font-mono"
                    autocomplete="off"
                    spellcheck="false"
                    required
                />
                <x-ui.input wire:model="name" :label="__('Name')" maxlength="100" autocomplete="off" />
                <x-ui.select wire:model="vlan" :label="__('VLAN')" :options="$this->vlans" :placeholder="__('None')" />
                <x-ui.input wire:model="device" :label="__('Router or device')" maxlength="100" autocomplete="off" />
                <x-ui.input wire:model="note" :label="__('Note')" maxlength="2000" autocomplete="off" />
            </div>

            <x-ui.checkbox wire:model="everyAddress" :label="__('Every address can be used')" :description="__('The first and last address count too, as in a CGNAT pool.')" />
            <x-ui.checkbox wire:model="whole" :label="__('Used as a whole')" :description="__('A pool that a router hands out. It counts as full.')" />

            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit">{{ $blockId === null ? __('Add block') : __('Save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal name="ipam-block-delete">
        @if ($this->removal !== null)
            <form wire:submit="delete" class="grid grid-cols-1 gap-5">
                <x-ui.heading size="lg">{{ __('Delete :block?', ['block' => (string) $this->removal->block->network()]) }}</x-ui.heading>
                <x-ui.text>{{ $this->removalText }}</x-ui.text>

                @if ($this->removal->takesAddresses())
                    <x-ui.checkbox wire:model="withAddresses" :label="$this->withAddressesLabel" />
                @endif

                <div class="flex justify-end gap-2">
                    <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Keep it') }}</x-ui.button>
                    <x-ui.button type="submit" variant="danger">{{ __('Delete block') }}</x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.modal>
</div>
