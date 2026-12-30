<section class="grid grid-cols-1 gap-6">
    @include('ipam::parts.style')

    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-ui.heading level="1" size="xl">{{ __('IPAM') }}</x-ui.heading>

        @if ($this->mayEdit)
            <div class="flex flex-wrap gap-2">
                @if ($this->activeTab === 'vlans')
                    <x-ui.button icon="plus" x-on:click="$dispatch('vlan-form')">{{ __('Add VLAN') }}</x-ui.button>
                @elseif ($this->activeTab === 'nat')
                    <x-ui.button icon="plus" x-on:click="$dispatch('nat-form', { section: {{ $this->current->id }} })">{{ __('Add NAT') }}</x-ui.button>
                @else
                    <x-ui.button variant="secondary" href="{{ route('ipam.sections') }}" wire:navigate>{{ __('Sections') }}</x-ui.button>
                    <x-ui.button icon="plus" x-on:click="$dispatch('block-form', { section: {{ $this->current->id }} })">{{ __('Add block') }}</x-ui.button>
                @endif
            </div>
        @endif
    </div>

    <x-ui.nav-tabs :tabs="$this->tabs" :active="$this->activeTab" />

    @if ($this->activeTab !== 'vlans' && $this->sectionOptions !== [])
        <div class="sm:w-56">
            <x-ui.select wire:model.live="section" :label="__('Section')" :options="$this->sectionOptions" :selected="$this->current->id" />
        </div>
    @endif

    @if ($this->activeTab === 'vlans')
        <livewire:ipam::vlans />
    @elseif ($this->activeTab === 'nat')
        <livewire:ipam::nats :section="$this->current->id" :key="'nats-'.$this->current->id" />
    @else
        @if ($this->ispgridIsTooOld)
            <x-ui.alert>{{ __('Update ISPGrid to see its IP ranges and customers\' static IPs here.') }}</x-ui.alert>
        @endif

        @if ($this->rows === [])
            <x-ui.card>
                <x-ui.text muted>{{ __('No blocks yet.') }}</x-ui.text>
            </x-ui.card>
        @else
            @include('ipam::parts.tree', ['rows' => $this->rows, 'sectionId' => $this->current->id, 'mayEdit' => $this->mayEdit])
        @endif

        @if ($this->mayEdit)
            <livewire:ipam::block-form />
        @endif
    @endif
</section>
