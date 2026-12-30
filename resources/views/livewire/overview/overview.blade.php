<section class="grid grid-cols-1 gap-6">
    @include('ipam::parts.style')

    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-ui.heading level="1" size="xl">{{ __('IPAM') }}</x-ui.heading>

        @if ($this->mayEdit && $this->found === null)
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

    <x-ui.input
        wire:model.live.debounce.300ms="search"
        type="search"
        :aria-label="__('Search')"
        :placeholder="__('Search an address, name, device or customer')"
        maxlength="100"
        autocomplete="off"
        spellcheck="false"
    />

    @if ($this->found !== null)
        @if ($this->found['rows'] === [])
            <x-ui.card>
                <x-ui.text muted>{{ __('Nothing found for ":text".', ['text' => trim($search)]) }}</x-ui.text>
            </x-ui.card>
        @else
            <div role="table" aria-label="{{ __('Search') }}" class="ipam-found divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
                @foreach ($this->found['rows'] as $row)
                    <div role="row" wire:key="{{ $row['key'] }}" class="ipam-row">
                        <span role="cell" class="text-zinc-600 dark:text-zinc-400">{{ $row['kind'] }}</span>
                        <span role="cell" dir="ltr" class="font-mono text-start">
                            @if ($row['open'] !== null)
                                <button type="button" class="text-start font-medium text-deep-green underline-offset-4 hover:underline focus-visible:underline dark:text-signal" x-on:click="$dispatch('address-form', { section: {{ $row['open']['section'] }}, within: '{{ $row['open']['within'] }}', id: {{ $row['open']['id'] }} })">{{ $row['title'] }}</button>
                            @elseif ($row['href'] !== null)
                                <x-ui.link href="{{ $row['href'] }}" wire:navigate>{{ $row['title'] }}</x-ui.link>
                            @else
                                {{ $row['title'] }}
                            @endif
                        </span>
                        <span role="cell">
                            {{ $row['text'] }}
                            @if ($row['section'] !== '')
                                <span class="text-zinc-600 dark:text-zinc-400">({{ $row['section'] }})</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
            @if ($this->found['more'])
                <x-ui.text muted>{{ __('There is more. Type more to narrow it down.') }}</x-ui.text>
            @endif
            <livewire:ipam::address-form />
        @endif
    @else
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

            @include('ipam::parts.overlaps', ['overlaps' => $this->overlaps, 'mayEdit' => $this->mayEdit, 'link' => true])

            @if ($this->rows === [])
                <x-ui.card>
                    <x-ui.text muted>{{ __('No blocks yet.') }}</x-ui.text>
                </x-ui.card>
            @else
                @include('ipam::parts.tree', ['rows' => $this->rows, 'sectionId' => $this->current->id, 'mayEdit' => $this->mayEdit])
            @endif

            @if ($this->isNew)
                <x-ui.text muted>
                    {{ __('Coming from phpIPAM?') }}
                    <x-ui.link href="{{ route('ipam.import') }}" wire:navigate>{{ __('Bring its data over') }}</x-ui.link>
                </x-ui.text>
            @endif

            @if ($this->mayEdit)
                <livewire:ipam::block-form />
            @endif
        @endif
    @endif
</section>
