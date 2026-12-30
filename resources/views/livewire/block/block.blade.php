<section class="grid grid-cols-1 gap-6">
    @include('ipam::parts.style')

    <div>
        <nav class="flex flex-wrap gap-2 text-sm">
            <x-ui.link href="{{ route('ipam.index', ['section' => $sectionId]) }}" wire:navigate>{{ __('IPAM') }}</x-ui.link>
            @if ($this->above !== null)
                <span aria-hidden="true" class="text-zinc-400">/</span>
                <x-ui.link href="{{ $this->above['href'] }}" wire:navigate dir="ltr" class="font-mono">{{ $this->above['network'] }}</x-ui.link>
            @endif
        </nav>

        <div class="mt-1 flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.heading level="1" size="xl"><span dir="ltr" class="font-mono break-all">{{ $this->node->span }}</span></x-ui.heading>
                    @if ($this->node->range !== null)
                        <x-ui.badge color="green">ISPGrid</x-ui.badge>
                    @endif
                </div>
                <x-ui.text muted class="mt-1">{{ $this->node->name() }}</x-ui.text>
                @if ((string) $this->node->block?->note !== '')
                    <x-ui.text class="mt-1">{{ $this->node->block->note }}</x-ui.text>
                @endif
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($this->node->range !== null)
                    <x-ui.button variant="secondary" href="{{ $this->node->range->href }}" wire:navigate>{{ __('Open in IP ranges') }}</x-ui.button>
                @endif
                @if ($this->mayEdit)
                    @if ($blockId !== null)
                        <x-ui.button variant="secondary" x-on:click="$dispatch('block-delete', { block: {{ $blockId }} })">{{ __('Delete') }}</x-ui.button>
                        <x-ui.button variant="secondary" x-on:click="$dispatch('block-form', { section: {{ $sectionId }}, block: {{ $blockId }} })">{{ __('Edit') }}</x-ui.button>
                    @endif
                    @if ($blockId !== null && $this->node->range === null && ! $this->node->whole)
                        <x-ui.button variant="secondary" x-on:click="$dispatch('block-form', { section: {{ $sectionId }}, inside: '{{ $this->node->span }}' })">{{ __('Add block here') }}</x-ui.button>
                    @endif
                    <x-ui.button x-on:click="$dispatch('address-form', { section: {{ $sectionId }}, within: '{{ $this->node->span }}', address: '{{ $this->nextFree }}' })">{{ __('Add address') }}</x-ui.button>
                @endif
            </div>
        </div>
    </div>

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($this->facts as $fact)
            <div class="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <dt class="text-xs text-zinc-600 dark:text-zinc-400">{{ $fact['label'] }}</dt>
                <dd @class(['mt-1 text-sm font-medium tabular-nums', 'font-mono break-all' => $fact['mono']])>{{ $fact['value'] }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($this->ispgridIsTooOld)
        <x-ui.alert>{{ __('Update ISPGrid to see its IP ranges and customers\' static IPs here.') }}</x-ui.alert>
    @endif

    @include('ipam::parts.overlaps', ['overlaps' => $this->overlaps, 'mayEdit' => $this->mayEdit, 'link' => true])

    @if ($this->node->range !== null)
        <x-ui.alert>{{ __('Customers get these addresses from ISPGrid. To use one for something else, take it out on Network, IP ranges first.') }}</x-ui.alert>
    @endif

    @if ($this->rows !== [])
        @include('ipam::parts.tree', ['rows' => $this->rows, 'sectionId' => $sectionId, 'mayEdit' => $this->mayEdit])
    @endif

    @if ($this->list->count() > 0)
        <div class="grid grid-cols-1 gap-3">
            @if ($this->rows !== [])
                <x-ui.heading>{{ __('Addresses in none of these blocks') }}</x-ui.heading>
            @endif

            <div role="table" aria-label="{{ __('Addresses') }}" class="ipam-addresses divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
                <div role="row" data-head class="ipam-row bg-zinc-50 text-xs font-medium tracking-wide text-zinc-600 uppercase dark:bg-zinc-800/50 dark:text-zinc-400">
                    <span role="columnheader">{{ __('Address') }}</span>
                    <span role="columnheader">{{ __('Status') }}</span>
                    <span role="columnheader">{{ __('Name') }}</span>
                    <span role="columnheader">{{ __('Note') }}</span>
                </div>
                @foreach ($this->addresses as $row)
                    @if ($row['free'])
                        <div role="row" wire:key="free-{{ $row['key'] }}" class="ipam-row bg-zinc-50 text-zinc-600 dark:bg-zinc-800/50 dark:text-zinc-400">
                            <span role="cell" class="font-mono">{{ $row['address'] }}</span>
                            <span role="cell" class="tabular-nums">{{ $row['state'] }}</span>
                            <span role="cell"></span>
                            <span role="cell">{{ $row['note'] }}</span>
                        </div>
                    @else
                        <div role="row" wire:key="{{ $row['key'] }}" class="ipam-row">
                            <span role="cell" dir="ltr" class="font-mono text-start">
                                @if ($row['id'] !== null)
                                    <button type="button" class="font-medium text-deep-green underline-offset-4 hover:underline focus-visible:underline dark:text-signal" x-on:click="$dispatch('address-form', { section: {{ $sectionId }}, within: '{{ $this->node->span }}', id: {{ $row['id'] }} })">{{ $row['address'] }}</button>
                                @elseif ($row['add'] !== '' && $this->mayEdit)
                                    <button type="button" class="font-medium text-deep-green underline-offset-4 hover:underline focus-visible:underline dark:text-signal" x-on:click="$dispatch('address-form', { section: {{ $sectionId }}, within: '{{ $this->node->span }}', address: '{{ $row['add'] }}' })">{{ $row['address'] }}</button>
                                @else
                                    {{ $row['address'] }}
                                @endif
                            </span>
                            <span role="cell"><x-ui.badge :color="$row['color']">{{ $row['state'] }}</x-ui.badge></span>
                            <span role="cell">
                                @if ($row['href'] !== null)
                                    <x-ui.link href="{{ $row['href'] }}" wire:navigate>{{ $row['name'] }}</x-ui.link>
                                @else
                                    {{ $row['name'] }}
                                @endif
                                @if ($row['login'] !== '')
                                    <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ $row['login'] }}</span>
                                @endif
                                @if ($row['device'] !== '')
                                    <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ $row['device'] }}</span>
                                @endif
                            </span>
                            <span role="cell" class="text-zinc-600 dark:text-zinc-400">
                                {{ $row['note'] }}
                                @foreach ($row['nat'] as $nat)
                                    <span class="block">{{ $nat }}</span>
                                @endforeach
                            </span>
                        </div>
                    @endif
                @endforeach
            </div>

            {{ $this->addresses->links() }}
        </div>
    @endif

    @if ($this->nats->isNotEmpty())
        <div class="grid grid-cols-1 gap-3">
            <x-ui.heading>{{ __('NAT') }}</x-ui.heading>
            @include('ipam::parts.nats', ['nats' => $this->nats->take($this::NATS), 'mayEdit' => $this->mayEdit])
            @if ($this->nats->count() > $this::NATS)
                <x-ui.link href="{{ route('ipam.index', ['tab' => 'nat', 'section' => $sectionId]) }}" wire:navigate class="text-sm">{{ __('All NAT entries') }}</x-ui.link>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 gap-3">
        <x-ui.heading>{{ __('History') }}</x-ui.heading>
        @include('ipam::parts.history', ['entries' => $this->history])
    </div>

    <livewire:ipam::address-form />
    @if ($this->mayEdit)
        <livewire:ipam::block-form />
        <livewire:ipam::nat-form />
    @endif
</section>
