<div class="grid grid-cols-1 gap-3">
    @if ($this->vlans->isEmpty())
        <x-ui.card>
            <x-ui.text muted>{{ __('No VLANs yet.') }}</x-ui.text>
        </x-ui.card>
    @else
        <div role="table" aria-label="{{ __('VLANs') }}" class="ipam-vlans divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
            <div role="row" data-head class="ipam-row bg-zinc-50 text-xs font-medium tracking-wide text-zinc-600 uppercase dark:bg-zinc-800/50 dark:text-zinc-400">
                <span role="columnheader">{{ __('VLAN') }}</span>
                <span role="columnheader">{{ __('Place') }}</span>
                <span role="columnheader">{{ __('Name') }}</span>
                <span role="columnheader">{{ __('Blocks') }}</span>
            </div>
            @foreach ($this->vlans as $vlan)
                <div role="row" wire:key="vlan-{{ $vlan->id }}" class="ipam-row">
                    <span role="cell" class="font-mono">
                        @if ($this->mayEdit)
                            <button type="button" class="font-medium text-deep-green underline-offset-4 hover:underline focus-visible:underline dark:text-signal" wire:click="edit({{ $vlan->id }})">{{ $vlan->number }}</button>
                        @else
                            {{ $vlan->number }}
                        @endif
                    </span>
                    <span role="cell">{{ $vlan->place }}</span>
                    <span role="cell">
                        {{ $vlan->name }}
                        @if ((string) $vlan->note !== '')
                            <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ $vlan->note }}</span>
                        @endif
                    </span>
                    <span role="cell" class="flex items-center justify-between gap-2">
                        <span class="flex flex-wrap gap-2">
                            @foreach ($vlan->blocks as $block)
                                <span>
                                    <x-ui.link href="{{ route('ipam.blocks.show', $block->id) }}" wire:navigate dir="ltr" class="font-mono">{{ $block->network() }}</x-ui.link>
                                    @if ($this->hasSections)
                                        <span class="text-zinc-600 dark:text-zinc-400">({{ $block->section->name }})</span>
                                    @endif
                                </span>
                            @endforeach
                        </span>
                        @if ($this->mayEdit)
                            <x-ui.button
                                size="sm"
                                variant="ghost"
                                icon="trash"
                                class="shrink-0 text-red-600 dark:text-red-400"
                                wire:click="delete({{ $vlan->id }})"
                                wire:confirm="{{ __('Delete VLAN :vlan?', ['vlan' => $vlan->label()]) }}"
                            >{{ __('Delete') }}</x-ui.button>
                        @endif
                    </span>
                </div>
            @endforeach
        </div>

        {{ $this->vlans->links() }}
    @endif

    @if ($this->mayEdit)
        <x-ui.modal name="ipam-vlan-form" width="lg">
            <form wire:submit="save" class="grid grid-cols-1 gap-5">
                <x-ui.heading size="lg">{{ $editingId === null ? __('Add VLAN') : __('Edit VLAN') }}</x-ui.heading>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-ui.input wire:model="number" :label="__('Number')" :description="__('1 to 4094')" inputmode="numeric" maxlength="4" autocomplete="off" required />
                    <x-ui.input wire:model="place" :label="__('Place')" :description="__('A POP or switch. May stay empty.')" maxlength="60" autocomplete="off" />
                    <x-ui.input wire:model="name" :label="__('Name')" maxlength="100" autocomplete="off" />
                    <x-ui.input wire:model="note" :label="__('Note')" maxlength="2000" autocomplete="off" />
                </div>

                <div class="flex justify-end gap-2">
                    <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="submit">{{ $editingId === null ? __('Add VLAN') : __('Save') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
