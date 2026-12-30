{{-- What changed, newest first: $entries of History::for(). --}}
<div class="ipam-split divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-900">
    @forelse ($entries as $entry)
        <div class="ipam-row">
            <span class="tabular-nums text-zinc-600 dark:text-zinc-400">{{ $entry['when'] }}, {{ $entry['who'] }}</span>
            <span>
                {{ $entry['what'] }} <span dir="ltr">{{ $entry['item'] }}</span>
                @if ($entry['details'] !== '')
                    <span class="block text-zinc-600 dark:text-zinc-400">{{ $entry['details'] }}</span>
                @endif
            </span>
        </div>
    @empty
        <div class="ipam-row"><span class="text-zinc-600 dark:text-zinc-400">{{ __('No changes yet.') }}</span></div>
    @endforelse
</div>
