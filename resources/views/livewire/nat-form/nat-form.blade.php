<div>
    <x-ui.modal name="ipam-nat-form" width="lg">
        @if ($sectionId !== null)
            <form wire:submit="save" class="grid grid-cols-1 gap-5">
                <x-ui.heading size="lg">{{ $natId === null ? __('Add NAT') : __('Edit NAT') }}</x-ui.heading>

                <fieldset class="flex flex-wrap gap-4 text-sm">
                    <legend class="sr-only">{{ __('Kind') }}</legend>
                    @foreach ($this->kinds as $value => $label)
                        <label wire:key="kind-{{ $value }}" class="flex items-center gap-2">
                            <input type="radio" name="kind" value="{{ $value }}" wire:model.live="kind" class="size-4 accent-ink dark:accent-signal">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </fieldset>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-ui.input wire:model="private" :label="__('Private side')" :description="$this->chosenKind->privateHint()" dir="ltr" class="font-mono" autocomplete="off" spellcheck="false" required />
                    <x-ui.input wire:model="public" :label="__('Public side')" :description="$this->chosenKind->publicHint()" dir="ltr" class="font-mono" autocomplete="off" spellcheck="false" required />
                    @if ($this->chosenKind->value === 'port-forward')
                        <x-ui.input wire:model="publicPorts" wire:key="public-ports" :label="__('Public port')" :description="__('One port or a range, such as 8000-8010')" dir="ltr" class="font-mono" autocomplete="off" required />
                        <x-ui.input wire:model="privatePorts" wire:key="private-ports" :label="__('Private port')" :description="__('Leave empty when it is the same')" dir="ltr" class="font-mono" autocomplete="off" />
                        <x-ui.select wire:model="protocol" wire:key="protocol" :label="__('Protocol')" :options="$this->protocols" />
                    @endif
                    <x-ui.input wire:model="device" :label="__('Router')" maxlength="100" autocomplete="off" />
                    <x-ui.input wire:model="name" :label="__('Name')" maxlength="100" autocomplete="off" />
                    <x-ui.input wire:model="note" :label="__('Note')" maxlength="2000" autocomplete="off" />
                </div>

                <div class="flex flex-wrap justify-between gap-2">
                    @if ($natId !== null)
                        <x-ui.button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete this NAT entry?') }}">{{ __('Delete') }}</x-ui.button>
                    @else
                        <span></span>
                    @endif
                    <span class="flex gap-2">
                        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                        <x-ui.button type="submit">{{ $natId === null ? __('Add NAT') : __('Save') }}</x-ui.button>
                    </span>
                </div>

                @if ($natId !== null)
                    <div class="grid grid-cols-1 gap-3">
                        <x-ui.heading>{{ __('History') }}</x-ui.heading>
                        @include('ipam::parts.history', ['entries' => $this->history])
                    </div>
                @endif
            </form>
        @endif
    </x-ui.modal>
</div>
