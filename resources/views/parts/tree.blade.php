{{-- Lines of TreeRows: $rows, $sectionId, $mayEdit. --}}
<div role="table" aria-label="{{ __('Blocks') }}" class="ipam-tree divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
    <div role="row" data-head class="ipam-row bg-zinc-50 text-xs font-medium tracking-wide text-zinc-600 uppercase dark:bg-zinc-800/50 dark:text-zinc-400">
        <span role="columnheader">{{ __('Block') }}</span>
        <span role="columnheader">{{ __('Name') }}</span>
        <span role="columnheader">{{ __('VLAN') }}</span>
        <span role="columnheader">{{ __('How full') }}</span>
    </div>
    @foreach ($rows as $row)
        @if ($row['free'] === null)
            <div role="row" wire:key="{{ $row['key'] }}" class="ipam-row" style="--depth: {{ $row['depth'] }}">
                <span role="cell" class="ipam-in flex flex-wrap items-center gap-2">
                    <x-ui.link href="{{ $row['href'] }}" wire:navigate dir="ltr" class="font-mono">{{ $row['network'] }}</x-ui.link>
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
                    @if ($mayEdit)
                        <x-ui.button size="sm" variant="secondary" x-on:click="$dispatch('block-form', { section: {{ $sectionId }}, inside: '{{ $row['inside'] }}' })">{{ __('Add block here') }}</x-ui.button>
                    @endif
                </span>
            </div>
        @endif
    @endforeach
</div>
