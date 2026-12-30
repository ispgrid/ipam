{{-- NAT entries: $nats, $mayEdit. A page that lets staff change them also has the component ipam::nat-form. --}}
<div role="table" aria-label="{{ __('NAT') }}" class="ipam-nats divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
    <div role="row" data-head class="ipam-row bg-zinc-50 text-xs font-medium tracking-wide text-zinc-600 uppercase dark:bg-zinc-800/50 dark:text-zinc-400">
        <span role="columnheader">{{ __('Kind') }}</span>
        <span role="columnheader">{{ __('Private side') }}</span>
        <span role="columnheader">{{ __('Public side') }}</span>
        <span role="columnheader">{{ __('Name and router') }}</span>
    </div>
    @foreach ($nats as $nat)
        <div role="row" wire:key="nat-{{ $nat->id }}" class="ipam-row">
            <span role="cell"><x-ui.badge :color="$nat->kind->color()">{{ $nat->kind->label() }}</x-ui.badge></span>
            <span role="cell">
                <span class="ipam-label text-xs text-zinc-600 dark:text-zinc-400">{{ __('Private side') }}</span>
                <span dir="ltr" class="font-mono">{{ $nat->text('private') }}</span>
            </span>
            <span role="cell">
                <span class="ipam-label text-xs text-zinc-600 dark:text-zinc-400">{{ __('Public side') }}</span>
                <span dir="ltr" class="font-mono">{{ $nat->text('public') }}</span>
            </span>
            <span role="cell">
                @if ($mayEdit)
                    <button type="button" class="text-start font-medium text-deep-green underline-offset-4 hover:underline focus-visible:underline dark:text-signal" x-on:click="$dispatch('nat-form', { section: {{ $nat->section_id }}, id: {{ $nat->id }} })">{{ $nat->name === '' ? __('No name') : $nat->name }}</button>
                @else
                    {{ $nat->name }}
                @endif
                @if ($nat->device !== '')
                    <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ $nat->device }}</span>
                @endif
                @if ((string) $nat->note !== '')
                    <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ $nat->note }}</span>
                @endif
            </span>
        </div>
    @endforeach
</div>
