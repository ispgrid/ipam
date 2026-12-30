<div>
    <x-ui.modal name="ipam-address-form" width="lg">
        @if ($sectionId !== null)
            <form wire:submit="save" class="grid grid-cols-1 gap-5">
                <x-ui.heading size="lg">
                    @if ($addressId === null)
                        {{ __('Add address') }}
                    @else
                        {{ __('Address') }} <span dir="ltr" class="font-mono">{{ $address }}</span>
                    @endif
                </x-ui.heading>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @if ($addressId === null)
                        <x-ui.input
                            wire:model="address"
                            :label="__('Address')"
                            :description="$address === '' ? null : __('The next free one. You can type another.')"
                            dir="ltr"
                            class="font-mono"
                            autocomplete="off"
                            spellcheck="false"
                            required
                        />
                    @endif
                    <x-ui.select wire:model="state" :label="__('Status')" :options="$this->states" :disabled="! $this->mayEdit" />
                    <x-ui.input wire:model="hostname" :label="__('Name')" maxlength="255" autocomplete="off" :disabled="! $this->mayEdit" />
                    <x-ui.input wire:model="device" :label="__('Device')" maxlength="100" autocomplete="off" :disabled="! $this->mayEdit" />
                    <x-ui.input wire:model="note" :label="__('Note')" maxlength="2000" autocomplete="off" :disabled="! $this->mayEdit" />
                </div>

                <div class="flex flex-wrap justify-between gap-2">
                    @if ($this->mayEdit && $addressId !== null)
                        <x-ui.button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete :address?', ['address' => $address]) }}">{{ __('Delete') }}</x-ui.button>
                    @else
                        <span></span>
                    @endif
                    <span class="flex gap-2">
                        @if ($this->mayEdit)
                            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                            <x-ui.button type="submit">{{ $addressId === null ? __('Add address') : __('Save') }}</x-ui.button>
                        @else
                            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Close') }}</x-ui.button>
                        @endif
                    </span>
                </div>

                @if ($this->nats !== [])
                    <div class="grid grid-cols-1 gap-3">
                        <x-ui.heading>{{ __('NAT') }}</x-ui.heading>
                        <ul class="grid grid-cols-1 gap-2 text-sm">
                            @foreach ($this->nats as $nat)
                                <li>
                                    {{ $nat['kind'] }}: <span dir="ltr" class="font-mono">{{ $nat['other'] }}</span>
                                    <span class="text-zinc-600 dark:text-zinc-400">{{ $nat['name'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($addressId !== null)
                    <div class="grid grid-cols-1 gap-3">
                        <x-ui.heading>{{ __('History') }}</x-ui.heading>
                        @include('ipam::parts.history', ['entries' => $this->history])
                    </div>
                @endif
            </form>
        @endif
    </x-ui.modal>
</div>
