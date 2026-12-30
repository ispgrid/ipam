<section class="grid grid-cols-1 gap-6">
    @include('ipam::parts.style')

    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-ui.heading level="1" size="xl">{{ __('IPAM') }}</x-ui.heading>

        @if ($this->mayEdit)
            <div class="flex flex-wrap gap-2">
                <x-ui.button variant="secondary" href="{{ route('ipam.sections') }}" wire:navigate>{{ __('Sections') }}</x-ui.button>
                <x-ui.button icon="plus" x-on:click="$dispatch('block-form', { section: {{ $this->current->id }} })">{{ __('Add block') }}</x-ui.button>
            </div>
        @endif
    </div>

    @if ($this->sectionOptions !== [])
        <div class="sm:w-56">
            <x-ui.select wire:model.live="section" :label="__('Section')" :options="$this->sectionOptions" :selected="$this->current->id" />
        </div>
    @endif

    @if ($this->ispgridIsTooOld)
        <x-ui.alert>{{ __('Update ISPGrid to see its IP ranges and customers\' static IPs here.') }}</x-ui.alert>
    @endif

    @if ($this->rows === [])
        <x-ui.card>
            <x-ui.text muted>{{ __('No blocks yet.') }}</x-ui.text>
        </x-ui.card>
    @else
        <div role="table" aria-label="{{ __('Blocks') }}" class="ipam-tree divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
            <div role="row" data-head class="ipam-row bg-zinc-50 text-xs font-medium tracking-wide text-zinc-600 uppercase dark:bg-zinc-800/50 dark:text-zinc-400">
                <span role="columnheader">{{ __('Block') }}</span>
                <span role="columnheader">{{ __('Name') }}</span>
                <span role="columnheader">{{ __('VLAN') }}</span>
                <span role="columnheader">{{ __('How full') }}</span>
            </div>
            @foreach ($this->rows as $row)
                @if ($row['free'] === null)
                    <div role="row" wire:key="{{ $row['key'] }}" class="ipam-row" style="--depth: {{ $row['depth'] }}">
                        <span role="cell" class="ipam-in flex flex-wrap items-center gap-2">
                            <span dir="ltr" class="font-mono font-medium text-zinc-900 dark:text-white">{{ $row['network'] }}</span>
                            @if ($row['ispgrid'])
                                <x-ui.badge color="green">ISPGrid</x-ui.badge>
                            @endif
                        </span>
                        <span role="cell" class="text-zinc-600 dark:text-zinc-400">{{ $row['name'] }}</span>
                        <span role="cell" class="tabular-nums text-zinc-600 dark:text-zinc-400">{{ $row['vlan'] }}</span>
                        <span role="cell" class="grid grid-cols-1 gap-1 tabular-nums">
                            {{ $row['fullness'] }}
                            @if ($row['share'] !== null)
                                <span aria-hidden="true" class="block h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                    <span @class(['block h-1.5 rounded-full', 'bg-signal' => $row['share'] < 100, 'bg-amber-500' => $row['share'] === 100]) style="width: {{ $row['share'] }}%"></span>
                                </span>
                            @endif
                        </span>
                    </div>
                @else
                    <div role="row" wire:key="{{ $row['key'] }}" class="ipam-row ipam-free bg-zinc-50 text-zinc-600 dark:bg-zinc-800/50 dark:text-zinc-400" style="--depth: {{ $row['depth'] }}">
                        <span role="cell" class="ipam-in tabular-nums">{{ $row['network'] }}</span>
                        <span role="cell" dir="ltr" class="font-mono text-xs text-start">{{ $row['free'] }}</span>
                        <span role="cell">
                            @if ($this->mayEdit)
                                <x-ui.button size="sm" variant="secondary" x-on:click="$dispatch('block-form', { section: {{ $this->current->id }}, inside: '{{ $row['inside'] }}' })">{{ __('Add block here') }}</x-ui.button>
                            @endif
                        </span>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    @if ($this->mayEdit)
        <livewire:ipam::block-form />
    @endif
</section>
